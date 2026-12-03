<?php

namespace Modules\DataMigration\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\DataMigration\Models\DataMigrationMapping;
use Modules\Core\Models\Organization;
use Carbon\Carbon;
use Throwable;

class ReceiveLegacyProfilePhotoController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'event_id' => ['required', 'uuid'],
            'organization_code' => ['required', 'string', 'in:'.config('datamigration.profile_sync.organization_code', 'SARADHI')],
            'source_system' => ['required', 'in:legacy'],
            'source_user_id' => ['required', 'integer', 'min:1'],
            'photo' => ['required', 'array'],
            'photo.mime_type' => ['required', 'in:image/jpeg,image/png,image/webp'],
            'photo.filename' => ['nullable', 'string', 'max:255'],
            'photo.data_base64' => ['required', 'string', 'max:7000000'],
            'photo.updated_at' => ['required', 'date'],
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Validation failed.', 'errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();

        try {
            $result = DB::transaction(function () use ($data): array {
                $organization = Organization::query()
                    ->where('code', $data['organization_code'])
                    ->firstOrFail();
                $mapping = DataMigrationMapping::query()
                    ->where('organization_id', $organization->id)
                    ->where('source_connection', 'legacy')
                    ->where('source_table', 'users')
                    ->where('source_id', (string) $data['source_user_id'])
                    ->where('target_table', 'users')
                    ->first();

                if (! $mapping) {
                    throw new \RuntimeException('No exact legacy user mapping exists for this profile photo event.');
                }

                $user = User::query()->lockForUpdate()->findOrFail((int) $mapping->target_id);

                $inserted = DB::table('unit_sync_inbox')->insertOrIgnore([
                    'organization_id' => $organization->id,
                    'source_system' => 'legacy',
                    'event_id' => $data['event_id'],
                    'entity_type' => 'user_profile_photo',
                    'source_entity_id' => (string) $data['source_user_id'],
                    'operation' => 'updated',
                    'payload' => json_encode($data, JSON_THROW_ON_ERROR),
                    'status' => 'processing',
                    'received_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($inserted === 0) {
                    return ['success' => true, 'event_id' => $data['event_id'], 'status' => 'duplicate'];
                }

                $photo = $data['photo'];
                $bytes = base64_decode($photo['data_base64'], true);
                if ($bytes === false || strlen($bytes) > 5 * 1024 * 1024) {
                    throw new \RuntimeException('The synchronized profile photo is invalid or exceeds 5 MB.');
                }
                $actualMime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
                if ($actualMime !== $photo['mime_type'] || ! in_array($actualMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                    throw new \RuntimeException('The synchronized profile photo MIME type is invalid.');
                }

                $incomingAt = Carbon::parse($photo['updated_at']);
                $currentAt = $user->profile_photo_updated_at ? Carbon::parse($user->profile_photo_updated_at) : null;
                $applied = $currentAt === null || $incomingAt->greaterThan($currentAt);

                if ($applied) {
                    $extension = match ($actualMime) {
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp',
                    };
                    $user->addMediaFromString($bytes)
                        ->usingFileName('legacy-profile-'.$user->id.'-'.bin2hex(random_bytes(8)).'.'.$extension)
                        ->toMediaCollection('profile-photo');
                    $user->forceFill(['profile_photo_updated_at' => $incomingAt])->save();
                }

                DB::table('unit_sync_inbox')->where('organization_id', $organization->id)
                    ->where('source_system', 'legacy')->where('event_id', $data['event_id'])
                    ->update(['status' => 'processed', 'processed_at' => now(), 'updated_at' => now()]);

                return ['success' => true, 'event_id' => $data['event_id'], 'status' => $applied ? 'processed' : 'stale_ignored'];
            }, 3);

            return response()->json($result);
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['success' => false, 'message' => 'The profile photo synchronization event could not be processed.'], 500);
        }
    }
}
