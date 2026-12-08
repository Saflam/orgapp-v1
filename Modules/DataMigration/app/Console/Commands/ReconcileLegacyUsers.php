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
 * Reconciles legacy users created after the initial member import, and repairs
 * missing user mappings without creating duplicate Saflivo accounts.
 *
 * This command intentionally does not import member/profile data. Run the
 * existing datamigration:import-members command afterwards to import any new
 * member, membership and member-detail rows using the mappings created here.
 */
class ReconcileLegacyUsers extends Command
{
    protected $signature = 'datamigration:reconcile-legacy-users
        {organization_id : Destination organization ID}
        {--execute : Persist missing users and mappings; otherwise perform a dry run}
        {--chunk=200 : Number of legacy users to process per batch}
        {--connection= : Override the configured legacy database connection}';

    protected $description = 'Find and reconcile legacy member/applicant users missing from Saflivo.';

    private array $counts = [
        'source_users' => 0,
        'processed' => 0,
        'already_mapped' => 0,
        'would_map_existing' => 0,
        'mapped_existing' => 0,
        'would_create' => 0,
        'created' => 0,
        'conflicts' => 0,
        'failed' => 0,
    ];

    public function handle(): int
    {
        $organizationId = (int) $this->argument('organization_id');
        $connection = (string) ($this->option('connection') ?: config('datamigration.legacy_connection', 'legacy'));
        $chunkSize = (int) $this->option('chunk');
        $dryRun = ! (bool) $this->option('execute');

        if ($organizationId < 1 || $chunkSize < 1 || $chunkSize > 1000) {
            $this->components->error('Invalid organization ID or chunk size.');

            return self::FAILURE;
        }

        if (! Organization::query()->whereKey($organizationId)->exists()) {
            $this->components->error("Organization [{$organizationId}] does not exist.");

            return self::FAILURE;
        }

        try {
            $legacy = DB::connection($connection);
            $legacy->getPdo();
            foreach (['users', 'members', 'membership_requests'] as $table) {
                if (! $legacy->getSchemaBuilder()->hasTable($table)) {
                    throw new \RuntimeException("Legacy table [{$table}] does not exist.");
                }
            }
        } catch (Throwable $exception) {
            $this->components->error('Legacy database preflight failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $run = DataMigrationRun::query()->create([
            'organization_id' => $organizationId,
            'source_connection' => $connection,
            'status' => 'running',
            'is_dry_run' => $dryRun,
            'options' => [
                'entity' => 'users',
                'operation' => 'reconcile_missing_legacy_users',
                'chunk_size' => $chunkSize,
                'selection' => ['users referenced by members or membership_requests'],
            ],
            'started_at' => now(),
        ]);

        $sourceIds = $legacy->table('users')
            ->where(function ($query) use ($legacy): void {
                $query->whereExists(function ($subquery) use ($legacy): void {
                    $subquery->selectRaw('1')
                        ->from('members')
                        ->whereColumn('members.user_id', 'users.id');
                })->orWhereExists(function ($subquery) use ($legacy): void {
                    $subquery->selectRaw('1')
                        ->from('membership_requests')
                        ->whereColumn('membership_requests.user_id', 'users.id');
                });
            })
            ->orderBy('id');

        $this->counts['source_users'] = (int) (clone $sourceIds)->count();
        $this->components->info(($dryRun ? 'Dry run' : 'Reconciliation')." started for {$this->counts['source_users']} legacy users.");

        $sourceIds->chunkById($chunkSize, function ($users) use ($organizationId, $connection, $dryRun, $run): void {
            foreach ($users as $legacyUser) {
                $this->counts['processed']++;

                try {
                    $this->reconcileUser($legacyUser, $organizationId, $connection, $dryRun, $run);
                } catch (Throwable $exception) {
                    $this->counts['failed']++;
                    $this->recordIssue($run, (string) $legacyUser->id, 'legacy_user_reconcile_failed', $exception->getMessage());
                }
            }
        }, 'id');

        $hasIssues = $this->counts['conflicts'] > 0 || $this->counts['failed'] > 0;
        $run->update([
            'status' => $hasIssues ? 'completed_with_issues' : 'completed',
            'summary' => $this->counts,
            'completed_at' => now(),
        ]);

        $this->newLine();
        $this->table(['Metric', 'Count'], collect($this->counts)->map(fn ($value, $key) => [$key, $value])->values()->all());
        $this->line('Migration run ID: '.$run->id);

        if ($dryRun) {
            $this->components->warn('Dry run only. No user or mapping records were changed. Review conflicts, then rerun with --execute.');
        } elseif ($hasIssues) {
            $this->components->warn('Reconciliation completed with issues. Review data_migration_issues before importing member records.');
        } else {
            $this->components->success('Legacy user reconciliation completed.');
        }

        return $hasIssues ? self::FAILURE : self::SUCCESS;
    }

    private function reconcileUser(object $source, int $organizationId, string $connection, bool $dryRun, DataMigrationRun $run): void
    {
        $sourceId = (string) $source->id;
        $mapping = $this->mapping($organizationId, $connection, $sourceId);

        if ($mapping !== null) {
            $targetExists = $mapping->target_table === 'users'
                && $mapping->target_id !== null
                && DB::table('users')->where('id', $mapping->target_id)->exists();

            if (! $targetExists) {
                $this->counts['conflicts']++;
                $this->recordIssue($run, $sourceId, 'stale_user_mapping', 'The existing legacy user mapping points to a missing or invalid Saflivo user. No replacement was created automatically.');
                return;
            }

            $this->ensureOrganizationMembership((int) $mapping->target_id, $organizationId, $source, $dryRun);
            $this->counts['already_mapped']++;
            return;
        }

        $email = trim((string) ($source->email ?? ''));
        $phone = trim((string) ($source->phone ?? ''));
        $targetUser = null;

        // Email is used only to repair an absent mapping. A conflicting legacy
        // mapping is never silently reassigned to another target account.
        if ($email !== '') {
            $targetUser = DB::table('users')->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower($email)])->first();
        }

        if ($targetUser !== null) {
            $claimed = DataMigrationMapping::query()
                ->where('organization_id', $organizationId)
                ->where('target_table', 'users')
                ->where('target_id', (string) $targetUser->id)
                ->where(function ($query) use ($connection, $sourceId): void {
                    $query->where('source_connection', '!=', $connection)
                        ->orWhere('source_table', '!=', 'users')
                        ->orWhere('source_id', '!=', $sourceId);
                })
                ->exists();

            if ($claimed) {
                $this->counts['conflicts']++;
                $this->recordIssue($run, $sourceId, 'legacy_user_email_mapping_conflict', "Email [{$email}] belongs to a Saflivo user already mapped to a different legacy record.");
                return;
            }

            if (! $dryRun) {
                $this->saveMapping($run, $organizationId, $connection, $sourceId, (string) $targetUser->id);
                $this->ensureOrganizationMembership((int) $targetUser->id, $organizationId, $source, false);
            }
            $this->counts[$dryRun ? 'would_map_existing' : 'mapped_existing']++;
            return;
        }

        // A phone-only match is not auto-linked: shared/family numbers are
        // common in the legacy data and could merge two different people.
        if ($phone !== '' && DB::table('users')->where('phone', $phone)->exists()) {
            $this->counts['conflicts']++;
            $this->recordIssue($run, $sourceId, 'legacy_user_phone_conflict', "Phone [{$phone}] already belongs to a different Saflivo account, but no exact email match was found.");
            return;
        }

        if ($dryRun) {
            $this->counts['would_create']++;
            return;
        }

        DB::transaction(function () use ($source, $sourceId, $organizationId, $connection, $run, $email, $phone): void {
            // Recheck after acquiring the transaction to avoid duplicate users
            // when two reconciliation processes overlap.
            $existingMapping = $this->mapping($organizationId, $connection, $sourceId, true);
            if ($existingMapping !== null) {
                if ($existingMapping->target_table === 'users'
                    && $existingMapping->target_id !== null
                    && DB::table('users')->where('id', $existingMapping->target_id)->exists()) {
                    $this->ensureOrganizationMembership((int) $existingMapping->target_id, $organizationId, $source, false);
                    return;
                }
                throw new \RuntimeException('A conflicting legacy user mapping was created concurrently.');
            }

            $targetUser = $email !== '' ? DB::table('users')->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower($email)])->lockForUpdate()->first() : null;
            if ($targetUser !== null) {
                $this->saveMapping($run, $organizationId, $connection, $sourceId, (string) $targetUser->id);
                $this->ensureOrganizationMembership((int) $targetUser->id, $organizationId, $source, false);
                $this->counts['mapped_existing']++;
                return;
            }

            $resolvedEmail = $email !== '' ? $email : "legacy-{$sourceId}@import.invalid";
            if (DB::table('users')->where('email', $resolvedEmail)->exists()) {
                $resolvedEmail = 'legacy-'.$sourceId.'-'.Str::lower(Str::random(8)).'@import.invalid';
            }

            $resolvedPhone = $phone !== '' && ! DB::table('users')->where('phone', $phone)->exists() ? $phone : null;
            $targetId = DB::table('users')->insertGetId([
                'name' => trim((string) ($source->name ?? '')) ?: 'Legacy User '.$sourceId,
                'email' => $resolvedEmail,
                'email_verified_at' => $source->email_verified_at ?? null,
                'phone' => $resolvedPhone,
                'password' => $source->password ?? null,
                'is_system_admin' => false,
                'created_at' => $source->created_at ?? now(),
                'updated_at' => $source->updated_at ?? now(),
            ]);

            $this->saveMapping($run, $organizationId, $connection, $sourceId, (string) $targetId);
            $this->ensureOrganizationMembership((int) $targetId, $organizationId, $source, false);
            $this->counts['created']++;
        }, 3);
    }

    private function mapping(int $organizationId, string $connection, string $sourceId, bool $lock = false): ?DataMigrationMapping
    {
        $query = DataMigrationMapping::query()
            ->where('organization_id', $organizationId)
            ->where('source_connection', $connection)
            ->where('source_table', 'users')
            ->where('source_id', $sourceId);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function saveMapping(DataMigrationRun $run, int $organizationId, string $connection, string $sourceId, string $targetId): void
    {
        DataMigrationMapping::query()->create([
            'migration_run_id' => $run->id,
            'organization_id' => $organizationId,
            'source_connection' => $connection,
            'source_table' => 'users',
            'source_id' => $sourceId,
            'target_table' => 'users',
            'target_id' => $targetId,
            'source_checksum' => null,
            'mapped_at' => now(),
        ]);
    }

    private function ensureOrganizationMembership(int $userId, int $organizationId, object $source, bool $dryRun): void
    {
        if ($dryRun) {
            return;
        }

        $exists = DB::table('organization_memberships')
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->exists();

        if (! $exists) {
            DB::table('organization_memberships')->insert([
                'organization_id' => $organizationId,
                'user_id' => $userId,
                'status' => 'active',
                'joined_at' => $source->created_at ?? now(),
                'metadata' => json_encode(['source' => 'legacy_user_reconciliation'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function recordIssue(DataMigrationRun $run, string $sourceId, string $code, string $message): void
    {
        DataMigrationIssue::query()->create([
            'migration_run_id' => $run->id,
            'entity' => 'users',
            'source_table' => 'users',
            'source_id' => $sourceId,
            'issue_code' => $code,
            'severity' => 'error',
            'message' => Str::limit($message, 4000),
            'status' => 'open',
        ]);
    }
}
