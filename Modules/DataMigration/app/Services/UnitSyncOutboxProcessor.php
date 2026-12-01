<?php

namespace Modules\DataMigration\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\DataMigration\Models\UnitSyncOutbox;
use Throwable;

class UnitSyncOutboxProcessor
{
    public function __construct(
        private readonly UnitSyncService $unitSync,
    ) {
    }

    /**
     * Process up to the requested number of currently eligible Outbox events.
     * Returns the number of records claimed for processing.
     */
    public function processPending(int $limit = 100): int
    {
        $processed = 0;

        for ($i = 0; $i < max(1, $limit); $i++) {
            $outbox = $this->claimNext();

            if ($outbox === null) {
                break;
            }

            $processed++;

            if (! $outbox->organization || ! $this->unitSync->isEnabled($outbox->organization)) {
                $outbox->forceFill([
                    'status' => 'pending',
                    'attempts' => max(0, $outbox->attempts - 1),
                    'locked_at' => null,
                ])->save();

                continue;
            }

            $this->deliver($outbox);
        }

        return $processed;
    }

    private function claimNext(): ?UnitSyncOutbox
    {
        return DB::transaction(function (): ?UnitSyncOutbox {
            $staleBefore = now()->subMinutes(
                max(1, (int) config('datamigration.unit_sync.lock_timeout_minutes', 5))
            );

            $outbox = UnitSyncOutbox::query()
                ->where(function ($query) use ($staleBefore): void {
                    $query->where(function ($pending): void {
                        $pending->where('status', 'pending')
                            ->where(function ($available): void {
                                $available->whereNull('available_at')
                                    ->orWhere('available_at', '<=', now());
                            });
                    })->orWhere(function ($processing) use ($staleBefore): void {
                        $processing->where('status', 'processing')
                            ->whereNotNull('locked_at')
                            ->where('locked_at', '<=', $staleBefore);
                    });
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (! $outbox) {
                return null;
            }

            $outbox->forceFill([
                'status' => 'processing',
                'attempts' => $outbox->attempts + 1,
                'locked_at' => now(),
                'last_error' => null,
            ])->save();

            return $outbox->fresh(['organization']);
        });
    }

    private function deliver(UnitSyncOutbox $outbox): void
    {
        $endpoint = trim((string) config('datamigration.unit_sync.endpoint'));
        $secret = (string) config('datamigration.unit_sync.secret');
        $integrationKey = (string) config('datamigration.unit_sync.integration_key', 'saflivo');

        if ($endpoint === '' || $secret === '') {
            $this->markFailed($outbox, 'Unit synchronization endpoint or shared secret is not configured.');

            return;
        }

        $scheme = strtolower((string) parse_url($endpoint, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));

        $isValidUrl = filter_var($endpoint, FILTER_VALIDATE_URL) !== false;
        $isHttps = $scheme === 'https';
        $isAllowedLocalHttp = $scheme === 'http'
            && app()->environment('local')
            && (bool) config('datamigration.unit_sync.allow_http_local', false)
            && in_array($host, ['localhost', '127.0.0.1', '::1'], true);

        if (! $isValidUrl || (! $isHttps && ! $isAllowedLocalHttp)) {
            $this->markFailed(
                $outbox,
                'The Saradhi integration endpoint must use HTTPS. HTTP is permitted only for explicitly enabled localhost testing.'
            );

            return;
        }

        $body = json_encode([
            'event_id' => $outbox->event_id,
            'organization_code' => $outbox->organization?->code,
            'entity_type' => $outbox->entity_type,
            'entity_id' => $outbox->entity_id,
            'operation' => $outbox->operation,
            'origin_system' => $outbox->origin_system,
            'payload' => $outbox->payload,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($body === false) {
            $this->markFailed($outbox, 'Unable to encode the Outbox event payload.');

            return;
        }

        $timestamp = (string) now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        try {
            $response = Http::timeout(
                max(1, (int) config('datamigration.unit_sync.timeout', 15))
            )->withHeaders([
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'X-Integration-Key' => $integrationKey,
                'X-Integration-Timestamp' => $timestamp,
                'X-Integration-Signature' => $signature,
            ])->withBody($body, 'application/json')->post($endpoint);

            if ($this->isDelivered($response)) {
                $outbox->forceFill([
                    'status' => 'sent',
                    'sent_at' => now(),
                    'locked_at' => null,
                    'last_error' => null,
                ])->save();

                return;
            }

            $message = 'Saradhi returned HTTP '.$response->status().': '.substr(
                (string) $response->body(),
                0,
                2000
            );

            if ($this->isRetryable($response)) {
                $this->scheduleRetry($outbox, $message);

                return;
            }

            $this->markFailed($outbox, $message);
        } catch (Throwable $exception) {
            $this->scheduleRetry(
                $outbox,
                get_class($exception).': '.$exception->getMessage()
            );
        }
    }

    private function isDelivered(Response $response): bool
    {
        if ($response->successful()) {
            return true;
        }

        return $response->status() === 409
            && $response->json('status') === 'duplicate';
    }

    private function isRetryable(Response $response): bool
    {
        return in_array($response->status(), [408, 425, 429], true)
            || $response->serverError();
    }

    private function scheduleRetry(UnitSyncOutbox $outbox, string $error): void
    {
        $maxAttempts = max(1, (int) config('datamigration.unit_sync.max_attempts', 8));

        if ($outbox->attempts >= $maxAttempts) {
            $this->markFailed($outbox, $error);

            return;
        }

        $base = max(1, (int) config('datamigration.unit_sync.retry_base_seconds', 30));
        $maximum = max($base, (int) config('datamigration.unit_sync.retry_max_seconds', 3600));
        $delay = min($maximum, $base * (2 ** min(20, max(0, $outbox->attempts - 1))));

        $outbox->forceFill([
            'status' => 'pending',
            'available_at' => now()->addSeconds($delay),
            'locked_at' => null,
            'last_error' => substr($error, 0, 5000),
        ])->save();
    }

    private function markFailed(UnitSyncOutbox $outbox, string $error): void
    {
        $outbox->forceFill([
            'status' => 'failed',
            'locked_at' => null,
            'last_error' => substr($error, 0, 5000),
        ])->save();
    }
}
