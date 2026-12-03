<?php

namespace Modules\DataMigration\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\DataMigration\Models\DataMigrationMapping;
use Modules\DataMigration\Services\ReceiveLegacyUserSyncEvent;
use Tests\TestCase;

class LegacyUserSyncIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['datamigration.legacy_connection' => 'legacy']);
    }

    public function test_it_creates_a_saflivo_login_and_org_access_without_creating_a_member(): void
    {
        $organization = Organization::factory()->create(['code' => 'SARADHI']);

        $result = app(ReceiveLegacyUserSyncEvent::class)->handle($this->event($organization));

        $this->assertSame('processed', $result['status']);
        $this->assertDatabaseHas('users', [
            'id' => $result['user_id'],
            'email' => 'new.user@example.test',
            'name' => 'New User',
            'password' => null,
        ]);
        $this->assertDatabaseHas('organization_memberships', [
            'organization_id' => $organization->id,
            'user_id' => $result['user_id'],
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('data_migration_mappings', [
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'users',
            'source_id' => '71001',
            'target_table' => 'users',
            'target_id' => (string) $result['user_id'],
        ]);
        $this->assertDatabaseMissing('members', [
            'organization_id' => $organization->id,
            'user_id' => $result['user_id'],
        ]);
    }

    public function test_it_reuses_existing_import_mapping_and_updates_the_mapped_user(): void
    {
        $organization = Organization::factory()->create(['code' => 'SARADHI']);
        $user = \App\Models\User::factory()->create([
            'name' => 'Old Name',
            'email' => 'new.user@example.test',
        ]);
        DataMigrationMapping::query()->create([
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'users',
            'source_id' => '71001',
            'target_table' => 'users',
            'target_id' => (string) $user->id,
            'mapped_at' => now(),
        ]);

        $result = app(ReceiveLegacyUserSyncEvent::class)->handle($this->event($organization));

        $this->assertSame($user->id, $result['user_id']);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'New User',
        ]);
        $this->assertDatabaseCount('data_migration_mappings', 1);
    }

    public function test_it_binds_an_exact_email_match_when_a_legacy_mapping_is_missing(): void
    {
        $organization = Organization::factory()->create(['code' => 'SARADHI']);
        $existing = \App\Models\User::factory()->create([
            'name' => 'Existing Account',
            'email' => 'new.user@example.test',
        ]);

        $result = app(ReceiveLegacyUserSyncEvent::class)->handle($this->event($organization));

        $this->assertSame($existing->id, $result['user_id']);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('data_migration_mappings', [
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'users',
            'source_id' => '71001',
            'target_id' => (string) $existing->id,
        ]);
    }

    public function test_duplicate_event_is_idempotent(): void
    {
        $organization = Organization::factory()->create(['code' => 'SARADHI']);
        $event = $this->event($organization);

        $first = app(ReceiveLegacyUserSyncEvent::class)->handle($event);
        $second = app(ReceiveLegacyUserSyncEvent::class)->handle($event);

        $this->assertSame('processed', $first['status']);
        $this->assertSame('duplicate', $second['status']);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('data_migration_mappings', 1);
    }

    private function event(Organization $organization): array
    {
        return [
            'event_id' => 'f8e8c7a0-0a30-4a21-9b1d-8b5b1a000001',
            'organization_code' => $organization->code,
            'source_system' => 'legacy',
            'source_user_id' => '71001',
            'operation' => 'created',
            'user' => [
                'name' => 'New User',
                'email' => 'new.user@example.test',
                'phone' => '+96550000001',
                'email_verified_at' => null,
            ],
        ];
    }
}
