<?php

namespace Modules\DataMigration\Services;

use Illuminate\Support\Str;
use Modules\DataMigration\Models\DataMigrationMapping;
use Modules\DataMigration\Models\ProfileSyncOutbox;
use Modules\Member\Models\Member;

class ProfileSyncService
{
    /**
     * Record a Saflivo -> Saradhi profile event inside the caller's transaction.
     * Only fields shared by the two portals are included. Email, addresses,
     * identity documents, membership state and application data are excluded.
     */
    public function recordProfileUpdate(Member $member, array $changedFields): ?ProfileSyncOutbox
    {
        if (! (bool) config('datamigration.profile_sync.enabled', false)) {
            return null;
        }

        $endpoint = trim((string) config('datamigration.profile_sync.endpoint', ''));
        $secret = (string) config('datamigration.profile_sync.secret', '');

        if ($endpoint === '' || $secret === '') {
            logger()->warning('Saflivo profile sync is enabled but endpoint or shared secret is missing.', [
                'member_id' => $member->id,
                'user_id' => $member->user_id,
            ]);

            return null;
        }

        $user = $member->user()->with('details')->first();
        if (! $user) {
            return null;
        }

        // The migration mapping gives us the exact legacy user ID. Never match
        // by email or phone, because those values can change and are not identity.
        $mapping = DataMigrationMapping::query()
            ->where('organization_id', $member->organization_id)
            ->where('source_connection', 'legacy')
            ->where('source_table', 'users')
            ->where('target_table', 'users')
            ->where('target_id', (string) $user->id)
            ->first();

        if (! $mapping) {
            logger()->notice('Saflivo profile update was not queued because no legacy user mapping exists.', [
                'organization_id' => $member->organization_id,
                'user_id' => $user->id,
            ]);

            return null;
        }

        $details = $user->details;
        $userPayload = [];
        if (in_array('name', $changedFields, true)) {
            $userPayload['name'] = (string) $user->name;
        }
        if (in_array('phone', $changedFields, true)) {
            $userPayload['phone'] = $user->phone;
        }

        $detailMap = [
            'gender' => 'gender',
            'date_of_birth' => 'date_of_birth',
            'blood_group' => 'blood_group',
            'whatsapp' => 'whatsapp',
            'whatsapp_calling_code' => 'whatsapp_calling_code',
            'home_contact' => 'home_contact',
            'profession' => 'profession',
            'company' => 'company',
            'company_address' => 'company_address',
        ];
        $profile = [];
        foreach ($detailMap as $field => $attribute) {
            if (! in_array($field, $changedFields, true)) {
                continue;
            }

            $value = $details?->{$attribute};
            $profile[$field] = $value instanceof \DateTimeInterface
                ? $value->format('Y-m-d')
                : $value;
        }

        $photoPayload = null;
        if (in_array('photo', $changedFields, true)) {
            $media = $user->getFirstMedia('profile-photo');
            if ($media && is_file($media->getPath())) {
                $photoBytes = file_get_contents($media->getPath());
                if ($photoBytes !== false && strlen($photoBytes) <= 5 * 1024 * 1024) {
                    $mime = (string) ($media->mime_type ?: mime_content_type($media->getPath()));
                    if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                        $photoPayload = [
                            'mime_type' => $mime,
                            'filename' => basename((string) $media->file_name),
                            'data_base64' => base64_encode($photoBytes),
                            'updated_at' => $user->profile_photo_updated_at?->format('Y-m-d\TH:i:s.uP') ?? now()->format('Y-m-d\TH:i:s.uP'),
                        ];
                    }
                }
            }
        }

        if ($userPayload === [] && $profile === [] && $photoPayload === null) {
            return null;
        }

        $eventId = (string) Str::uuid();

        return ProfileSyncOutbox::query()->create([
            'event_id' => $eventId,
            'organization_id' => $member->organization_id,
            'entity_type' => 'user_profile',
            'entity_id' => (string) $user->id,
            'destination_system' => 'saradhi',
            'payload' => [
                'event_id' => $eventId,
                'organization_code' => (string) config('datamigration.profile_sync.organization_code', 'SARADHI'),
                'entity_type' => 'user_profile',
                'entity_id' => (string) $user->id,
                'operation' => 'updated',
                'origin_system' => 'saflivo',
                'legacy_user_id' => (string) $mapping->source_id,
                'user' => $userPayload,
                'profile' => $profile,
                'profile_photo' => $photoPayload,
            ],
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now(),
        ]);
    }
}
