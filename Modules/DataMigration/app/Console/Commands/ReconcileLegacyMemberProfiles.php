<?php

namespace Modules\DataMigration\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Core\Models\Organization;
use Modules\DataMigration\Models\DataMigrationIssue;
use Modules\DataMigration\Models\DataMigrationMapping;
use Modules\DataMigration\Models\DataMigrationRun;
use Throwable;

/**
 * Reconciles profile data for already-imported legacy members.
 * This command never creates users, members, organization memberships,
 * memberships, or dependants. It only updates existing mapped records and
 * creates missing profile child rows (addresses, phone numbers and IDs).
 */
class ReconcileLegacyMemberProfiles extends Command
{
    protected $signature = 'datamigration:reconcile-legacy-member-profiles
        {organization_id : Destination organization ID}
        {--execute : Apply changes; without this option the command is a dry run}
        {--chunk=100 : Number of legacy members per batch}';

    protected $description = 'Reconcile missing profile data for already-imported legacy members and dependants.';

    private string $connectionName;
    private $legacy;
    private int $organizationId;
    private bool $dryRun;
    private DataMigrationRun $run;

    private array $counts = [
        'source_members' => 0,
        'processed_members' => 0,
        'matched_members' => 0,
        'updated_users' => 0,
        'updated_user_details' => 0,
        'updated_members' => 0,
        'created_phone_numbers' => 0,
        'created_emergency_contacts' => 0,
        'reconciled_addresses' => 0,
        'created_user_identifications' => 0,
        'updated_user_identifications' => 0,
        'updated_dependants' => 0,
        'updated_dependant_metadata' => 0,
        'created_dependant_identifications' => 0,
        'updated_dependant_identifications' => 0,
        'skipped_unmapped' => 0,
        'skipped_inactive_unmapped' => 0,
        'skipped_invalid_dependant_parent' => 0,
        'skipped_empty_source' => 0,
        'issues' => 0,
        'failed' => 0,
    ];

    public function handle(): int
    {
        $this->organizationId = (int) $this->argument('organization_id');
        $this->dryRun = ! $this->option('execute');
        $chunk = max(1, min(500, (int) $this->option('chunk')));
        $this->connectionName = (string) config('datamigration.legacy_connection', 'legacy');

        if (! Organization::query()->whereKey($this->organizationId)->exists()) {
            $this->components->error('Destination organization was not found.');
            return self::FAILURE;
        }

        try {
            $this->legacy = DB::connection($this->connectionName);
            $this->legacy->getPdo();

            foreach (['users', 'members', 'member_details', 'memberships', 'member_dependents', 'member_local_addresses', 'member_permanent_addresses', 'member_relations'] as $table) {
                if (! $this->legacy->getSchemaBuilder()->hasTable($table)) {
                    throw new \RuntimeException("Legacy table [{$table}] is missing.");
                }
            }

            foreach ([
                'users', 'members', 'user_details', 'user_phone_numbers',
                'user_emergency_contacts', 'user_addresses', 'user_identifications',
                'identification_types', 'member_dependants', 'member_dependant_identifications',
                'data_migration_runs', 'data_migration_mappings', 'data_migration_issues',
            ] as $table) {
                if (! Schema::hasTable($table)) {
                    throw new \RuntimeException("Saflivo table [{$table}] is missing. Run migrations first.");
                }
            }

            if (! Schema::hasColumn('user_details', 'home_contact_country_iso2')) {
                throw new \RuntimeException('Saflivo column [user_details.home_contact_country_iso2] is missing. Run the latest migrations first.');
            }
        } catch (Throwable $exception) {
            $this->components->error('Database preflight failed: '.$exception->getMessage());
            return self::FAILURE;
        }

        $this->run = DataMigrationRun::query()->create([
            'organization_id' => $this->organizationId,
            'source_connection' => $this->connectionName,
            'status' => 'running',
            'is_dry_run' => $this->dryRun,
            'options' => [
                'entity' => 'legacy_member_profiles',
                'chunk_size' => $chunk,
                'mode' => $this->dryRun ? 'dry_run' : 'execute',
                'policy' => 'fill_missing_only',
            ],
            'started_at' => now(),
        ]);

        $this->counts['source_members'] = (int) $this->legacy->table('members')->count();
        $this->components->info(($this->dryRun ? 'Dry run' : 'Reconciliation')." started for {$this->counts['source_members']} legacy members.");

        $this->legacy->table('members')->orderBy('id')->chunkById($chunk, function ($rows): void {
            foreach ($rows as $sourceMember) {
                $this->counts['processed_members']++;
                try {
                    $this->reconcileMember($sourceMember);
                } catch (Throwable $exception) {
                    $this->counts['failed']++;
                    $this->recordIssue('members', (string) $sourceMember->id, 'member_profile_reconcile_failed', $exception->getMessage());
                }
            }
            $this->line("Processed {$this->counts['processed_members']} / {$this->counts['source_members']}");
        }, 'id');

        $this->reconcileDependants($chunk);

        $this->run->update([
            'status' => $this->counts['failed'] > 0 || $this->counts['issues'] > 0 ? 'completed_with_issues' : 'completed',
            'summary' => $this->counts,
            'completed_at' => now(),
        ]);

        $this->newLine();
        $this->table(['Metric', 'Count'], collect($this->counts)->map(fn ($value, $key) => [$key, $value])->values()->all());
        $this->line('Migration run ID: '.$this->run->id);

        if ($this->dryRun) {
            $this->components->warn('Dry run only. Profile records were not changed. Run metadata and diagnostic issue records were saved.');
        } elseif ($this->counts['failed'] > 0 || $this->counts['issues'] > 0) {
            $this->components->warn('Reconciliation completed with issues. Review data_migration_issues for this run.');
        } else {
            $this->components->success('Legacy member profile reconciliation completed.');
        }

        return $this->counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function reconcileMember(object $sourceMember): void
    {
        $memberMapping = $this->mapping('members', (string) $sourceMember->id);
        $userMapping = $this->mapping('users', (string) ($sourceMember->user_id ?? ''));

        if (! $memberMapping || ! $userMapping || $memberMapping->target_table !== 'members' || $userMapping->target_table !== 'users') {
            if ($this->isInactiveUnmappedOrphan($sourceMember)) {
                $this->counts['skipped_inactive_unmapped']++;
                return;
            }

            $this->counts['skipped_unmapped']++;
            $this->recordIssue('members', (string) $sourceMember->id, 'existing_member_mapping_missing', 'A valid existing member and user mapping is required; no records were created.');
            return;
        }

        $member = DB::table('members')
            ->where('id', $memberMapping->target_id)
            ->where('organization_id', $this->organizationId)
            ->first();
        $user = DB::table('users')->where('id', $userMapping->target_id)->first();

        if (! $member || ! $user || (int) $member->user_id !== (int) $user->id) {
            $this->counts['skipped_unmapped']++;
            $this->recordIssue('members', (string) $sourceMember->id, 'existing_mapping_target_invalid', 'The existing mapping does not resolve to a matching destination member and user.');
            return;
        }

        $this->counts['matched_members']++;
        $sourceUser = $this->legacy->table('users')->where('id', $sourceMember->user_id)->first();
        $detail = $this->legacy->table('member_details')->where('user_id', $sourceMember->user_id)->first();
        $localAddress = $this->legacy->table('member_local_addresses')
            ->where('user_id', $sourceMember->user_id)
            ->whereNull('deleted_at')
            ->first();
        $permanentAddress = $this->legacy->table('member_permanent_addresses')
            ->where('user_id', $sourceMember->user_id)
            ->first();

        DB::transaction(function () use ($sourceMember, $sourceUser, $detail, $localAddress, $permanentAddress, $member, $user): void {
            if ($sourceUser) {
                $this->fillMissing('users', ['id' => $user->id], [
                    'name' => $sourceUser->name ?? null,
                    'phone' => $this->phoneE164($sourceUser->calling_code ?? null, $sourceUser->phone ?? null),
                ], 'updated_users');

                $this->reconcilePhone($user->id, 'mobile', $sourceUser->calling_code ?? null, $sourceUser->phone ?? null);
            }

            $memberName = trim((string) ($sourceMember->name ?? ''));
            $nameParts = preg_split('/\s+/', $memberName, 3) ?: [];
            $userDetailValues = [
                'first_name' => $nameParts[0] ?? null,
                'middle_name' => $nameParts[1] ?? null,
                'last_name' => $nameParts[2] ?? null,
                'gender' => $sourceMember->gender ?? null,
                'blood_group' => $sourceMember->blood_group ?? null,
                'home_contact' => $permanentAddress->contact ?? null,
                'home_contact_country_iso2' => ! $this->isMissing($permanentAddress->contact ?? null)
                    ? $this->countryIso2FromLegacyCountry($permanentAddress->country ?? null)
                    : null,
            ];

            if ($detail) {
                $userDetailValues += [
                    'date_of_birth' => $detail->dob ?? null,
                    'whatsapp' => $detail->whatsapp ?? null,
                    'whatsapp_calling_code' => $detail->whatsapp_code ?? null,
                    'profession' => $detail->profession ?? null,
                    'company' => $detail->company ?? null,
                    'company_address' => $detail->company_address ?? null,
                ];
            }

            $this->fillMissing('user_details', ['user_id' => $user->id], $userDetailValues, 'updated_user_details');

            if ($detail) {
                $this->reconcilePhone($user->id, 'whatsapp', $detail->whatsapp_code ?? null, $detail->whatsapp ?? null);
                $this->reconcileEmergencyContact($user->id, $detail->emergency_phone_code ?? null, $detail->emergency_phone ?? null);
                $this->reconcileIdentification((int) $user->id, 'civil_id', $detail->civil_id ?? null, null);
                $this->reconcileIdentification((int) $user->id, 'passport', $detail->passport_no ?? null, $detail->passport_expiry ?? null);

                $memberMetadata = $this->decodeJson($member->metadata ?? null);
                $legacyProfile = (array) ($memberMetadata['legacy_profile'] ?? []);
                foreach ([
                    'paci', 'sndp_branch', 'sndp_branch_number', 'sndp_union',
                    'photo_civil_id_front', 'photo_civil_id_back',
                    'photo_passport_front', 'photo_passport_back', 'completed',
                ] as $field) {
                    $value = $detail->{$field} ?? null;
                    if ($this->isMissing($legacyProfile[$field] ?? null) && ! $this->isMissing($value)) {
                        $legacyProfile[$field] = $value;
                    }
                }
                if ($legacyProfile !== []) {
                    $memberMetadata['legacy_profile'] = $legacyProfile;
                    $this->updateJsonIfChanged('members', ['id' => $member->id], 'metadata', $memberMetadata, 'updated_members');
                }
            }

            // Addresses and home contact are independent of member_details.
            $this->reconcileAddress((int) $user->id, 'local', $localAddress);
            $this->reconcileAddress((int) $user->id, 'permanent', $permanentAddress);
        }, 3);
    }

    private function isInactiveUnmappedOrphan(object $sourceMember): bool
    {
        if ((int) ($sourceMember->active ?? 1) !== 0 || empty($sourceMember->user_id)) {
            return false;
        }

        $userId = (int) $sourceMember->user_id;
        $memberId = (int) $sourceMember->id;

        $hasMembership = $this->legacy->table('memberships')->where('user_id', $userId)->exists();
        $hasDependants = $this->legacy->table('member_dependents')->where('parent_user_id', $userId)->exists();
        $hasRelationships = $this->legacy->table('member_relations')
            ->where('member_id', $memberId)
            ->orWhere('related_member_id', $memberId)
            ->exists();

        return ! $hasMembership && ! $hasDependants && ! $hasRelationships;
    }

    
    private function reconcileDependants(int $chunk): void
    {
        $this->legacy->table('member_dependents')
            ->orderBy('id')
            ->chunkById($chunk, function ($rows): void {
                foreach ($rows as $source) {
                    try {
                        DB::transaction(function () use ($source): void {
                            $sourceDependantId = (int) $source->id;

                            $mapping = $this->mapping(
                                'member_dependents',
                                (string) $sourceDependantId
                            );

                            if (! $mapping || $mapping->target_table !== 'member_dependants') {
                                $this->counts['skipped_unmapped']++;
                                return;
                            }

                            $dependant = DB::table('member_dependants')
                                ->where('id', $mapping->target_id)
                                ->where('organization_id', $this->organizationId)
                                ->first();

                            if (! $dependant) {
                                $this->counts['skipped_unmapped']++;

                                $this->recordIssue(
                                    'member_dependents',
                                    (string) $sourceDependantId,
                                    'existing_dependant_mapping_invalid',
                                    'The mapped destination dependant does not exist in this organization.'
                                );

                                return;
                            }

                            if (! $this->dependantBelongsToMappedParent($source, $dependant)) {
                                $this->counts['skipped_invalid_dependant_parent']++;

                                $this->recordIssue(
                                    'member_dependents',
                                    (string) $sourceDependantId,
                                    'dependant_parent_mapping_invalid',
                                    'The dependant source owner does not resolve to an existing Member in this organization, or the destination dependant owner metadata does not match.'
                                );

                                return;
                            }

                            // Reconcile dependant name and basic profile fields.
                            $name = trim((string) ($source->name ?? ''));

                            $parts = preg_split('/\s+/', $name, 3) ?: [];

                            $this->fillMissing(
                                'member_dependants',
                                [
                                    'id' => $dependant->id,
                                    'organization_id' => $this->organizationId,
                                ],
                                [
                                    'first_name' => $parts[0] ?? null,
                                    'middle_name' => $parts[1] ?? null,
                                    'last_name' => $parts[2] ?? null,
                                    'date_of_birth' => $source->dob ?? null,
                                    'gender' => $source->gender ?? null,
                                ],
                                'updated_dependants'
                            );

                            // Reconcile legacy profile metadata without overwriting
                            // existing non-empty metadata values.
                            $dependantMetadata = $this->decodeJson(
                                $dependant->metadata ?? null
                            );

                            $legacyDependantProfile = (array) (
                                $dependantMetadata['legacy_profile'] ?? []
                            );

                            foreach ([
                                'type',
                                'email',
                                'calling_code',
                                'phone',
                                'blood_group',
                                'photo_civil_id_front',
                                'photo_civil_id_back',
                                'photo_passport_front',
                                'photo_passport_back',
                            ] as $field) {
                                $value = $source->{$field} ?? null;

                                if (
                                    $this->isMissing($legacyDependantProfile[$field] ?? null)
                                    && ! $this->isMissing($value)
                                ) {
                                    $legacyDependantProfile[$field] = $value;
                                }
                            }

                            if ($legacyDependantProfile !== []) {
                                $dependantMetadata['legacy_profile'] = $legacyDependantProfile;

                                $this->updateJsonIfChanged(
                                    'member_dependants',
                                    ['id' => $dependant->id],
                                    'metadata',
                                    $dependantMetadata,
                                    'updated_dependant_metadata'
                                );
                            }

                            // Always pass both IDs:
                            // sourceDependantId = legacy ID
                            // dependant->id = Saflivo ID
                            $this->reconcileDependantIdentification(
                                $sourceDependantId,
                                (int) $dependant->id,
                                'civil_id',
                                $source->civil_id ?? null,
                                null
                            );

                            $this->reconcileDependantIdentification(
                                $sourceDependantId,
                                (int) $dependant->id,
                                'passport',
                                $source->passport_no ?? null,
                                $source->passport_expiry ?? null
                            );
                        }, 3);
                    } catch (Throwable $exception) {
                        $this->counts['failed']++;

                        $this->recordIssue(
                            'member_dependents',
                            (string) $source->id,
                            'dependant_profile_reconcile_failed',
                            $exception->getMessage()
                        );
                    }
                }
            }, 'id');
    }


    private function dependantBelongsToMappedParent(object $source, object $dependant): bool
    {
        $sourceParentUserId = $this->clean($source->parent_user_id ?? null);
        if ($sourceParentUserId === null) {
            return false;
        }

        $userMapping = $this->mapping('users', $sourceParentUserId);
        if (! $userMapping || $userMapping->target_table !== 'users') {
            return false;
        }

        $parentUserExists = DB::table('users')->where('id', $userMapping->target_id)->exists();
        $parentMemberExists = DB::table('members')
            ->where('organization_id', $this->organizationId)
            ->where('user_id', $userMapping->target_id)
            ->exists();

        if (! $parentUserExists || ! $parentMemberExists) {
            return false;
        }

        $metadata = $this->decodeJson($dependant->metadata ?? null);
        $legacySource = (array) ($metadata['legacy_source'] ?? []);
        $destinationSourceParent = $this->clean($legacySource['parent_user_id'] ?? null);

        return $destinationSourceParent !== null && $destinationSourceParent === $sourceParentUserId;
    }

    private function reconcilePhone(int $userId, string $type, mixed $callingCode, mixed $phone): void
    {
        $e164 = $this->phoneE164($callingCode, $phone);
        if (! $e164) {
            $this->counts['skipped_empty_source']++;
            return;
        }

        $exists = DB::table('user_phone_numbers')
            ->where('user_id', $userId)
            ->where('type', $type)
            ->where('phone_e164', $e164)
            ->exists();
        if ($exists) {
            return;
        }

        $typeExists = DB::table('user_phone_numbers')->where('user_id', $userId)->where('type', $type)->exists();
        if ($typeExists) {
            $this->recordIssue('users', (string) $userId, 'phone_number_conflict', "A different {$type} number already exists; legacy value {$e164} was not added.", 'warning');
            return;
        }

        $this->counts['created_phone_numbers']++;
        if (! $this->dryRun) {
            DB::table('user_phone_numbers')->insert([
                'user_id' => $userId,
                'type' => $type,
                'phone_e164' => $e164,
                'country_iso2' => $this->countryIso2FromCallingCode($callingCode),
                'is_primary' => $type === 'mobile',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function reconcileEmergencyContact(int $userId, mixed $callingCode, mixed $phone): void
    {
        $e164 = $this->phoneE164($callingCode, $phone);
        if (! $e164) {
            $this->counts['skipped_empty_source']++;
            return;
        }

        if (DB::table('user_emergency_contacts')->where('user_id', $userId)->where('phone_e164', $e164)->exists()) {
            return;
        }

        if (DB::table('user_emergency_contacts')->where('user_id', $userId)->exists()) {
            $this->recordIssue('users', (string) $userId, 'emergency_contact_conflict', 'An emergency contact already exists; legacy emergency phone was not added.', 'warning');
            return;
        }

        $this->counts['created_emergency_contacts']++;
        if (! $this->dryRun) {
            DB::table('user_emergency_contacts')->insert([
                'user_id' => $userId,
                'contact_name' => 'Legacy emergency contact',
                'phone_e164' => $e164,
                'country_iso2' => $this->countryIso2FromCallingCode($callingCode),
                'is_primary' => true,
                'notes' => 'Imported from legacy emergency phone; contact name was not supplied by source.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function reconcileAddress(int $userId, string $type, ?object $source): void
    {
        if (! $source) {
            return;
        }

        $line1 = trim((string) ($source->line_1 ?? ''));
        if ($line1 === '') {
            return;
        }

        $existing = DB::table('user_addresses')
            ->where('user_id', $userId)
            ->where('address_type', $type)
            ->orderBy('id')
            ->first();

        $values = $type === 'local' ? [
            'address_line_1' => $line1,
            'address_line_2' => $this->joinNonEmpty([$source->building ?? null, $source->floor ?? null, $source->flat ?? null]),
            'locality' => $source->district ?? $source->governorate ?? null,
            'city' => $source->city ?? null,
            'state' => $source->region ?? null,
            'postal_code' => $source->zip ?? null,
            'country' => $source->country ?? null,
        ] : [
            'address_line_1' => $line1,
            'address_line_2' => $source->line_2 ?? null,
            'locality' => $source->district ?? null,
            'city' => $source->city ?? null,
            'state' => $source->region ?? null,
            'postal_code' => $source->zip ?? null,
            'country' => $source->country ?? null,
        ];

        $metadata = $type === 'local' ? [
            'legacy_governorate' => $source->governorate ?? null,
            'legacy_building' => $source->building ?? null,
            'legacy_floor' => $source->floor ?? null,
            'legacy_flat' => $source->flat ?? null,
        ] : [
            'legacy_contact' => $source->contact ?? null,
        ];

        if (! $existing) {
            $this->counts['reconciled_addresses']++;
            if (! $this->dryRun) {
                DB::table('user_addresses')->insert($values + [
                    'user_id' => $userId,
                    'address_type' => $type,
                    'is_primary' => true,
                    'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            return;
        }

        $changes = [];
        foreach ($values as $field => $value) {
            if ($this->isMissing($existing->{$field} ?? null) && ! $this->isMissing($value)) {
                $changes[$field] = $value;
            }
        }

        $currentMetadata = $this->decodeJson($existing->metadata ?? null);
        foreach ($metadata as $key => $value) {
            if ($this->isMissing($currentMetadata[$key] ?? null) && ! $this->isMissing($value)) {
                $currentMetadata[$key] = $value;
            }
        }
        if ($currentMetadata != $this->decodeJson($existing->metadata ?? null)) {
            $changes['metadata'] = json_encode($currentMetadata, JSON_THROW_ON_ERROR);
        }

        if ($changes !== []) {
            $this->counts['reconciled_addresses']++;
            if (! $this->dryRun) {
                DB::table('user_addresses')->where('id', $existing->id)->update($changes + ['updated_at' => now()]);
            }
        }
    }

    private function reconcileIdentification(int $userId, string $code, mixed $number, mixed $expiry): void
    {
        $typeId = DB::table('identification_types')->where('code', $code)->value('id');
        if (! $typeId) {
            $this->recordIssue('member_details', (string) $userId, 'identification_type_missing', "Identification type [{$code}] is not configured.");
            return;
        }

        $number = $this->clean($number);
        if ($number === null) {
            return;
        }

        $existing = DB::table('user_identifications')
            ->where('user_id', $userId)
            ->where('identification_type_id', $typeId)
            ->first();

        if (! $existing) {
            $this->counts['created_user_identifications']++;
            if (! $this->dryRun) {
                DB::table('user_identifications')->insert([
                    'user_id' => $userId,
                    'identification_type_id' => $typeId,
                    'identification_number' => $number,
                    'expires_at' => $this->date($expiry),
                    'metadata' => json_encode(['source' => 'legacy']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            return;
        }

        $existingNumber = $this->clean($existing->identification_number);
        if ($existingNumber !== null && $this->normalizeIdentification($existingNumber) !== $this->normalizeIdentification($number)) {
            $this->recordIssue('member_details', (string) $userId, 'identification_number_conflict', "Existing {$code} differs from legacy source; existing number and expiry were preserved.", 'warning');
            return;
        }

        $changes = [];
        if ($existingNumber === null) {
            $changes['identification_number'] = $number;
        }
        if (empty($existing->expires_at) && $this->date($expiry)) {
            $changes['expires_at'] = $this->date($expiry);
        }

        if ($changes !== []) {
            $this->counts['updated_user_identifications']++;
            if (! $this->dryRun) {
                DB::table('user_identifications')->where('id', $existing->id)->update($changes + ['updated_at' => now()]);
            }
        }
    }

    
    private function reconcileDependantIdentification(
        int $sourceDependantId,
        int $dependantId,
        string $code,
        mixed $number,
        mixed $expiry
    ): void {
        $typeId = DB::table('identification_types')
            ->where('code', $code)
            ->value('id');

        if (! $typeId) {
            $this->recordIssue(
                'member_dependents',
                (string) $sourceDependantId,
                'identification_type_missing',
                "Identification type [{$code}] is not configured."
            );

            return;
        }

        $number = $this->clean($number);

        if ($number === null) {
            return;
        }

        $existing = DB::table('member_dependant_identifications')
            ->where('dependant_id', $dependantId)
            ->where('identification_type_id', $typeId)
            ->orderBy('id')
            ->first();

        // No existing identification: create it.
        if (! $existing) {
            $this->counts['created_dependant_identifications']++;

            if (! $this->dryRun) {
                DB::table('member_dependant_identifications')->insert([
                    'dependant_id' => $dependantId,
                    'identification_type_id' => $typeId,
                    'identification_number' => $number,
                    'expires_at' => $this->date($expiry),
                    'metadata' => json_encode(['source' => 'legacy']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return;
        }

        $existingNumber = $this->clean($existing->identification_number);

        // Compare normalized identification numbers.
        if (
            $existingNumber !== null
            && $this->normalizeIdentification($existingNumber)
                !== $this->normalizeIdentification($number)
        ) {
            // Preserve existing data and record the CORRECT legacy source ID.
            $this->recordIssue(
                'member_dependents',
                (string) $sourceDependantId,
                'dependant_identification_conflict',
                "Existing {$code} differs from legacy source; existing number and expiry were preserved.",
                'warning'
            );

            return;
        }

        // Fill only missing values. Never overwrite populated values.
        $changes = [];

        if ($existingNumber === null) {
            $changes['identification_number'] = $number;
        }

        if (empty($existing->expires_at) && $this->date($expiry)) {
            $changes['expires_at'] = $this->date($expiry);
        }

        if ($changes !== []) {
            $this->counts['updated_dependant_identifications']++;

            if (! $this->dryRun) {
                DB::table('member_dependant_identifications')
                    ->where('id', $existing->id)
                    ->update($changes + [
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    private function fillMissing(string $table, array $where, array $values, string $counter): void
    {
        $existing = DB::table($table)->where($where)->first();
        $changes = [];
        foreach ($values as $field => $value) {
            if ($this->isMissing($value)) {
                continue;
            }
            $current = $existing?->{$field} ?? null;
            if ($this->isMissing($current)) {
                $changes[$field] = $value;
            }
        }

        if ($changes === []) {
            return;
        }

        $this->counts[$counter]++;
        if ($this->dryRun) {
            return;
        }

        if ($existing) {
            DB::table($table)->where($where)->update($changes + ['updated_at' => now()]);
        } elseif ($table === 'user_details') {
            DB::table($table)->insert($changes + ['user_id' => $where['user_id'], 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function updateJsonIfChanged(string $table, array $where, string $column, array $value, string $counter): void
    {
        $existing = DB::table($table)->where($where)->value($column);
        $current = $this->decodeJson($existing);
        if ($current == $value) {
            return;
        }

        $this->counts[$counter]++;
        if (! $this->dryRun) {
            DB::table($table)->where($where)->update([$column => json_encode($value, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        }
    }

    private function mapping(string $sourceTable, string $sourceId): ?DataMigrationMapping
    {
        if ($sourceId === '') {
            return null;
        }

        return DataMigrationMapping::query()
            ->where('organization_id', $this->organizationId)
            ->where('source_connection', $this->connectionName)
            ->where('source_table', $sourceTable)
            ->where('source_id', $sourceId)
            ->first();
    }

    private function recordIssue(string $sourceTable, string $sourceId, string $code, string $message, string $severity = 'error'): void
    {
        $this->counts['issues']++;

        // Run and issue metadata are audit records; dry-run never writes profile data.
        DataMigrationIssue::query()->create([
            'migration_run_id' => $this->run->id,
            'entity' => 'member_profiles',
            'source_table' => $sourceTable,
            'source_id' => $sourceId,
            'issue_code' => $code,
            'severity' => $severity,
            'message' => Str::limit($message, 4000),
            'status' => 'open',
        ]);
    }

    private function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_object($value)) {
            return (array) $value;
        }
        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function isMissing(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    private function normalizeIdentification(string $value): string
    {
        return strtoupper((string) preg_replace('/\s+/u', '', trim($value)));
    }

    private function countryIso2FromCallingCode(mixed $callingCode): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $callingCode);
        if ($digits === '') {
            return null;
        }

        try {
            $region = \libphonenumber\PhoneNumberUtil::getInstance()->getRegionCodeForCountryCode((int) $digits);
            return is_string($region) && preg_match('/^[A-Z]{2}$/', $region) ? $region : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function countryIso2FromLegacyCountry(mixed $country): ?string
    {
        $country = strtolower(trim((string) $country));
        return match ($country) {
            'india', 'republic of india' => 'IN',
            'kuwait', 'state of kuwait' => 'KW',
            default => null,
        };
    }

    private function phoneE164(mixed $callingCode, mixed $phone): ?string
    {
        $phone = preg_replace('/\D+/', '', (string) $phone);
        $code = preg_replace('/\D+/', '', (string) $callingCode);
        if ($phone === '') return null;
        if (str_starts_with((string) $phone, '00')) $phone = substr($phone, 2);
        if ($code !== '' && ! str_starts_with($phone, $code)) $phone = $code.$phone;
        return $phone !== '' ? '+'.$phone : null;
    }

    private function clean(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        return $value === '' ? null : $value;
    }

    private function date(mixed $value): ?string
    {
        $value = $this->clean($value);
        if (! $value) return null;
        try { return \Illuminate\Support\Carbon::parse($value)->toDateString(); }
        catch (Throwable) { return null; }
    }

    private function joinNonEmpty(array $values): ?string
    {
        $values = array_values(array_filter(array_map(fn ($value) => $this->clean($value), $values)));
        return $values ? implode(', ', $values) : null;
    }
}
