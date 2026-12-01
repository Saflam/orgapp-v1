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

            foreach (['users', 'user_details', 'members', 'memberships', 'membership_types', 'units'] as $table) {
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

        $status = $this->counts['failed'] > 0 ? 'completed_with_issues' : 'completed';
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
        } elseif ($this->counts['failed'] > 0) {
            $this->components->warn('Import finished with errors. Review data_migration_issues before proceeding.');
        } else {
            $this->components->success('Member import completed.');
        }

        return $this->counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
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
            $this->counts['would_import_members']++;
            return;
        }

        DB::transaction(function () use ($sourceMember, $user, $sourceUserId): void {
            $targetUserId = $this->mappedTargetId('users', $sourceUserId);

            if (! $targetUserId) {
                $targetUserId = $this->createUser($user);
                $this->saveMapping('users', $sourceUserId, 'users', (string) $targetUserId);
                $this->counts['imported_users']++;
            }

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
            }

            if ($legacyMembership) {
                $this->importMembership($targetMemberId, $legacyMembership);
            }
        }, 3);
    }

    private function createUser(object $legacyUser): int
    {
        $legacyId = (string) $legacyUser->id;
        $email = trim((string) ($legacyUser->email ?? ''));
        if ($email === '' || DB::table('users')->where('email', $email)->exists()) {
            $email = "legacy-{$legacyId}@import.invalid";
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
