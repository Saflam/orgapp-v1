<?php

namespace Modules\DataMigration\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Core\Models\Organization;
use Modules\Member\Services\MembershipNumberService;
use Modules\DataMigration\Models\DataMigrationIssue;
use Modules\DataMigration\Models\DataMigrationMapping;
use Modules\DataMigration\Models\DataMigrationRun;
use Throwable;

/**
 * Imports the legacy Saradhi member graph into one Saflivo organization.
 *
 * This command deliberately does not dispatch domain events. Initial import
 * must not generate live synchronization events.
 */
class ImportLegacyMembers extends Command
{
    protected $signature = 'datamigration:import-members
        {organization_id : Destination organization ID}
        {--execute : Write imported records; without this option the command is a dry run}
        {--chunk=100 : Source member batch size}';

    protected $description = 'Import legacy users, members, memberships and member details into Saflivo.';

    private string $connectionName;
    private $legacy;
    private int $organizationId;
    private bool $dryRun;
    private DataMigrationRun $run;
    private array $counts = [
        'source_members' => 0,
        'processed' => 0,
        'imported_members' => 0,
        'would_import_members' => 0,
        'imported_users' => 0,
        'reused_users' => 0,
        'would_reuse_users' => 0,
        'would_create_users' => 0,
        'identity_conflicts' => 0,
        'imported_memberships' => 0,
        'imported_details' => 0,
        'skipped_existing' => 0,
        'skipped_missing_user' => 0,
        'failed' => 0,
    ];

    public function handle(): int
    {
        $this->organizationId = (int) $this->argument('organization_id');
        $this->dryRun = ! $this->option('execute');
        $chunk = max(1, min(500, (int) $this->option('chunk')));
        $this->connectionName = (string) config('datamigration.legacy_connection', 'legacy');

        $organization = Organization::query()->find($this->organizationId);
        if (! $organization) {
            $this->components->error('Destination organization was not found.');
            return self::FAILURE;
        }

        try {
            $this->legacy = DB::connection($this->connectionName);
            $this->legacy->getPdo();

            foreach (['users', 'members', 'memberships', 'member_details', 'member_units'] as $table) {
                if (! $this->legacy->getSchemaBuilder()->hasTable($table)) {
                    throw new \RuntimeException("Legacy table [{$table}] is missing.");
                }
            }

            foreach (['users', 'user_details', 'members', 'memberships', 'membership_types', 'units', 'organization_memberships', 'user_phone_numbers', 'user_emergency_contacts', 'user_addresses', 'user_identifications', 'identification_types', 'member_dependants', 'member_dependant_identifications'] as $table) {
                if (! Schema::hasTable($table)) {
                    throw new \RuntimeException("Saflivo table [{$table}] is missing. Run Saflivo migrations first.");
                }
            }
        } catch (Throwable $e) {
            $this->components->error('Database preflight failed: '.$e->getMessage());
            return self::FAILURE;
        }

        $this->run = DataMigrationRun::query()->create([
            'organization_id' => $this->organizationId,
            'source_connection' => $this->connectionName,
            'status' => 'running',
            'is_dry_run' => $this->dryRun,
            'options' => [
                'entity' => 'members',
                'chunk_size' => $chunk,
                'includes' => ['users', 'members', 'memberships', 'member_details'],
                'live_sync_events' => false,
            ],
            'started_at' => now(),
        ]);

        $this->counts['source_members'] = (int) $this->legacy->table('members')->count();
        $this->components->info(($this->dryRun ? 'Dry run' : 'Import')." started for {$this->counts['source_members']} legacy member rows.");

        $this->ensureMembershipTypes();

        $this->legacy->table('members')->orderBy('id')->chunkById($chunk, function ($members): void {
            foreach ($members as $sourceMember) {
                $this->counts['processed']++;
                try {
                    $this->importMember($sourceMember);
                } catch (Throwable $e) {
                    $this->counts['failed']++;
                    $this->issue((string) $sourceMember->id, 'member_import_failed', $e->getMessage());
                }
            }
            $this->line("Processed {$this->counts['processed']} / {$this->counts['source_members']}");
        }, 'id');

        $hasIssues = $this->counts['failed'] > 0 || $this->counts['identity_conflicts'] > 0;
        $status = $hasIssues ? 'completed_with_issues' : 'completed';
        $this->run->update([
            'status' => $status,
            'summary' => $this->counts,
            'completed_at' => now(),
        ]);

        $this->newLine();
        $this->table(['Metric', 'Count'], collect($this->counts)->map(fn ($v, $k) => [$k, $v])->values()->all());
        $this->line('Migration run ID: '.$this->run->id);

        if ($this->dryRun) {
            $this->components->warn('Dry run only. No user/member/membership/detail records were written. Migration run and issue tracking records were written.');
        } elseif ($hasIssues) {
            $this->components->warn('Import finished with errors. Review data_migration_issues before proceeding.');
        } else {
            $this->components->success('Member import completed.');
        }

        return $hasIssues ? self::FAILURE : self::SUCCESS;
    }

    private function ensureMembershipTypes(): void
    {
        if ($this->dryRun) {
            return;
        }

        foreach ([
            ['code' => 'single', 'name' => 'Individual'],
            ['code' => 'family', 'name' => 'Family'],
        ] as $type) {
            DB::table('membership_types')->updateOrInsert(
                ['organization_id' => $this->organizationId, 'code' => $type['code']],
                ['name' => $type['name'], 'is_active' => true, 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    private function importMember(object $sourceMember): void
    {
        $sourceUserId = (string) $sourceMember->user_id;
        $user = $this->legacy->table('users')->where('id', $sourceUserId)->first();

        if (! $user) {
            $this->counts['skipped_missing_user']++;
            $this->issue((string) $sourceMember->id, 'legacy_user_missing', "Legacy user [{$sourceUserId}] does not exist.");
            return;
        }

        $existingMemberMapping = $this->mapping('members', (string) $sourceMember->id);
        if ($existingMemberMapping) {
            $this->counts['skipped_existing']++;
            return;
        }

        if ($this->dryRun) {
            $mappedUserId = $this->mappedTargetId('users', $sourceUserId);
            if ($mappedUserId !== null) {
                if (! DB::table('users')->where('id', $mappedUserId)->exists()) {
                    $this->counts['identity_conflicts']++;
                    $this->issue((string) $sourceMember->id, 'stale_user_mapping', "Existing mapping for legacy user [{$sourceUserId}] points to a missing Saflivo user.");
                    return;
                }
                $this->counts['would_reuse_users']++;
            } else {
                $resolution = $this->resolveExistingUser($user, $sourceUserId);
                if ($resolution['conflict']) {
                    $this->counts['identity_conflicts']++;
                    $this->issue((string) $sourceMember->id, $resolution['code'], $resolution['message']);
                    return;
                }
                if ($resolution['user_id'] !== null) {
                    $this->counts['would_reuse_users']++;
                } else {
                    $this->counts['would_create_users']++;
                }
            }
            $this->counts['would_import_members']++;
            return;
        }

        DB::transaction(function () use ($sourceMember, $user, $sourceUserId): void {
            $targetUserId = $this->mappedTargetId('users', $sourceUserId);

            if ($targetUserId && ! DB::table('users')->where('id', $targetUserId)->exists()) {
                throw new \RuntimeException("Existing user mapping for legacy user [{$sourceUserId}] points to a missing Saflivo user.");
            }

            if (! $targetUserId) {
                $resolution = $this->resolveExistingUser($user, $sourceUserId);
                if ($resolution['conflict']) {
                    $this->counts['identity_conflicts']++;
                    $this->issue((string) $sourceMember->id, $resolution['code'], $resolution['message']);
                    return;
                }

                if ($resolution['user_id'] !== null) {
                    $targetUserId = (int) $resolution['user_id'];
                    $this->counts['reused_users']++;
                } else {
                    $targetUserId = $this->createUser($user);
                    $this->counts['imported_users']++;
                }

                $this->saveMapping('users', $sourceUserId, 'users', (string) $targetUserId);
            }

            $this->ensureOrganizationMembership($targetUserId, $user);

            $unitId = $this->mappedTargetId('member_units', (string) ($this->legacy->table('member_details')->where('user_id', $sourceUserId)->value('member_unit_id') ?? ''));

            $legacyMembership = $this->legacy->table('memberships')->where('user_id', $sourceUserId)->first();
            $membershipNumber = null;
            if ($legacyMembership && $legacyMembership->mid !== null) {
                $membershipNumber = app(MembershipNumberService::class)->normalizeManualNumber(
                    Organization::query()->findOrFail($this->organizationId),
                    (string) $legacyMembership->mid
                );
                app(MembershipNumberService::class)->observeManualNumber(
                    Organization::query()->findOrFail($this->organizationId),
                    $membershipNumber
                );
            }

            $legacyDetail = $this->legacy->table('member_details')->where('user_id', $sourceUserId)->first();
            $metadata = [
                'legacy_source' => [
                    'connection' => $this->connectionName,
                    'member_id' => (string) $sourceMember->id,
                    'user_id' => $sourceUserId,
                    'membership_id' => $legacyMembership?->id ? (string) $legacyMembership->id : null,
                ],
                'legacy_profile' => $legacyDetail ? [
                    'civil_id' => $legacyDetail->civil_id ?? null,
                    'passport_no' => $legacyDetail->passport_no ?? null,
                    'passport_expiry' => $legacyDetail->passport_expiry ?? null,
                    'paci' => $legacyDetail->paci ?? null,
                    'sndp_branch' => $legacyDetail->sndp_branch ?? null,
                    'sndp_branch_number' => $legacyDetail->sndp_branch_number ?? null,
                    'sndp_union' => $legacyDetail->sndp_union ?? null,
                    'photo_civil_id_front' => $legacyDetail->photo_civil_id_front ?? null,
                    'photo_civil_id_back' => $legacyDetail->photo_civil_id_back ?? null,
                    'photo_passport_front' => $legacyDetail->photo_passport_front ?? null,
                    'photo_passport_back' => $legacyDetail->photo_passport_back ?? null,
                    'completed' => $legacyDetail->completed ?? null,
                ] : [],
            ];

            $targetMemberId = DB::table('members')->insertGetId([
                'organization_id' => $this->organizationId,
                'user_id' => $targetUserId,
                'unit_id' => $unitId,
                'membership_number' => $membershipNumber,
                'joined_at' => $legacyMembership?->start_date ?: ($sourceMember->created_at ? substr($sourceMember->created_at, 0, 10) : null),
                'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                'created_at' => $sourceMember->created_at ?? now(),
                'updated_at' => $sourceMember->updated_at ?? now(),
            ]);

            $this->saveMapping('members', (string) $sourceMember->id, 'members', (string) $targetMemberId);
            $this->counts['imported_members']++;

            if ($legacyDetail) {
                $this->importDetails($targetUserId, $legacyDetail);
                $this->importContactAndAddressData($targetUserId, $user, $legacyDetail);
                $this->importIdentifications($targetUserId, $legacyDetail);
                $this->importDependants($sourceUserId, (int) $targetMemberId);
            }

            if ($legacyMembership) {
                $this->importMembership($targetMemberId, $legacyMembership);
            }
        }, 3);
    }

    /**
     * Resolve an unmapped legacy identity without merging on weak identifiers.
     * Exact normalized email is the only automatic identity match.
     */
    private function resolveExistingUser(object $legacyUser, string $legacyId): array
    {
        $email = trim((string) ($legacyUser->email ?? ''));
        $phone = trim((string) ($legacyUser->phone ?? ''));

        if ($email !== '') {
            $targetUser = $this->findUserByEmail($email);
            if ($targetUser !== null) {
                $claimed = DataMigrationMapping::query()
                    ->where('organization_id', $this->organizationId)
                    ->where('target_table', 'users')
                    ->where('target_id', (string) $targetUser->id)
                    ->where(function ($query) use ($legacyId): void {
                        $query->where('source_connection', '!=', $this->connectionName)
                            ->orWhere('source_table', '!=', 'users')
                            ->orWhere('source_id', '!=', $legacyId);
                    })
                    ->exists();

                if ($claimed) {
                    return [
                        'user_id' => null,
                        'conflict' => true,
                        'code' => 'legacy_user_email_mapping_conflict',
                        'message' => "Email [{$email}] belongs to a Saflivo user already mapped to a different legacy identity.",
                    ];
                }

                return ['user_id' => (int) $targetUser->id, 'conflict' => false, 'code' => null, 'message' => null];
            }
        }

        if ($phone !== '' && DB::table('users')->where('phone', $phone)->exists()) {
            return [
                'user_id' => null,
                'conflict' => true,
                'code' => 'legacy_user_phone_conflict',
                'message' => "Phone [{$phone}] already belongs to a Saflivo account, but no exact email match was found. Manual identity review is required.",
            ];
        }

        return ['user_id' => null, 'conflict' => false, 'code' => null, 'message' => null];
    }

    private function findUserByEmail(string $email): ?object
    {
        return DB::table('users')
            ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])
            ->first();
    }

    private function ensureOrganizationMembership(int $userId, object $legacyUser): void
    {
        $membership = DB::table('organization_memberships')
            ->where('organization_id', $this->organizationId)
            ->where('user_id', $userId)
            ->first();

        if ($membership === null) {
            DB::table('organization_memberships')->insert([
                'organization_id' => $this->organizationId,
                'user_id' => $userId,
                'status' => 'active',
                'joined_at' => $legacyUser->created_at ?? now(),
                'metadata' => json_encode(['source' => 'legacy_member_import'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function createUser(object $legacyUser): int
    {
        $legacyId = (string) $legacyUser->id;
        $email = trim((string) ($legacyUser->email ?? ''));
        if ($email === '') {
            $email = "legacy-{$legacyId}@import.invalid";
        }

        if ($this->findUserByEmail($email) !== null) {
            throw new \RuntimeException("Email [{$email}] became unavailable during import; no duplicate account was created.");
        }

        $phone = trim((string) ($legacyUser->phone ?? ''));
        if ($phone === '' || DB::table('users')->where('phone', $phone)->exists()) {
            $phone = null;
        }

        $name = trim((string) ($legacyUser->name ?? ''));
        if ($name === '') {
            $name = 'Legacy Member '.$legacyId;
        }

        return (int) DB::table('users')->insertGetId([
            'name' => $name,
            'email' => $email,
            'email_verified_at' => $legacyUser->email_verified_at ?? null,
            'phone' => $phone,
            'password' => $legacyUser->password ?? null,
            'is_system_admin' => false,
            'created_at' => $legacyUser->created_at ?? now(),
            'updated_at' => $legacyUser->updated_at ?? now(),
        ]);
    }

    private function importDetails(int $userId, object $detail): void
    {
        $parts = preg_split('/\s+/', trim((string) ($this->legacy->table('members')->where('user_id', $detail->user_id)->value('name') ?? '')), 3) ?: [];
        DB::table('user_details')->updateOrInsert(
            ['user_id' => $userId],
            [
                'first_name' => $parts[0] ?? null,
                'middle_name' => $parts[1] ?? null,
                'last_name' => $parts[2] ?? null,
                'date_of_birth' => $detail->dob ?? null,
                'gender' => $this->legacy->table('members')->where('user_id', $detail->user_id)->value('gender'),
                'blood_group' => $this->legacy->table('members')->where('user_id', $detail->user_id)->value('blood_group'),
                'whatsapp' => $detail->whatsapp ?? null,
                'profession' => $detail->profession ?? null,
                'company' => $detail->company ?? null,
                'company_address' => $detail->company_address ?? null,
                'created_at' => $detail->created_at ?? now(),
                'updated_at' => now(),
            ]
        );
        $this->counts['imported_details']++;
    }

    private function importContactAndAddressData(int $userId, object $legacyUser, object $detail): void
    {
        $phone = trim((string) ($legacyUser->phone ?? ''));
        $callingCode = preg_replace('/\D+/', '', (string) ($legacyUser->calling_code ?? ''));
        if ($phone !== '') {
            $e164 = '+' . ($callingCode !== '' ? $callingCode : '') . preg_replace('/\D+/', '', $phone);
            DB::table('user_phone_numbers')->updateOrInsert(
                ['user_id' => $userId, 'type' => 'mobile', 'phone_e164' => $e164],
                ['label' => 'Legacy primary phone', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]
            );
        }

        $whatsapp = trim((string) ($detail->whatsapp ?? ''));
        if ($whatsapp !== '') {
            $code = preg_replace('/\D+/', '', (string) ($detail->whatsapp_code ?? ''));
            $e164 = '+' . $code . preg_replace('/\D+/', '', $whatsapp);
            DB::table('user_phone_numbers')->updateOrInsert(
                ['user_id' => $userId, 'type' => 'whatsapp', 'phone_e164' => $e164],
                ['label' => 'Legacy WhatsApp', 'is_primary' => false, 'created_at' => now(), 'updated_at' => now()]
            );
            DB::table('user_details')->where('user_id', $userId)->update([
                'whatsapp' => $whatsapp, 'whatsapp_calling_code' => $code, 'updated_at' => now(),
            ]);
        }

        $emergency = trim((string) ($detail->emergency_phone ?? ''));
        if ($emergency !== '') {
            $code = preg_replace('/\D+/', '', (string) ($detail->emergency_phone_code ?? ''));
            DB::table('user_emergency_contacts')->updateOrInsert(
                ['user_id' => $userId, 'phone_e164' => '+' . $code . preg_replace('/\D+/', '', $emergency)],
                ['contact_name' => 'Legacy emergency contact', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]
            );
        }

        foreach ([['member_local_addresses', 'local'], ['member_permanent_addresses', 'permanent']] as [$table, $type]) {
            if (! $this->legacy->getSchemaBuilder()->hasTable($table)) continue;
            $query = $this->legacy->table($table)->where('user_id', $detail->user_id);
            if ($table === 'member_local_addresses' && $this->legacy->getSchemaBuilder()->hasColumn($table, 'deleted_at')) $query->whereNull('deleted_at');
            foreach ($query->get() as $address) {
                $line1 = trim(implode(' ', array_filter([$address->line_1 ?? null, $address->building ?? null, $address->flat ?? null, $address->floor ?? null])));
                $line2 = trim((string) ($address->line_2 ?? ''));
                if ($line1 === '') continue;
                $metadata = ['legacy_address_id' => $address->id ?? null, 'governorate' => $address->governorate ?? null, 'district' => $address->district ?? null];
                $exists = DB::table('user_addresses')->where('user_id', $userId)->where('address_type', $type)->where('address_line_1', $line1)->exists();
                if (! $exists) DB::table('user_addresses')->insert([
                    'user_id' => $userId, 'address_type' => $type, 'address_line_1' => $line1,
                    'address_line_2' => $line2 ?: null, 'locality' => $address->district ?? $address->governorate ?? null,
                    'city' => $address->city ?? null, 'state' => $address->region ?? null,
                    'postal_code' => $address->zip ?? null, 'country' => $address->country ?? null,
                    'is_primary' => true, 'metadata' => json_encode($metadata), 'created_at' => $address->created_at ?? now(), 'updated_at' => now(),
                ]);
                if ($type === 'permanent' && ! empty($address->contact)) {
                    DB::table('user_details')->where('user_id', $userId)->update(['home_contact' => $address->contact, 'home_contact_country_iso2' => strtoupper(substr((string) ($address->country ?? '') === 'India' ? 'IN' : '', 0, 2)) ?: null, 'updated_at' => now()]);
                }
            }
        }
    }

    private function importIdentifications(int $userId, object $detail): void
    {
        $types = DB::table('identification_types')->pluck('id', 'code');
        foreach ([['civil_id', 'civil_id', null], ['passport', 'passport_no', 'passport_expiry']] as [$code, $numberField, $expiryField]) {
            $number = trim((string) ($detail->{$numberField} ?? ''));
            if ($number === '' || ! isset($types[$code])) continue;
            DB::table('user_identifications')->updateOrInsert(
                ['user_id' => $userId, 'identification_type_id' => $types[$code]],
                ['identification_number' => $number, 'expires_at' => $expiryField ? ($detail->{$expiryField} ?: null) : null,
                 'metadata' => json_encode(['source' => 'legacy_import', 'proof_documents_present' => ! empty($detail->photo_passport_front) || ! empty($detail->photo_passport_back)]),
                 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    private function importDependants(string $legacyUserId, int $memberId): void
    {
        if (! $this->legacy->getSchemaBuilder()->hasTable('member_dependents')) return;
        $types = DB::table('identification_types')->pluck('id', 'code');
        foreach ($this->legacy->table('member_dependents')->where('parent_user_id', $legacyUserId)->get() as $dependent) {
            $name = preg_split('/\s+/', trim((string) $dependent->name), 3) ?: [];
            $dependantId = DB::table('member_dependants')->insertGetId([
                'organization_id' => $this->organizationId, 'first_name' => $name[0] ?? 'Dependent',
                'middle_name' => $name[1] ?? null, 'last_name' => $name[2] ?? null,
                'date_of_birth' => $dependent->dob ?? null, 'gender' => $dependent->gender ?? null,
                'metadata' => json_encode(['legacy_dependent_id' => (string) $dependent->id, 'legacy_parent_member_id' => $memberId,
                    'relationship' => $dependent->type ?? null, 'email' => $dependent->email ?? null,
                    'phone' => $dependent->phone ?? null, 'calling_code' => $dependent->calling_code ?? null,
                    'blood_group' => $dependent->blood_group ?? null, 'avatar' => $dependent->avatar ?? null]),
                'created_at' => $dependent->created_at ?? now(), 'updated_at' => now(),
            ]);
            foreach ([['civil_id', 'civil_id', null], ['passport', 'passport_no', 'passport_expiry']] as [$code, $field, $expiry]) {
                $number = trim((string) ($dependent->{$field} ?? ''));
                if ($number === '' || ! isset($types[$code])) continue;
                DB::table('member_dependant_identifications')->insert([
                    'dependant_id' => $dependantId, 'identification_type_id' => $types[$code],
                    'identification_number' => $number, 'expires_at' => $expiry ? ($dependent->{$expiry} ?: null) : null,
                    'metadata' => json_encode(['source' => 'legacy_import', 'legacy_dependent_id' => (string) $dependent->id]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function importMembership(int $memberId, object $legacyMembership): void
    {
        if ($legacyMembership->mid === null) {
            // Preserve the membership record but do not invent a membership number.
        }

        $code = in_array($legacyMembership->type ?? '', ['single', 'family'], true)
            ? $legacyMembership->type
            : 'single';
        $typeId = DB::table('membership_types')
            ->where('organization_id', $this->organizationId)
            ->where('code', $code)
            ->value('id');

        $status = match ((string) ($legacyMembership->status ?? 'inactive')) {
            'active' => 'active',
            'dormant' => 'dormant',
            'expired' => 'expired',
            'suspended' => 'suspended',
            default => 'cancelled',
        };

        DB::table('memberships')->insert([
            'member_id' => $memberId,
            'membership_type_id' => $typeId,
            'starts_at' => $legacyMembership->start_date ?: now()->toDateString(),
            'ends_at' => $legacyMembership->expiry_date ?: null,
            'status' => $status,
            'status_reason' => null,
            'metadata' => json_encode([
                'legacy_membership_id' => (string) $legacyMembership->id,
                'legacy_mid' => $legacyMembership->mid === null ? null : (string) $legacyMembership->mid,
                'legacy_status' => $legacyMembership->status ?? null,
                'legacy_updated_date' => $legacyMembership->updated_date ?? null,
                'family_in' => $legacyMembership->family_in ?? null,
                'joined_as' => $legacyMembership->joined_as ?? null,
                'introducer_name' => $legacyMembership->introducer_name ?? null,
                'introducer_phone' => $legacyMembership->introducer_phone ?? null,
                'introducer_mid' => $legacyMembership->introducer_mid ?? null,
                'introducer_unit' => $legacyMembership->introducer_unit ?? null,
            ], JSON_THROW_ON_ERROR),
            'created_at' => $legacyMembership->created_at ?? now(),
            'updated_at' => $legacyMembership->updated_at ?? now(),
        ]);

        $this->saveMapping('memberships', (string) $legacyMembership->id, 'memberships', (string) DB::getPdo()->lastInsertId());
        $this->counts['imported_memberships']++;
    }

    private function mapping(string $table, string $sourceId): ?DataMigrationMapping
    {
        return DataMigrationMapping::query()
            ->where('organization_id', $this->organizationId)
            ->where('source_connection', $this->connectionName)
            ->where('source_table', $table)
            ->where('source_id', $sourceId)
            ->first();
    }

    private function mappedTargetId(string $table, string $sourceId): ?int
    {
        if ($sourceId === '') {
            return null;
        }

        $mapping = $this->mapping($table, $sourceId);
        return $mapping ? (int) $mapping->target_id : null;
    }

    private function saveMapping(string $sourceTable, string $sourceId, string $targetTable, string $targetId): void
    {
        DataMigrationMapping::query()->create([
            'migration_run_id' => $this->run->id,
            'organization_id' => $this->organizationId,
            'source_connection' => $this->connectionName,
            'source_table' => $sourceTable,
            'source_id' => $sourceId,
            'target_table' => $targetTable,
            'target_id' => $targetId,
            'source_checksum' => null,
            'mapped_at' => now(),
        ]);
    }

    private function issue(string $sourceId, string $code, string $message): void
    {
        DataMigrationIssue::query()->create([
            'migration_run_id' => $this->run->id,
            'entity' => 'members',
            'source_table' => 'members',
            'source_id' => $sourceId,
            'issue_code' => $code,
            'severity' => 'error',
            'message' => Str::limit($message, 4000),
            'status' => 'open',
        ]);
    }
}
