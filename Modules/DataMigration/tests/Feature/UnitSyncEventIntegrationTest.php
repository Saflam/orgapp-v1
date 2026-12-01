<?php

namespace Modules\DataMigration\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Events\UnitChanged;
use Modules\Core\Livewire\Organizations\UnitManagement;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Unit;
use Modules\DataMigration\Services\UnitSyncService;
use Tests\TestCase;

class UnitSyncEventIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_unit_records_an_outbox_event_when_sync_is_enabled(): void
    {
        $admin = User::factory()->create(['is_system_admin' => true]);
        $organization = Organization::factory()->create();

        app(UnitSyncService::class)->setEnabled($organization, true);

        Livewire::actingAs($admin)
            ->test(UnitManagement::class, ['organization' => $organization])
            ->set('name', 'Sync Unit')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('unit_sync_outbox', [
            'organization_id' => $organization->id,
            'entity_type' => 'unit',
            'operation' => 'created',
            'origin_system' => 'saflivo',
            'destination_system' => 'saradhi',
            'status' => 'pending',
        ]);

        $outbox = DB::table('unit_sync_outbox')
            ->where('organization_id', $organization->id)
            ->first();

        $payload = json_decode($outbox->payload, true);

        $this->assertSame('Sync Unit', $payload['name']);
        $this->assertSame('sync-unit', $payload['code']);
    }

    public function test_creating_a_unit_does_not_record_an_outbox_event_when_sync_is_disabled(): void
    {
        $admin = User::factory()->create(['is_system_admin' => true]);
        $organization = Organization::factory()->create();

        Livewire::actingAs($admin)
            ->test(UnitManagement::class, ['organization' => $organization])
            ->set('name', 'Local Only Unit')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('unit_sync_outbox', 0);
    }

    public function test_deactivating_a_unit_records_a_deactivated_outbox_event(): void
    {
        $admin = User::factory()->create(['is_system_admin' => true]);
        $organization = Organization::factory()->create();
        $unit = Unit::factory()->create([
            'organization_id' => $organization->id,
            'is_active' => true,
        ]);

        app(UnitSyncService::class)->setEnabled($organization, true);

        Livewire::actingAs($admin)
            ->test(UnitManagement::class, ['organization' => $organization])
            ->call('toggleActive', $unit->id);

        $this->assertDatabaseHas('unit_sync_outbox', [
            'organization_id' => $organization->id,
            'entity_id' => (string) $unit->id,
            'operation' => 'deactivated',
            'status' => 'pending',
        ]);
    }

    public function test_inbound_saradhi_unit_event_does_not_create_an_outbound_event(): void
    {
        $organization = Organization::factory()->create();
        $unit = Unit::factory()->create([
            'organization_id' => $organization->id,
        ]);

        app(UnitSyncService::class)->setEnabled($organization, true);

        event(new UnitChanged(
            unit: $unit,
            operation: 'updated',
            originSystem: 'saradhi',
        ));

        $this->assertDatabaseCount('unit_sync_outbox', 0);
    }
}
