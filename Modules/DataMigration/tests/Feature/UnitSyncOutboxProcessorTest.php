<?php

namespace Modules\DataMigration\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Unit;
use Modules\DataMigration\Models\UnitSyncOutbox;
use Modules\DataMigration\Services\UnitSyncOutboxProcessor;
use Modules\DataMigration\Services\UnitSyncService;
use Tests\TestCase;

class UnitSyncOutboxProcessorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'datamigration.unit_sync.endpoint' => 'https://saradhi.example/api/integration/v1/units/events',
            'datamigration.unit_sync.integration_key' => 'saflivo',
            'datamigration.unit_sync.secret' => 'test-shared-secret',
            'datamigration.unit_sync.max_attempts' => 3,
            'datamigration.unit_sync.retry_base_seconds' => 30,
            'datamigration.unit_sync.retry_max_seconds' => 300,
        ]);
    }

    public function test_successful_delivery_marks_the_outbox_event_as_sent(): void
    {
        Http::fake([
            '*' => Http::response([
                'success' => true,
                'status' => 'processed',
            ], 200),
        ]);

        [$organization, $outbox] = $this->makePendingOutbox();

        $processed = app(UnitSyncOutboxProcessor::class)->processPending();

        $this->assertSame(1, $processed);
        $this->assertDatabaseHas('unit_sync_outbox', [
            'id' => $outbox->id,
            'status' => 'sent',
            'attempts' => 1,
        ]);
        $this->assertNotNull($outbox->fresh()->sent_at);

        Http::assertSent(function ($request) use ($outbox, $organization): bool {
            $timestamp = $request->header('X-Integration-Timestamp')[0] ?? '';
            $signature = $request->header('X-Integration-Signature')[0] ?? '';
            $expected = hash_hmac(
                'sha256',
                $timestamp.'.'.$request->body(),
                'test-shared-secret'
            );
            $body = $request->data();

            return $request->url() === config('datamigration.unit_sync.endpoint')
                && $request->hasHeader('X-Integration-Key', 'saflivo')
                && hash_equals($expected, $signature)
                && ($body['event_id'] ?? null) === $outbox->event_id
                && ($body['organization_code'] ?? null) === $organization->code;
        });
    }

    public function test_duplicate_response_is_treated_as_successful_delivery(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true, 'status' => 'duplicate'], 409),
        ]);

        [, $outbox] = $this->makePendingOutbox();

        app(UnitSyncOutboxProcessor::class)->processPending();

        $this->assertDatabaseHas('unit_sync_outbox', [
            'id' => $outbox->id,
            'status' => 'sent',
        ]);
    }

    public function test_server_error_schedules_a_retry(): void
    {
        Http::fake([
            '*' => Http::response(['message' => 'Temporary failure'], 503),
        ]);

        [, $outbox] = $this->makePendingOutbox();

        app(UnitSyncOutboxProcessor::class)->processPending();

        $fresh = $outbox->fresh();

        $this->assertSame('pending', $fresh->status);
        $this->assertSame(1, $fresh->attempts);
        $this->assertNotNull($fresh->available_at);
        $this->assertNotNull($fresh->last_error);
        $this->assertNull($fresh->locked_at);
    }

    public function test_client_error_marks_event_as_failed_without_retry(): void
    {
        Http::fake([
            '*' => Http::response(['message' => 'Unauthorized'], 401),
        ]);

        [, $outbox] = $this->makePendingOutbox();

        app(UnitSyncOutboxProcessor::class)->processPending();

        $this->assertDatabaseHas('unit_sync_outbox', [
            'id' => $outbox->id,
            'status' => 'failed',
            'attempts' => 1,
        ]);
    }

    public function test_event_is_not_sent_when_organization_sync_is_disabled(): void
    {
        Http::fake();

        [, $outbox] = $this->makePendingOutbox(enabled: false);

        app(UnitSyncOutboxProcessor::class)->processPending();

        $this->assertDatabaseHas('unit_sync_outbox', [
            'id' => $outbox->id,
            'status' => 'pending',
            'attempts' => 0,
            'locked_at' => null,
        ]);

        Http::assertNothingSent();
    }

    public function test_missing_secret_marks_event_as_failed_without_making_a_request(): void
    {
        config(['datamigration.unit_sync.secret' => '']);
        Http::fake();

        [, $outbox] = $this->makePendingOutbox();

        app(UnitSyncOutboxProcessor::class)->processPending();

        $this->assertDatabaseHas('unit_sync_outbox', [
            'id' => $outbox->id,
            'status' => 'failed',
        ]);

        Http::assertNothingSent();
    }

    private function makePendingOutbox(bool $enabled = true): array
    {
        $organization = Organization::factory()->create();
        $unit = Unit::factory()->create([
            'organization_id' => $organization->id,
        ]);

        app(UnitSyncService::class)->setEnabled($organization, $enabled);

        $outbox = UnitSyncOutbox::query()->create([
            'organization_id' => $organization->id,
            'event_id' => (string) \Illuminate\Support\Str::uuid(),
            'entity_type' => 'unit',
            'entity_id' => (string) $unit->id,
            'operation' => 'created',
            'origin_system' => 'saflivo',
            'destination_system' => 'saradhi',
            'payload' => [
                'id' => (string) $unit->id,
                'name' => $unit->name,
                'code' => $unit->code,
                'parent_id' => null,
                'is_active' => true,
            ],
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now()->subSecond(),
        ]);

        return [$organization, $outbox];
    }
}
