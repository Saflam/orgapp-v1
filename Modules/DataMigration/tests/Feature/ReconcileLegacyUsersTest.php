<?php

namespace Modules\DataMigration\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\Organization;
use Modules\DataMigration\Models\DataMigrationMapping;
use Modules\DataMigration\Models\DataMigrationRun;
use App\Models\User;
use Tests\TestCase;

class ReconcileLegacyUsersTest extends TestCase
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
            $table->timestamps();
        });

        $schema->create('membership_requests', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });
    }

    public function test_it_creates_only_users_missing_from_the_new_portal_and_records_mappings(): void
    {
        $organization = Organization::factory()->create();
        $legacy = DB::connection('legacy');

        $legacy->table('users')->insert([
            'id' => 901,
            'name' => 'New Legacy Applicant',
            'email' => 'new.applicant@example.test',
            'phone' => '+96550000001',
            'password' => bcrypt('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $legacy->table('members')->insert(['id' => 901, 'user_id' => 901, 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('datamigration:reconcile-legacy-users', [
            'organization_id' => $organization->id,
            '--execute' => true,
        ])->assertExitCode(0);

        $user = User::query()->where('email', 'new.applicant@example.test')->firstOrFail();
        $this->assertDatabaseHas('organization_memberships', [
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('data_migration_mappings', [
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'users',
            'source_id' => '901',
            'target_table' => 'users',
            'target_id' => (string) $user->id,
        ]);
    }

    public function test_it_repairs_a_missing_mapping_by_exact_email_without_creating_a_duplicate_user(): void
    {
        $organization = Organization::factory()->create();
        $existing = User::factory()->create(['email' => 'existing.member@example.test']);
        $legacy = DB::connection('legacy');
        $legacy->table('users')->insert([
            'id' => 902,
            'name' => 'Existing Member',
            'email' => 'existing.member@example.test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $legacy->table('members')->insert(['id' => 902, 'user_id' => 902, 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('datamigration:reconcile-legacy-users', [
            'organization_id' => $organization->id,
            '--execute' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('data_migration_mappings', [
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'users',
            'source_id' => '902',
            'target_table' => 'users',
            'target_id' => (string) $existing->id,
        ]);
    }

    public function test_it_matches_existing_accounts_case_insensitively_by_email(): void
    {
        $organization = Organization::factory()->create();
        $existing = User::factory()->create(['email' => 'existing.member@example.test']);
        $legacy = DB::connection('legacy');
        $legacy->table('users')->insert([
            'id' => 905,
            'name' => 'Existing Member',
            'email' => 'EXISTING.MEMBER@example.test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $legacy->table('members')->insert(['id' => 905, 'user_id' => 905, 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('datamigration:reconcile-legacy-users', [
            'organization_id' => $organization->id,
            '--execute' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('data_migration_mappings', [
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'users',
            'source_id' => '905',
            'target_id' => (string) $existing->id,
        ]);
    }

    public function test_dry_run_does_not_create_users_or_mappings(): void
    {
        $organization = Organization::factory()->create();
        $legacy = DB::connection('legacy');
        $legacy->table('users')->insert([
            'id' => 903,
            'name' => 'Dry Run Applicant',
            'email' => 'dry.run@example.test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $legacy->table('membership_requests')->insert([
            'id' => 1,
            'user_id' => 903,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('datamigration:reconcile-legacy-users', [
            'organization_id' => $organization->id,
        ])->assertExitCode(0);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('data_migration_mappings', 0);
        $this->assertDatabaseCount('organization_memberships', 0);
    }

    public function test_it_does_not_auto_merge_a_phone_only_match(): void
    {
        $organization = Organization::factory()->create();
        User::factory()->create([
            'email' => 'different.person@example.test',
            'phone' => '+96551111111',
        ]);
        $legacy = DB::connection('legacy');
        $legacy->table('users')->insert([
            'id' => 904,
            'name' => 'Possibly Different Person',
            'email' => 'other.email@example.test',
            'phone' => '+96551111111',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $legacy->table('members')->insert(['id' => 904, 'user_id' => 904, 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('datamigration:reconcile-legacy-users', [
            'organization_id' => $organization->id,
            '--execute' => true,
        ])->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('data_migration_mappings', 0);
        $this->assertDatabaseHas('data_migration_issues', [
            'source_id' => '904',
            'issue_code' => 'legacy_user_phone_conflict',
            'status' => 'open',
        ]);
    }
}
