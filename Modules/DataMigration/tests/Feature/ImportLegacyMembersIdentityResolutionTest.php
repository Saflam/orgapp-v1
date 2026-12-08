<?php

namespace Modules\DataMigration\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\Organization;
use Tests\TestCase;

class ImportLegacyMembersIdentityResolutionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'datamigration.legacy_connection' => 'legacy',
            'database.connections.legacy' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('legacy');

        $schema = Schema::connection('legacy');
        $schema->create('users', function ($table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });
        $schema->create('members', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('name')->nullable();
            $table->string('gender')->nullable();
            $table->string('blood_group')->nullable();
            $table->timestamps();
        });
        $schema->create('memberships', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('mid')->nullable();
            $table->date('start_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('type')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });
        $schema->create('member_details', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('member_unit_id')->nullable();
            $table->date('dob')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('profession')->nullable();
            $table->string('company')->nullable();
            $table->string('company_address')->nullable();
            $table->timestamps();
        });
        $schema->create('member_units', function ($table): void {
            $table->id();
            $table->string('name')->nullable();
        });
    }

    public function test_it_reuses_existing_account_by_case_insensitive_exact_email_and_creates_org_access(): void
    {
        $organization = Organization::factory()->create();
        $existing = User::factory()->create(['email' => 'shanoob.sekhar@example.test']);
        $this->insertLegacyMember(101, 'SHANOOB.SEKHAR@example.test', '+96550000001');

        $this->artisan('datamigration:import-members', [
            'organization_id' => $organization->id,
            '--execute' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('members', [
            'organization_id' => $organization->id,
            'user_id' => $existing->id,
        ]);
        $this->assertDatabaseHas('organization_memberships', [
            'organization_id' => $organization->id,
            'user_id' => $existing->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('data_migration_mappings', [
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'users',
            'source_id' => '101',
            'target_table' => 'users',
            'target_id' => (string) $existing->id,
        ]);
    }

    public function test_it_does_not_merge_on_phone_only_match_and_records_an_issue(): void
    {
        $organization = Organization::factory()->create();
        User::factory()->create([
            'email' => 'different.person@example.test',
            'phone' => '+96551111111',
        ]);
        $this->insertLegacyMember(102, 'other.person@example.test', '+96551111111');

        $this->artisan('datamigration:import-members', [
            'organization_id' => $organization->id,
            '--execute' => true,
        ])->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseMissing('members', ['organization_id' => $organization->id]);
        $this->assertDatabaseHas('data_migration_issues', [
            'source_id' => '102',
            'issue_code' => 'legacy_user_phone_conflict',
            'status' => 'open',
        ]);
    }

    public function test_dry_run_does_not_create_or_reuse_users_or_members(): void
    {
        $organization = Organization::factory()->create();
        User::factory()->create(['email' => 'existing@example.test']);
        $this->insertLegacyMember(103, 'existing@example.test', null);

        $this->artisan('datamigration:import-members', [
            'organization_id' => $organization->id,
        ])->assertExitCode(0);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('members', 0);
        $this->assertDatabaseCount('organization_memberships', 0);
        $this->assertDatabaseCount('data_migration_mappings', 0);
    }

    private function insertLegacyMember(int $id, string $email, ?string $phone): void
    {
        $legacy = DB::connection('legacy');
        $legacy->table('users')->insert([
            'id' => $id,
            'name' => 'Legacy Member '.$id,
            'email' => $email,
            'phone' => $phone,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $legacy->table('members')->insert([
            'id' => $id,
            'user_id' => $id,
            'name' => 'Legacy Member '.$id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
