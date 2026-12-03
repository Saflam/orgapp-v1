<?php

namespace Modules\DataMigration\Services;

use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\DataMigration\Models\DataMigrationMapping;
use Modules\DataMigration\Models\UnitSyncInbox;

class ReceiveLegacyUserSyncEvent
{
    /**
     * Receive an identity/profile event from the legacy Saradhi portal.
     * The event creates or updates a Saflivo login identity and organization
     * access only. It deliberately does not create a Member or Membership:
     * those are created by Saflivo's membership-application approval flow.
     */
    public function handle(array $event): array
    {
        return DB::transaction(function () use ($event): array {
            $organization = Organization::query()
                ->where('code', $event['organization_code'])
                ->lockForUpdate()
                ->first();

            if (! $organization) {
                throw ValidationException::withMessages([
                    'organization_code' => ['The organization code is not registered in Saflivo.'],
                ]);
            }

            $inserted = DB::table('unit_sync_inbox')->insertOrIgnore([
                'organization_id' => $organization->id,
                'source_system' => $event['source_system'],
                'event_id' => $event['event_id'],
                'entity_type' => 'user',
                'source_entity_id' => (string) $event['source_user_id'],
                'operation' => $event['operation'],
                'payload' => json_encode($event['user'], JSON_THROW_ON_ERROR),
                'status' => 'processing',
                'received_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                return ['success' => true, 'event_id' => $event['event_id'], 'status' => 'duplicate'];
            }

            $mapping = DataMigrationMapping::query()
                ->where('organization_id', $organization->id)
                ->where('source_connection', config('datamigration.legacy_connection', 'legacy'))
                ->where('source_table', 'users')
                ->where('source_id', (string) $event['source_user_id'])
                ->lockForUpdate()
                ->first();

            $user = $mapping
                ? User::query()->lockForUpdate()->find((int) $mapping->target_id)
                : null;

            if ($mapping && ! $user) {
                throw ValidationException::withMessages([
                    'source_user_id' => ['The existing user mapping points to a missing Saflivo user. Reconciliation is required.'],
                ]);
            }

            $email = mb_strtolower(trim($event['user']['email']));
            if (! $user) {
                $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
            }

            $emailOwner = User::query()->whereRaw('LOWER(email) = ?', [$email])->value('id');
            if ($emailOwner && $user && (int) $emailOwner !== (int) $user->id) {
                throw ValidationException::withMessages([
                    'user.email' => ['This email address belongs to a different Saflivo user.'],
                ]);
            }

            $phone = trim((string) ($event['user']['phone'] ?? ''));
            if ($phone !== '') {
                $phoneOwner = User::query()->where('phone', $phone)->value('id');
                if ($phoneOwner && $user && (int) $phoneOwner !== (int) $user->id) {
                    // Phone numbers are not a safe identity key. Preserve the
                    // existing Saflivo phone rather than merging accounts.
                    $phone = $user->phone;
                } elseif ($phoneOwner && ! $user) {
                    $phone = null;
                }
            } else {
                $phone = $user?->phone;
            }

            if (! $user) {
                $user = User::query()->create([
                    'name' => trim($event['user']['name']),
                    'email' => $email,
                    'phone' => $phone ?: null,
                    'password' => null,
                    'is_system_admin' => false,
                    'email_verified_at' => $event['user']['email_verified_at'] ?? null,
                ]);
            } else {
                $user->forceFill([
                    'name' => trim($event['user']['name']),
                    'email' => $email,
                    'phone' => $phone ?: null,
                    'email_verified_at' => $event['user']['email_verified_at'] ?? $user->email_verified_at,
                ])->save();
            }

            if (! $mapping) {
                DataMigrationMapping::query()->create([
                    'migration_run_id' => null,
                    'organization_id' => $organization->id,
                    'source_connection' => config('datamigration.legacy_connection', 'legacy'),
                    'source_table' => 'users',
                    'source_id' => (string) $event['source_user_id'],
                    'target_table' => 'users',
                    'target_id' => (string) $user->id,
                    'mapped_at' => now(),
                ]);
            }

            OrganizationMembership::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'user_id' => $user->id],
                ['status' => 'active', 'joined_at' => now(), 'metadata' => ['source' => 'legacy_sync']]
            );

            UnitSyncInbox::query()
                ->where('organization_id', $organization->id)
                ->where('source_system', 'legacy')
                ->where('event_id', $event['event_id'])
                ->update(['status' => 'processed', 'processed_at' => now(), 'updated_at' => now()]);

            return [
                'success' => true,
                'event_id' => $event['event_id'],
                'status' => 'processed',
                'user_id' => $user->id,
                'organization_id' => $organization->id,
            ];
        }, 3);
    }
}
