<?php

namespace Modules\DataMigration\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\DataMigration\Models\ProfileSyncOutbox;
use Throwable;

class ProfileSyncOutboxProcessor
{
    public function processPending(int $limit = 100): array
    {
        $sent = 0;
        $failed = 0;

        ProfileSyncOutbox::query()
            ->where('status', 'processing')
            ->where('locked_at', '<=', now()->subMinutes(10))
            ->update([
                'status' => 'pending',
                'locked_at' => null,
                'available_at' => now(),
                'updated_at' => now(),
            ]);

        $ids = ProfileSyncOutbox::query()
            ->where('status', 'pending')
            ->where(function ($query): void {
                $query->whereNull('available_at')->orWhere('available_at', '<=', now());
            })
            ->orderBy('id')
            ->limit(max(1, min(1000, $limit)))
            ->pluck('id');

        foreach ($ids as $id) {
            $event = DB::transaction(function () use ($id): ?ProfileSyncOutbox {
                $record = ProfileSyncOutbox::query()->whereKey($id)->lockForUpdate()->first();
                if (! $record || $record->status !== 'pending') {
                    return null;
                }

                $record->forceFill([
                    'status' => 'processing',
                    'locked_at' => now(),
                ])->save();

                return $record;
            });

            if (! $event) {
                continue;
            }

            try {
                $endpoint = trim((string) config('datamigration.profile_sync.endpoint', ''));
                $secret = (string) config('datamigration.profile_sync.secret', '');
                $key = (string) config('datamigration.profile_sync.integration_key', 'saflivo');

                if ($endpoint === '' || $secret === '') {
                    throw new \RuntimeException('Profile sync endpoint or shared secret is not configured.');
                }

                $scheme = strtolower((string) parse_url($endpoint, PHP_URL_SCHEME));
                $host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));
                $validUrl = filter_var($endpoint, FILTER_VALIDATE_URL) !== false;
                $localHttpAllowed = $scheme === 'http'
                    && app()->environment('local')
                    && (bool) config('datamigration.profile_sync.allow_http_local', false)
                    && in_array($host, ['localhost', '127.0.0.1', '::1'], true);

                if (! $validUrl || ($scheme !== 'https' && ! $localHttpAllowed)) {
                    throw new \RuntimeException('The Saradhi profile sync endpoint must use HTTPS (except explicitly allowed localhost testing).');
                }

                $body = json_encode($event->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $timestamp = (string) now()->timestamp;
                $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

                $response = Http::timeout(max(1, (int) config('datamigration.profile_sync.timeout', 15)))
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'Content-Type' => 'application/json',
                        'X-Integration-Key' => $key,
                        'X-Integration-Timestamp' => $timestamp,
                        'X-Integration-Signature' => $signature,
                    ])
                    ->withBody($body, 'application/json')
                    ->post($endpoint);

                if ($response->successful() || ($response->status() === 409 && $response->json('status') === 'duplicate')) {
                    $event->forceFill([
                        'status' => 'sent',
                        'sent_at' => now(),
                        'locked_at' => null,
                        'last_error' => null,
                        'attempts' => $event->attempts + 1,
                    ])->save();
                    $sent++;
                    continue;
                }

                $error = 'HTTP '.$response->status().': '.substr((string) $response->body(), 0, 2000);
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }

            $attempts = $event->attempts + 1;
            $maxAttempts = max(1, (int) config('datamigration.profile_sync.max_attempts', 12));
            $event->forceFill([
                'status' => $attempts >= $maxAttempts ? 'failed' : 'pending',
                'attempts' => $attempts,
                'available_at' => $attempts >= $maxAttempts
                    ? null
                    : now()->addSeconds(min(21600, 30 * (2 ** min($attempts, 10)))),
                'locked_at' => null,
                'last_error' => substr($error, 0, 5000),
            ])->save();
            $failed++;
        }

        return ['sent' => $sent, 'failed' => $failed];
    }
}
