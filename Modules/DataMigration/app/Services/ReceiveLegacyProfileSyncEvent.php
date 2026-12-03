<?php

namespace Modules\DataMigration\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\DataMigration\Models\DataMigrationMapping;

class ReceiveLegacyProfileSyncEvent
{
    /**
     * Apply a legacy profile update to the mapped Saflivo identity.
     * Membership status, application data, identifiers and uploaded documents
     * are intentionally outside this profile contract.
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
                'source_system' => 'legacy',
                'event_id' => $event['event_id'],
                'entity_type' => 'user_profile',
                'source_entity_id' => (string) $event['source_user_id'],
                'operation' => 'updated',
                'payload' => json_encode($event['profile'], JSON_THROW_ON_ERROR),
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

            if (! $mapping) {
                throw ValidationException::withMessages([
                    'source_user_id' => ['No imported user mapping exists. Run legacy user reconciliation before profile synchronization.'],
                ]);
            }

            $user = User::query()->lockForUpdate()->find((int) $mapping->target_id);
            if (! $user) {
                throw ValidationException::withMessages([
                    'source_user_id' => ['The existing user mapping points to a missing Saflivo user. Reconciliation is required.'],
                ]);
            }

            $userData = [];
            if (array_key_exists('name', $event['user'])) {
                $userData['name'] = trim((string) $event['user']['name']);
            }
            if (array_key_exists('phone', $event['user']) && filled($event['user']['phone'])) {
                $phone = trim((string) $event['user']['phone']);
                $phoneOwner = User::query()->where('phone', $phone)->where('id', '!=', $user->id)->exists();
                if (! $phoneOwner) {
                    $userData['phone'] = $phone;
                }
            }
            if ($userData !== []) {
                $user->forceFill($userData)->save();
            }

            $allowed = [
                'gender', 'blood_group', 'date_of_birth', 'whatsapp',
                'whatsapp_calling_code', 'home_contact', 'profession', 'company',
                'company_address',
            ];
            $details = array_intersect_key($event['profile'], array_flip($allowed));
            if ($details !== []) {
                $user->details()->updateOrCreate([], $details);
            }

            DB::table('unit_sync_inbox')
                ->where('organization_id', $organization->id)
                ->where('source_system', 'legacy')
                ->where('event_id', $event['event_id'])
                ->update([
                    'status' => 'processed',
                    'processed_at' => now(),
                    'updated_at' => now(),
                ]);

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
