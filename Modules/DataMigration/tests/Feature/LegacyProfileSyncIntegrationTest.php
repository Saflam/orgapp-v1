<?php

namespace Modules\DataMigration\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\DataMigration\Models\DataMigrationMapping;
use Modules\DataMigration\Services\ReceiveLegacyProfileSyncEvent;
use Tests\TestCase;

class LegacyProfileSyncIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['datamigration.legacy_connection' => 'legacy']);
    }

    public function test_it_updates_the_mapped_user_and_generic_profile_details(): void
    {
        $organization = Organization::factory()->create(['code' => 'SARADHI']);
        $user = User::factory()->create([
            'name' => 'Before Name',
            'email' => 'member@example.test',
            'phone' => '+96550000000',
        ]);
        $this->map($organization, $user);

        $result = app(ReceiveLegacyProfileSyncEvent::class)->handle($this->event($organization));

        $this->assertSame('processed', $result['status']);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Member',
            'email' => 'member@example.test',
            'phone' => '+96551112222',
        ]);
        $details = $user->fresh()->details;

        $this->assertNotNull($details);
        $this->assertSame('female', $details->gender);
        $this->assertSame('O+', $details->blood_group);
        $this->assertSame(
            '1990-04-05',
            $details->date_of_birth?->toDateString()
        );
        $this->assertSame('51112222', $details->whatsapp);
        $this->assertSame('+965', $details->whatsapp_calling_code);
        $this->assertSame('Teacher', $details->profession);
        $this->assertDatabaseHas('unit_sync_inbox', [
            'event_id' => $this->event($organization)['event_id'],
            'entity_type' => 'user_profile',
            'status' => 'processed',
        ]);
    }

    public function test_profile_event_is_idempotent(): void
    {
        $organization = Organization::factory()->create(['code' => 'SARADHI']);
        $user = User::factory()->create(['email' => 'member@example.test']);
        $this->map($organization, $user);
        $event = $this->event($organization);

        $first = app(ReceiveLegacyProfileSyncEvent::class)->handle($event);
        $second = app(ReceiveLegacyProfileSyncEvent::class)->handle($event);

        $this->assertSame('processed', $first['status']);
        $this->assertSame('duplicate', $second['status']);
        $this->assertDatabaseCount('unit_sync_inbox', 1);
    }

    private function map(Organization $organization, User $user): void
    {
        DataMigrationMapping::query()->create([
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'users',
            'source_id' => '71001',
            'target_table' => 'users',
            'target_id' => (string) $user->id,
            'mapped_at' => now(),
        ]);
    }

    private function event(Organization $organization): array
    {
        return [
            'event_id' => 'c8e8c7a0-0a30-4a21-9b1d-8b5b1a000001',
            'event_type' => 'profile',
            'organization_code' => $organization->code,
            'source_system' => 'legacy',
            'source_user_id' => '71001',
            'operation' => 'updated',
            'user' => [
                'name' => 'Updated Member',
                'phone' => '+96551112222',
            ],
            'profile' => [
                'gender' => 'female',
                'blood_group' => 'O+',
                'date_of_birth' => '1990-04-05',
                'whatsapp' => '51112222',
                'whatsapp_calling_code' => '+965',
                'home_contact' => '50000000',
                'profession' => 'Teacher',
                'company' => 'Example School',
                'company_address' => 'Kuwait City',
            ],
        ];
    }
}
