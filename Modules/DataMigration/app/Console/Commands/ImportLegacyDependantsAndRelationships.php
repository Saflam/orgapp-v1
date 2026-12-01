<?php

namespace Modules\DataMigration\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Core\Models\Organization;
use Modules\DataMigration\Models\DataMigrationIssue;
use Modules\DataMigration\Models\DataMigrationMapping;
use Modules\DataMigration\Models\DataMigrationRun;
use Throwable;

/**
 * Imports legacy dependants and the complete legacy member relationship graph.
 *
 * Reciprocal legacy rows are consolidated into one destination relationship.
 * Every source member_relations.id still receives its own mapping row.
 */
class ImportLegacyDependantsAndRelationships extends Command
{
    protected $signature = 'datamigration:import-dependants
        {organization_id : Destination organization ID}
        {--execute : Write imported records; without this option the command is a dry run}';

    protected $description = 'Import legacy dependants and member/dependant relationships into Saflivo.';

    private string $connectionName;
    private $legacy;
    private int $organizationId;
    private bool $dryRun;
    private DataMigrationRun $run;

    private array $counts = [
        'source_dependants' => 0,
        'dependant_groups' => 0,
        'imported_dependants' => 0,
        'would_import_dependants' => 0,
        'merged_dependant_rows' => 0,
        'mapped_dependants' => 0,
        'source_relationship_rows' => 0,
        'logical_relationships' => 0,
        'imported_relationships' => 0,
        'would_import_relationships' => 0,
        'mapped_relationship_rows' => 0,
        'skipped_existing' => 0,
        'warnings' => 0,
        'failed' => 0,
    ];

    /** @var array<string, int> */
    private array $dependantTargetIds = [];

    /** @var array<string, string> */
    private array $dependantGroupBySourceId = [];

    /** @var array<int, string> */
    private array $relationshipTypeSlugs = [];
    private int $nextVirtualDependantId = -1;

    public function handle(): int
    {
        $this->organizationId = (int) $this->argument('organization_id');
        $this->dryRun = ! $this->option('execute');
        $this->connectionName = (string) config('datamigration.legacy_connection', 'legacy');

        if (! Organization::query()->whereKey($this->organizationId)->exists()) {
            $this->components->error('Destination organization was not found.');

            return self::FAILURE;
        }

        try {
            $this->legacy = DB::connection($this->connectionName);
            $this->legacy->getPdo();

            foreach (['members', 'member_dependents', 'member_relations', 'member_enums'] as $table) {
                if (! $this->legacy->getSchemaBuilder()->hasTable($table)) {
                    throw new \RuntimeException("Legacy table [{$table}] is missing.");
                }
            }

            foreach ([
                'members',
                'member_dependants',
                'member_relationships',
                'member_dependant_relationships',
                'dependant_relationships',
                'data_migration_runs',
                'data_migration_mappings',
                'data_migration_issues',
            ] as $table) {
                if (! Schema::hasTable($table)) {
                    throw new \RuntimeException("Saflivo table [{$table}] is missing. Run Saflivo migrations first.");
                }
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
                'entity' => 'dependants_and_relationships',
                'includes' => [
                    'member_dependents',
                    'member_relations',
                ],
                'reciprocal_rows' => 'consolidated',
                'live_sync_events' => false,
            ],
            'started_at' => now(),
        ]);

        try {
            $this->importDependants();
            $this->importRelationships();
        } catch (Throwable $exception) {
            $this->counts['failed']++;
            $this->recordIssue(
                entity: 'dependants_and_relationships',
                sourceTable: null,
                sourceId: null,
                code: 'import_run_failed',
                severity: 'error',
                message: $exception->getMessage(),
            );
        }

        $status = $this->counts['failed'] > 0
            ? 'completed_with_issues'
            : 'completed';

        $this->run->update([
            'status' => $status,
            'summary' => $this->counts,
            'completed_at' => now(),
        ]);

        $this->newLine();
        $this->table(
            ['Metric', 'Count'],
            collect($this->counts)->map(fn ($value, $key) => [$key, $value])->values()->all()
        );
        $this->line('Migration run ID: '.$this->run->id);

        if ($this->dryRun) {
            $this->components->warn('Dry run only. No dependant or relationship records were written.');
        } elseif ($this->counts['failed'] > 0) {
            $this->components->warn('Import finished with errors. Review data_migration_issues.');
        } else {
            $this->components->success('Dependant and relationship import completed.');
        }

        return $this->counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function importDependants(): void
    {
        $sourceRows = $this->legacy->table('member_dependents')
            ->orderBy('id')
            ->get();

        $this->counts['source_dependants'] = $sourceRows->count();

        $groups = [];
        foreach ($sourceRows as $source) {
            $key = $this->dependantIdentityKey($source);
            $groups[$key][] = $source;
            $this->dependantGroupBySourceId[(string) $source->id] = $key;
        }

        $this->counts['dependant_groups'] = count($groups);
        $this->counts['merged_dependant_rows'] = max(0, $sourceRows->count() - count($groups));

        foreach ($groups as $identityKey => $rows) {
            try {
                $this->importDependantGroup((string) $identityKey, $rows);
            } catch (Throwable $exception) {
                $this->counts['failed']++;
                $this->recordIssue(
                    entity: 'dependants',
                    sourceTable: 'member_dependents',
                    sourceId: (string) $rows[0]->id,
                    code: 'dependant_import_failed',
                    severity: 'error',
                    message: $exception->getMessage(),
                    details: ['source_ids' => array_map(fn ($row) => (string) $row->id, $rows)],
                );
            }
        }
    }

    private function dependantIdentityKey(object $source): string
    {
        $parentUserId = trim((string) ($source->parent_user_id ?? ''));

        // Without an owner we cannot safely deduplicate across source rows.
        if ($parentUserId === '') {
            return 'source:'.(string) $source->id;
        }

        $civilId = mb_strtoupper((string) preg_replace('/\s+/u', '', trim((string) ($source->civil_id ?? ''))));
        $name = mb_strtolower((string) preg_replace('/\s+/u', ' ', trim((string) ($source->name ?? ''))));
        $dob = $this->dateValue($source->dob ?? null) ?? '';

        // A civil ID is not sufficient by itself: legacy data contains
        // placeholder IDs and IDs reused by different dependants. Require
        // corroborating name and DOB before grouping records by civil ID.
        if ($name === '' || $dob === '') {
            return 'source:'.(string) $source->id;
        }

        if ($civilId !== '' && ! $this->isPlaceholderCivilId($civilId)) {
            return 'parent:'.$parentUserId.'|civil:'.$civilId.'|name:'.$name.'|dob:'.$dob;
        }

        // Missing or placeholder civil IDs fall back to owner + name + DOB.
        return 'parent:'.$parentUserId.'|name:'.$name.'|dob:'.$dob;
    }

    private function isPlaceholderCivilId(string $civilId): bool
    {
        // Known legacy placeholder values and repeated-digit sentinel IDs.
        if (in_array($civilId, ['300000000000', '000000000000', '111111111111', '999999999999'], true)) {
            return true;
        }

        return preg_match('/^(\d)\1+$/', $civilId) === 1;
    }

    /**
     * @param array<int, object> $rows
     */
    private function importDependantGroup(string $identityKey, array $rows): void
    {
        usort($rows, fn ($a, $b) => (int) $a->id <=> (int) $b->id);

        $sourceIds = array_map(fn ($row) => (string) $row->id, $rows);
        $existingMappings = $this->sourceMappings('member_dependents', $sourceIds);
        $existingTargetIds = $existingMappings
            ->pluck('target_id')
            ->filter()
            ->unique()
            ->values();

        if ($existingMappings->count() > 0 && (
            $existingMappings->count() !== count($sourceIds)
            || $existingTargetIds->count() !== 1
        )) {
            $this->counts['failed']++;
            $this->recordIssue(
                entity: 'dependants',
                sourceTable: 'member_dependents',
                sourceId: $sourceIds[0],
                code: 'dependant_mapping_conflict',
                severity: 'error',
                message: 'Existing source mappings for this duplicate group are incomplete or point to different destination dependants.',
                details: ['source_ids' => $sourceIds, 'mapped_target_ids' => $existingTargetIds->all()],
            );

            return;
        }

        if ($existingMappings->count() === count($rows)) {
            $targetId = (int) $existingTargetIds->first();
            $targetExists = DB::table('member_dependants')
                ->where('organization_id', $this->organizationId)
                ->where('id', $targetId)
                ->exists();

            if (! $targetExists || $existingMappings->contains(fn ($mapping) => $mapping->target_table !== 'member_dependants')) {
                $this->counts['failed']++;
                $this->recordIssue(
                    entity: 'dependants',
                    sourceTable: 'member_dependents',
                    sourceId: $sourceIds[0],
                    code: 'existing_dependant_mapping_invalid',
                    severity: 'error',
                    message: 'An existing dependant mapping points to a missing or incorrect destination record.',
                    details: ['source_ids' => $sourceIds, 'target_id' => $targetId],
                );

                return;
            }

            foreach ($sourceIds as $sourceId) {
                $this->dependantTargetIds[$sourceId] = $targetId;
            }
            $this->counts['skipped_existing']++;
            return;
        }

        if ($this->dryRun) {
            $virtualId = $this->nextVirtualDependantId--;
            foreach ($sourceIds as $sourceId) {
                $this->dependantTargetIds[$sourceId] = $virtualId;
            }
            $this->counts['would_import_dependants']++;
            return;
        }

        DB::transaction(function () use ($rows, $sourceIds, $identityKey): void {
            $lockedMappings = $this->sourceMappings('member_dependents', $sourceIds, lock: true);
            if ($lockedMappings->isNotEmpty()) {
                throw new \RuntimeException('A dependant mapping appeared during import. Rerun to verify the group.');
            }

            // Keep the latest legacy row as the sole source of dependant
            // attributes. Earlier duplicate rows are retained only as source
            // aliases so their relationship endpoints continue to resolve.
            $retainedSource = $rows[array_key_last($rows)];
            $nameParts = $this->splitName((string) ($retainedSource->name ?? ''));
            $now = now();
            $createdAt = (! empty($retainedSource->created_at) ? Carbon::parse($retainedSource->created_at) : null) ?? $now;
            $updatedAt = (! empty($retainedSource->updated_at) ? Carbon::parse($retainedSource->updated_at) : null) ?? $now;

            $metadata = [
                'legacy_source' => [
                    'connection' => $this->connectionName,
                    'table' => 'member_dependents',
                    'source_ids' => $sourceIds,
                    'identity_key_hash' => hash('sha256', $identityKey),
                    'parent_user_id' => $retainedSource->parent_user_id ?? null,
                    'parent_mid' => $retainedSource->parent_mid ?? null,
                    'type' => $retainedSource->type ?? null,
                ],
                'legacy_profile' => [
                    'email' => $retainedSource->email ?? null,
                    'calling_code' => $retainedSource->calling_code ?? null,
                    'phone' => $retainedSource->phone ?? null,
                    'blood_group' => $retainedSource->blood_group ?? null,
                    'civil_id' => $retainedSource->civil_id ?? null,
                    'passport_no' => $retainedSource->passport_no ?? null,
                    'passport_expiry' => $retainedSource->passport_expiry ?? null,
                    'avatar' => $retainedSource->avatar ?? null,
                    'photo_civil_id_front' => $retainedSource->photo_civil_id_front ?? null,
                    'photo_civil_id_back' => $retainedSource->photo_civil_id_back ?? null,
                    'photo_passport_front' => $retainedSource->photo_passport_front ?? null,
                    'photo_passport_back' => $retainedSource->photo_passport_back ?? null,
                    'source_records' => array_map(fn ($row) => [
                        'id' => (string) $row->id,
                        'created_at' => $row->created_at ?? null,
                        'updated_at' => $row->updated_at ?? null,
                    ], $rows),
                ],
            ];

            $targetId = (int) DB::table('member_dependants')->insertGetId([
                'organization_id' => $this->organizationId,
                'first_name' => $nameParts['first_name'],
                'middle_name' => $nameParts['middle_name'],
                'last_name' => $nameParts['last_name'],
                'date_of_birth' => $this->dateValue($retainedSource->dob ?? null),
                'gender' => $this->nullableString($retainedSource->gender ?? null),
                'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                'converted_member_id' => null,
                'converted_at' => null,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);

            foreach ($rows as $source) {
                $sourceId = (string) $source->id;
                $this->saveMapping(
                    sourceTable: 'member_dependents',
                    sourceId: $sourceId,
                    targetTable: 'member_dependants',
                    targetId: (string) $targetId,
                    checksum: hash('sha256', json_encode((array) $source, JSON_THROW_ON_ERROR)),
                );
                $this->dependantTargetIds[$sourceId] = $targetId;
                $this->counts['mapped_dependants']++;
            }

            $this->counts['imported_dependants']++;
        }, 3);
    }

    /**
     * @return array{first_name:string,middle_name:?string,last_name:?string}
     */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($parts) <= 1) {
            return [
                'first_name' => $parts[0] ?? 'Legacy dependant',
                'middle_name' => null,
                'last_name' => null,
            ];
        }

        if (count($parts) === 2) {
            return [
                'first_name' => $parts[0],
                'middle_name' => null,
                'last_name' => $parts[1],
            ];
        }

        return [
            'first_name' => $parts[0],
            'middle_name' => implode(' ', array_slice($parts, 1, -1)),
            'last_name' => $parts[count($parts) - 1],
        ];
    }

    private function importRelationships(): void
    {
        $sourceRows = $this->legacy->table('member_relations')
            ->orderBy('id')
            ->get();

        $this->counts['source_relationship_rows'] = $sourceRows->count();

        $enumIds = $sourceRows->pluck('relationship_id')->filter()->unique()->values()->all();
        $this->relationshipTypeSlugs = $this->legacy->table('member_enums')
            ->whereIn('id', $enumIds)
            ->pluck('slug', 'id')
            ->map(fn ($slug) => (string) $slug)
            ->all();

        $groups = [];
        foreach ($sourceRows as $source) {
            $normalizedRows = $this->normalizeRelationshipRows($source);

            foreach ($normalizedRows as $normalized) {
                $mappingSourceTable = $this->relationshipMappingSourceTable($normalized['kind']);
                $key = $normalized['kind'].'|'.$normalized['endpoint_a'].'|'.$normalized['endpoint_b'].'|'.$normalized['type'];

                $groups[$key]['kind'] = $normalized['kind'];
                $groups[$key]['endpoint_a'] = $normalized['endpoint_a'];
                $groups[$key]['endpoint_b'] = $normalized['endpoint_b'];
                $groups[$key]['mapping_source_table'] = $mappingSourceTable;
                $groups[$key]['rows'][(string) $source->id] = $source;
                $groups[$key]['normalized'][(string) $source->id] = $normalized;
            }
        }

        $this->counts['logical_relationships'] = count($groups);

        foreach ($groups as $group) {
            $group['rows'] = array_values($group['rows']);
            $group['normalized'] = array_values($group['normalized']);

            try {
                $this->importRelationshipGroup($group);
            } catch (Throwable $exception) {
                $this->counts['failed']++;
                $sourceId = (string) ($group['rows'][0]->id ?? '');
                $this->recordIssue(
                    entity: 'relationships',
                    sourceTable: 'member_relations',
                    sourceId: $sourceId,
                    code: 'relationship_import_failed',
                    severity: 'error',
                    message: $exception->getMessage(),
                    details: [
                        'mapping_source_table' => $group['mapping_source_table'],
                        'source_ids' => array_values(array_unique(array_map(fn ($row) => (string) $row->id, $group['rows']))),
                    ],
                );
            }
        }
    }

    /**
     * A legacy row can contain more than one populated endpoint pair. Return
     * every relationship encoded by that row rather than choosing one pattern.
     *
     * @return array<int, array{kind:string,endpoint_a:string,endpoint_b:string,type:string,canonical:bool}>
     */
    private function normalizeRelationshipRows(object $source): array
    {
        $memberId = $this->nullableId($source->member_id ?? null);
        $relatedMemberId = $this->nullableId($source->related_member_id ?? null);
        $dependantId = $this->nullableId($source->dependent_id ?? null);
        $relatedDependantId = $this->nullableId($source->related_dependent_id ?? null);
        $type = $this->relationshipTypeSlugs[(int) ($source->relationship_id ?? 0)] ?? null;

        if ($type === null || $type === '') {
            $this->counts['warnings']++;
            $this->recordIssue(
                entity: 'relationships',
                sourceTable: 'member_relations',
                sourceId: (string) $source->id,
                code: 'unknown_relationship_type',
                severity: 'warning',
                message: 'The legacy relationship enum could not be resolved; this source row was not imported.',
                details: ['relationship_id' => $source->relationship_id ?? null],
            );

            return [];
        }

        $normalized = [];

        if ($memberId !== null && $relatedMemberId !== null) {
            $inverseType = $this->inverseRelationshipType($type);
            $canCanonicalize = $inverseType !== null;
            $canonical = ! $canCanonicalize || (int) $memberId < (int) $relatedMemberId;
            $normalized[] = [
                'kind' => 'member_member',
                'endpoint_a' => $canCanonicalize
                    ? (string) min((int) $memberId, (int) $relatedMemberId)
                    : $memberId,
                'endpoint_b' => $canCanonicalize
                    ? (string) max((int) $memberId, (int) $relatedMemberId)
                    : $relatedMemberId,
                'type' => $canonical ? $type : $inverseType,
                'canonical' => $canonical,
            ];
        }

        if ($memberId !== null && $relatedDependantId !== null) {
            $normalized[] = [
                'kind' => 'member_dependant',
                'endpoint_a' => $memberId,
                'endpoint_b' => $relatedDependantId,
                'type' => $type,
                'canonical' => true,
            ];
        }

        if ($dependantId !== null && $relatedMemberId !== null) {
            $inverseType = $this->inverseRelationshipType($type);
            if ($inverseType === null) {
                $this->counts['warnings']++;
                $this->recordIssue(
                    entity: 'relationships',
                    sourceTable: 'member_relations',
                    sourceId: (string) $source->id,
                    code: 'relationship_orientation_not_supported',
                    severity: 'warning',
                    message: 'This dependant-to-member relationship type has no known inverse in the legacy relationship enum and cannot be represented safely as member-to-dependant.',
                    details: ['relationship_type' => $type],
                );
            } else {
                $normalized[] = [
                    'kind' => 'member_dependant',
                    'endpoint_a' => $relatedMemberId,
                    'endpoint_b' => $dependantId,
                    'type' => $inverseType,
                    'canonical' => false,
                ];
            }
        }

        if ($dependantId !== null && $relatedDependantId !== null) {
            $inverseType = $this->inverseRelationshipType($type);
            $canCanonicalize = $inverseType !== null;
            $canonical = ! $canCanonicalize || (int) $dependantId < (int) $relatedDependantId;
            $normalized[] = [
                'kind' => 'dependant_dependant',
                'endpoint_a' => $canCanonicalize
                    ? (string) min((int) $dependantId, (int) $relatedDependantId)
                    : $dependantId,
                'endpoint_b' => $canCanonicalize
                    ? (string) max((int) $dependantId, (int) $relatedDependantId)
                    : $relatedDependantId,
                'type' => $canonical ? $type : $inverseType,
                'canonical' => $canonical,
            ];
        }

        if ($normalized === []) {
            $this->counts['warnings']++;
            $this->recordIssue(
                entity: 'relationships',
                sourceTable: 'member_relations',
                sourceId: (string) $source->id,
                code: 'invalid_relationship_endpoints',
                severity: 'warning',
                message: 'The legacy relationship row does not contain a supported endpoint pair.',
                details: [
                    'member_id' => $source->member_id ?? null,
                    'related_member_id' => $source->related_member_id ?? null,
                    'dependent_id' => $source->dependent_id ?? null,
                    'related_dependent_id' => $source->related_dependent_id ?? null,
                ],
            );
        }

        return $normalized;
    }

    private function relationshipMappingSourceTable(string $kind): string
    {
        return match ($kind) {
            'member_member' => 'member_relations_member_member',
            'member_dependant' => 'member_relations_member_dependant',
            'dependant_dependant' => 'member_relations_dependant_dependant',
        };
    }

    /**
     * Return null when the inverse is not known. In that case, preserve the
     * source direction instead of silently assigning a potentially incorrect
     * relationship type to the reversed endpoints.
     */
    private function inverseRelationshipType(string $type): ?string
    {
        return match ($type) {
            'parent' => 'child',
            'child' => 'parent',
            'spouse', 'sibling', 'in_law' => $type,
            'grand_parent', 'niece' => null,
            default => null,
        };
    }

    /**
     * @param array{kind:string,endpoint_a:string,endpoint_b:string,rows:array,normalized:array} $group
     */
    private function importRelationshipGroup(array $group): void
    {
        $rows = $group['rows'];
        $normalized = $group['normalized'];
        $sourceIds = array_values(array_unique(array_map(fn ($row) => (string) $row->id, $rows)));
        $mappingSourceTable = $group['mapping_source_table'];

        $canonicalRows = [];
        foreach ($normalized as $index => $item) {
            if ($item['canonical']) {
                $canonicalRows[] = $index;
            }
        }

        $preferredIndex = $canonicalRows[0] ?? 0;
        $relationshipType = $normalized[$preferredIndex]['type'];
        $normalizedTypes = array_values(array_unique(array_column($normalized, 'type')));

        if (count($normalizedTypes) > 1) {
            $this->counts['warnings']++;
            $this->recordIssue(
                entity: 'relationships',
                sourceTable: 'member_relations',
                sourceId: $sourceIds[0],
                code: 'reciprocal_relationship_type_mismatch',
                severity: 'warning',
                message: 'Reciprocal legacy rows resolve to different relationship types after direction normalization. The canonical-direction row was preferred.',
                details: [
                    'source_ids' => $sourceIds,
                    'normalized_types' => $normalizedTypes,
                    'selected_type' => $relationshipType,
                ],
            );
        }

        $activeValues = array_unique(array_map(fn ($row) => (bool) $row->active, $rows));
        $isActive = count($activeValues) === 1 ? (bool) reset($activeValues) : false;

        if (count($activeValues) > 1) {
            $this->counts['warnings']++;
            $this->recordIssue(
                entity: 'relationships',
                sourceTable: 'member_relations',
                sourceId: $sourceIds[0],
                code: 'reciprocal_relationship_status_mismatch',
                severity: 'warning',
                message: 'Reciprocal legacy rows have different active states. The destination relationship was imported as inactive.',
                details: ['source_ids' => $sourceIds],
            );
        }

        $targetTable = match ($group['kind']) {
            'member_member' => 'member_relationships',
            'member_dependant' => 'member_dependant_relationships',
            'dependant_dependant' => 'dependant_relationships',
        };

        $endpointA = $group['endpoint_a'];
        $endpointB = $group['endpoint_b'];

        $targetA = $this->resolveRelationshipEndpoint($group['kind'], 'a', $endpointA);
        $targetB = $this->resolveRelationshipEndpoint($group['kind'], 'b', $endpointB);

        if ($targetA === null || $targetB === null) {
            $this->counts['warnings']++;
            $this->recordIssue(
                entity: 'relationships',
                sourceTable: 'member_relations',
                sourceId: $sourceIds[0],
                code: 'relationship_endpoint_not_mapped',
                severity: 'warning',
                message: 'One or both relationship endpoints do not have a valid Saflivo mapping. The relationship was not imported.',
                details: [
                    'kind' => $group['kind'],
                    'endpoint_a' => $endpointA,
                    'endpoint_b' => $endpointB,
                    'source_ids' => $sourceIds,
                ],
            );

            return;
        }

        if ($group['kind'] !== 'member_dependant' && $targetA === $targetB) {
            $this->counts['warnings']++;
            $this->recordIssue(
                entity: 'relationships',
                sourceTable: 'member_relations',
                sourceId: $sourceIds[0],
                code: 'relationship_collapsed_to_self',
                severity: 'warning',
                message: 'Duplicate dependant merging caused both relationship endpoints to resolve to the same destination dependant.',
                details: ['source_ids' => $sourceIds, 'target_id' => $targetA],
            );

            return;
        }

        $existingMappings = $this->sourceMappings($mappingSourceTable, $sourceIds);
        if ($existingMappings->isNotEmpty()) {
            $mappedTargets = $existingMappings->pluck('target_id')->filter()->unique();
            if (
                $existingMappings->count() !== count($sourceIds)
                || $mappedTargets->count() !== 1
                || $existingMappings->contains(fn ($mapping) => $mapping->target_table !== $targetTable)
            ) {
                $this->counts['failed']++;
                $this->recordIssue(
                    entity: 'relationships',
                    sourceTable: 'member_relations',
                    sourceId: $sourceIds[0],
                    code: 'relationship_mapping_conflict',
                    severity: 'error',
                    message: 'Existing source relationship mappings are incomplete, inconsistent, or point to a different destination table.',
                    details: ['source_ids' => $sourceIds, 'target_ids' => $mappedTargets->all()],
                );

                return;
            }

            $targetId = (int) $mappedTargets->first();
            $mappedRelationship = DB::table($targetTable)->where('id', $targetId)->first();
            $expectedEndpointA = (int) $targetA;
            $expectedEndpointB = (int) $targetB;
            if ($targetTable === 'dependant_relationships' && $this->inverseRelationshipType($relationshipType) !== null) {
                // Preserve both original values while canonicalizing. Updating A
                // first and then calculating B from the updated A can collapse
                // descending endpoint IDs into the same value.
                $expectedEndpointA = min((int) $targetA, (int) $targetB);
                $expectedEndpointB = max((int) $targetA, (int) $targetB);
            }
            $mappingMatchesRelationship = $mappedRelationship !== null
                && (string) $mappedRelationship->relationship_type === $relationshipType
                && match ($targetTable) {
                    'member_relationships' => (int) $mappedRelationship->member_id === $expectedEndpointA
                        && (int) $mappedRelationship->related_member_id === $expectedEndpointB,
                    'member_dependant_relationships' => (int) $mappedRelationship->member_id === $expectedEndpointA
                        && (int) $mappedRelationship->dependant_id === $expectedEndpointB,
                    default => (int) $mappedRelationship->dependant_id === $expectedEndpointA
                        && (int) $mappedRelationship->related_dependant_id === $expectedEndpointB,
                };

            if (! $mappingMatchesRelationship) {
                $this->counts['failed']++;
                $this->recordIssue(
                    entity: 'relationships',
                    sourceTable: 'member_relations',
                    sourceId: $sourceIds[0],
                    code: 'existing_relationship_mapping_invalid',
                    severity: 'error',
                    message: 'An existing source relationship mapping points to a missing relationship or to a relationship with different endpoints/type.',
                    details: [
                        'source_ids' => $sourceIds,
                        'target_id' => $targetId,
                        'expected_endpoints' => [$expectedEndpointA, $expectedEndpointB],
                        'expected_type' => $relationshipType,
                    ],
                );

                return;
            }

            $this->counts['skipped_existing']++;
            return;
        }

        if ($this->dryRun) {
            $this->counts['would_import_relationships']++;
            return;
        }

        DB::transaction(function () use (
            $rows,
            $sourceIds,
            $targetTable,
            $targetA,
            $targetB,
            $relationshipType,
            $isActive,
            $mappingSourceTable
        ): void {
            if ($this->sourceMappings($mappingSourceTable, $sourceIds, lock: true)->isNotEmpty()) {
                throw new \RuntimeException('A relationship mapping appeared during import. Rerun to verify the group.');
            }

            $existingTarget = $this->findExistingRelationship(
                $targetTable,
                (int) $targetA,
                (int) $targetB,
                $relationshipType,
            );

            if ($existingTarget !== null) {
                $existingMetadata = is_array($existingTarget->metadata)
                    ? $existingTarget->metadata
                    : (json_decode((string) $existingTarget->metadata, true) ?: []);
                $legacySource = $existingMetadata['legacy_source'] ?? [];

                if (
                    ($legacySource['connection'] ?? null) !== $this->connectionName
                    || ($legacySource['table'] ?? null) !== 'member_relations'
                ) {
                    throw new \RuntimeException(
                        "A destination relationship already exists without a matching legacy migration marker (table {$targetTable}, ID {$existingTarget->id})."
                    );
                }

                $existingSourceIds = array_map('strval', $legacySource['source_ids'] ?? []);
                $existingMetadata['legacy_source']['source_ids'] = array_values(array_unique(array_merge(
                    $existingSourceIds,
                    $sourceIds
                )));
                $existingMetadata['legacy_source']['mapping_streams'] = array_values(array_unique(array_merge(
                    (array) ($legacySource['mapping_streams'] ?? [$legacySource['mapping_stream'] ?? null]),
                    [$mappingSourceTable]
                )));
                DB::table($targetTable)
                    ->where('id', $existingTarget->id)
                    ->update([
                        'metadata' => json_encode($existingMetadata, JSON_THROW_ON_ERROR),
                        'updated_at' => now(),
                    ]);
                $targetId = (int) $existingTarget->id;
            } else {
                $targetId = null;
            }

            $now = now();
            $startedAt = $this->earliestDateTime($rows, 'created_at');
            $endedAt = $isActive ? null : (
                $this->latestDateTime($rows, 'updated_at')
                ?? $this->latestDateTime($rows, 'created_at')
                ?? $now
            );

            $data = [
                'relationship_type' => $relationshipType,
                'started_at' => $startedAt ? $startedAt->toDateString() : null,
                'ended_at' => $endedAt ? $endedAt->toDateString() : null,
                'metadata' => json_encode([
                    'legacy_source' => [
                        'connection' => $this->connectionName,
                        'table' => 'member_relations',
                        'mapping_stream' => $mappingSourceTable,
                        'source_ids' => $sourceIds,
                        'source_relationship_ids' => array_values(array_unique(array_map(
                            fn ($row) => (string) $row->relationship_id,
                            $rows
                        ))),
                        'source_active_values' => array_values(array_unique(array_map(
                            fn ($row) => (bool) $row->active,
                            $rows
                        ))),
                    ],
                ], JSON_THROW_ON_ERROR),
                'created_at' => $startedAt ?? $now,
                'updated_at' => $this->latestDateTime($rows, 'updated_at') ?? $now,
            ];

            if ($targetTable === 'member_relationships') {
                $data['member_id'] = (int) $targetA;
                $data['related_member_id'] = (int) $targetB;
            } elseif ($targetTable === 'member_dependant_relationships') {
                // This table is intentionally directional: member -> dependant.
                $data['member_id'] = (int) $targetA;
                $data['dependant_id'] = (int) $targetB;
            } else {
                // Canonicalize only when the relationship type is symmetric or
                // has a known inverse. Otherwise preserve the legacy direction.
                if ($this->inverseRelationshipType($relationshipType) !== null) {
                    $data['dependant_id'] = min((int) $targetA, (int) $targetB);
                    $data['related_dependant_id'] = max((int) $targetA, (int) $targetB);
                } else {
                    $data['dependant_id'] = (int) $targetA;
                    $data['related_dependant_id'] = (int) $targetB;
                }
            }

            if ($targetId === null) {
                $targetId = (int) DB::table($targetTable)->insertGetId($data);
            }

            foreach ($rows as $row) {
                $this->saveMapping(
                    sourceTable: $mappingSourceTable,
                    sourceId: (string) $row->id,
                    targetTable: $targetTable,
                    targetId: (string) $targetId,
                    checksum: hash('sha256', json_encode((array) $row, JSON_THROW_ON_ERROR)),
                );
                $this->counts['mapped_relationship_rows']++;
            }

            $this->counts['imported_relationships']++;
        }, 3);
    }

    private function resolveRelationshipEndpoint(string $kind, string $side, string $sourceId): ?int
    {
        if ($kind === 'member_member' || ($kind === 'member_dependant' && $side === 'a')) {
            return $this->mappedTargetId('members', $sourceId, 'members');
        }

        if (isset($this->dependantTargetIds[$sourceId])) {
            return $this->dependantTargetIds[$sourceId];
        }

        return $this->mappedTargetId('member_dependents', $sourceId, 'member_dependants');
    }

    private function findExistingRelationship(string $table, int $endpointA, int $endpointB, string $type): ?object
    {
        $query = DB::table($table)->where('relationship_type', $type);

        if ($table === 'member_relationships') {
            $query->where('member_id', $endpointA)->where('related_member_id', $endpointB);
        } elseif ($table === 'member_dependant_relationships') {
            $query->where('member_id', $endpointA)->where('dependant_id', $endpointB);
        } else {
            if ($this->inverseRelationshipType($type) !== null) {
                $query->where('dependant_id', min($endpointA, $endpointB))
                    ->where('related_dependant_id', max($endpointA, $endpointB));
            } else {
                $query->where('dependant_id', $endpointA)
                    ->where('related_dependant_id', $endpointB);
            }
        }

        return $query->first();
    }

    private function sourceMappings(string $sourceTable, array $sourceIds, bool $lock = false)
    {
        $query = DataMigrationMapping::query()
            ->where('organization_id', $this->organizationId)
            ->where('source_connection', $this->connectionName)
            ->where('source_table', $sourceTable)
            ->whereIn('source_id', $sourceIds);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    private function mapping(string $sourceTable, string $sourceId): ?DataMigrationMapping
    {
        return DataMigrationMapping::query()
            ->where('organization_id', $this->organizationId)
            ->where('source_connection', $this->connectionName)
            ->where('source_table', $sourceTable)
            ->where('source_id', $sourceId)
            ->first();
    }

    private function mappedTargetId(string $sourceTable, string $sourceId, ?string $expectedTargetTable = null): ?int
    {
        $mapping = $this->mapping($sourceTable, $sourceId);

        if ($mapping === null || $mapping->target_id === null) {
            return null;
        }

        if ($expectedTargetTable !== null && $mapping->target_table !== $expectedTargetTable) {
            return null;
        }

        $targetTable = $expectedTargetTable ?? $mapping->target_table;
        $query = DB::table($targetTable)->where('id', $mapping->target_id);

        if (in_array($targetTable, ['members', 'member_dependants'], true)) {
            $query->where('organization_id', $this->organizationId);
        }

        return $query->exists() ? (int) $mapping->target_id : null;
    }

    private function saveMapping(
        string $sourceTable,
        string $sourceId,
        string $targetTable,
        ?string $targetId,
        ?string $checksum,
    ): void {
        DataMigrationMapping::query()->create([
            'migration_run_id' => $this->run->id,
            'organization_id' => $this->organizationId,
            'source_connection' => $this->connectionName,
            'source_table' => $sourceTable,
            'source_id' => $sourceId,
            'target_table' => $targetTable,
            'target_id' => $targetId,
            'source_checksum' => $checksum,
            'mapped_at' => now(),
        ]);
    }

    private function recordIssue(
        string $entity,
        ?string $sourceTable,
        ?string $sourceId,
        string $code,
        string $severity,
        string $message,
        array $details = [],
    ): void {
        DataMigrationIssue::query()->create([
            'migration_run_id' => $this->run->id,
            'entity' => $entity,
            'source_table' => $sourceTable,
            'source_id' => $sourceId,
            'issue_code' => $code,
            'severity' => $severity,
            'message' => Str::limit($message, 4000),
            'details' => $details ?: null,
            'status' => 'open',
        ]);
    }

    private function nullableId(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '' || (string) $value === '0') {
            return null;
        }

        return (string) $value;
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }

    private function dateValue(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '' || $value === '0000-00-00') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array<int, object> $rows
     */
    private function earliestDateTime(array $rows, string $field): ?Carbon
    {
        $values = collect($rows)
            ->map(fn ($row) => $row->{$field} ?? null)
            ->filter(fn ($value) => $value !== null && trim((string) $value) !== '')
            ->map(fn ($value) => Carbon::parse($value))
            ->sort();

        return $values->first();
    }

    /**
     * @param array<int, object> $rows
     */
    private function latestDateTime(array $rows, string $field): ?Carbon
    {
        $values = collect($rows)
            ->map(fn ($row) => $row->{$field} ?? null)
            ->filter(fn ($value) => $value !== null && trim((string) $value) !== '')
            ->map(fn ($value) => Carbon::parse($value))
            ->sort();

        return $values->last();
    }
}
