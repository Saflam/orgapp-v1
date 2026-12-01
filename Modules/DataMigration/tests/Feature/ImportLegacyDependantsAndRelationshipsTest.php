<?php

namespace Modules\DataMigration\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\Organization;
use Modules\DataMigration\Models\DataMigrationMapping;
use Modules\Member\Models\Member;
use Tests\TestCase;

class ImportLegacyDependantsAndRelationshipsTest extends TestCase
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

        // The importer preflight verifies the legacy members table exists,
        // even though this focused test resolves member endpoints through
        // the already-created Saflivo migration mappings.
        $schema->create('members', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('type')->nullable();
            $table->timestamps();
        });

        $schema->create('member_dependents', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('parent_user_id')->nullable();
            $table->unsignedBigInteger('parent_mid')->nullable();
            $table->string('type')->nullable();
            $table->string('name')->nullable();
            $table->string('gender')->nullable();
            $table->date('dob')->nullable();
            $table->string('civil_id')->nullable();
            $table->timestamps();
        });

        $schema->create('member_enums', function ($table): void {
            $table->id();
            $table->string('slug');
            $table->string('name')->nullable();
        });

        $schema->create('member_relations', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->unsignedBigInteger('related_member_id')->nullable();
            $table->unsignedBigInteger('dependent_id')->nullable();
            $table->unsignedBigInteger('related_dependent_id')->nullable();
            $table->unsignedBigInteger('relationship_id');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function test_import_consolidates_reciprocal_and_duplicate_dependant_relationships_and_maps_multi_endpoint_rows(): void
    {
        $organization = Organization::factory()->create();

        $memberA = Member::factory()->create([
            'organization_id' => $organization->id,
        ]);

        $memberB = Member::factory()->create([
            'organization_id' => $organization->id,
        ]);

        DataMigrationMapping::query()->create([
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'members',
            'source_id' => '100',
            'target_table' => 'members',
            'target_id' => (string) $memberA->id,
            'mapped_at' => now(),
        ]);

        DataMigrationMapping::query()->create([
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'members',
            'source_id' => '200',
            'target_table' => 'members',
            'target_id' => (string) $memberB->id,
            'mapped_at' => now(),
        ]);

        DB::connection('legacy')->table('member_enums')->insert([
            ['id' => 21, 'slug' => 'spouse', 'name' => 'Spouse'],
            ['id' => 22, 'slug' => 'sibling', 'name' => 'Sibling'],
            ['id' => 23, 'slug' => 'grand_parent', 'name' => 'Grandparent'],
        ]);

        DB::connection('legacy')->table('member_dependents')->insert([
            [
                'id' => 1,
                'parent_user_id' => 999,
                'name' => 'Asha Nair',
                'gender' => 'female',
                'dob' => '2010-01-01',
                'civil_id' => 'CIV-001',
                'created_at' => '2024-01-01 00:00:00',
                'updated_at' => '2024-01-01 00:00:00',
            ],
            [
                'id' => 2,
                'parent_user_id' => 999,
                'name' => 'Arun Nair',
                'gender' => 'male',
                'dob' => '2012-02-02',
                'civil_id' => 'CIV-002',
                'created_at' => '2024-01-01 00:00:00',
                'updated_at' => '2024-01-01 00:00:00',
            ],
            [
                'id' => 3,
                'parent_user_id' => 999,
                'name' => 'ASHA  NAIR',
                'gender' => 'female',
                'dob' => '2010-01-01',
                'civil_id' => 'CIV-001',
                'created_at' => '2024-02-01 00:00:00',
                'updated_at' => '2024-02-01 00:00:00',
            ],
        ]);

        DB::connection('legacy')->table('member_relations')->insert([
            [
                'id' => 10,
                'member_id' => null,
                'related_member_id' => null,
                'dependent_id' => 1,
                'related_dependent_id' => 2,
                'relationship_id' => 22,
                'active' => true,
                'created_at' => '2024-03-01 00:00:00',
                'updated_at' => '2024-03-01 00:00:00',
            ],
            [
                'id' => 11,
                'member_id' => null,
                'related_member_id' => null,
                'dependent_id' => 2,
                'related_dependent_id' => 1,
                'relationship_id' => 22,
                'active' => true,
                'created_at' => '2024-03-01 00:00:00',
                'updated_at' => '2024-03-01 00:00:00',
            ],
            // This row encodes a second source pair that resolves to the same
            // destination pair because dependent 3 is a duplicate of dependent 1.
            [
                'id' => 12,
                'member_id' => null,
                'related_member_id' => null,
                'dependent_id' => 3,
                'related_dependent_id' => 2,
                'relationship_id' => 22,
                'active' => true,
                'created_at' => '2024-03-02 00:00:00',
                'updated_at' => '2024-03-02 00:00:00',
            ],
            // Each of these rows contains both a member-member pair and a
            // member-dependant pair, so the same source ID needs two mapping streams.
            [
                'id' => 20,
                'member_id' => 100,
                'related_member_id' => 200,
                'dependent_id' => null,
                'related_dependent_id' => 1,
                'relationship_id' => 21,
                'active' => true,
                'created_at' => '2024-04-01 00:00:00',
                'updated_at' => '2024-04-01 00:00:00',
            ],
            [
                'id' => 21,
                'related_dependent_id' => null,
                'member_id' => 200,
                'related_member_id' => 100,
                'dependent_id' => 1,
                'relationship_id' => 21,
                'active' => true,
                'created_at' => '2024-04-01 00:00:00',
                'updated_at' => '2024-04-01 00:00:00',
            ],
            // The same member pair may legitimately have another relationship type.
            // This must not be collapsed into the spouse relationship above.
            [
                'id' => 22,
                'member_id' => 100,
                'related_member_id' => 200,
                'dependent_id' => null,
                'related_dependent_id' => null,
                'relationship_id' => 22,
                'active' => true,
                'created_at' => '2024-04-02 00:00:00',
                'updated_at' => '2024-04-02 00:00:00',
            ],
            // grand_parent has no known inverse enum in the legacy data.
            // Preserve each source direction instead of canonicalizing it
            // into a potentially incorrect relationship type.
            [
                'id' => 30,
                'member_id' => 100,
                'related_member_id' => 200,
                'dependent_id' => null,
                'related_dependent_id' => null,
                'relationship_id' => 23,
                'active' => true,
                'created_at' => '2024-04-03 00:00:00',
                'updated_at' => '2024-04-03 00:00:00',
            ],
            [
                'id' => 31,
                'member_id' => 200,
                'related_member_id' => 100,
                'dependent_id' => null,
                'related_dependent_id' => null,
                'relationship_id' => 23,
                'active' => true,
                'created_at' => '2024-04-03 00:00:00',
                'updated_at' => '2024-04-03 00:00:00',
            ],
            // No inverse is known for grand_parent. Preserve dependant 2 -> 1
            // even though the destination IDs are also in descending order.
            [
                'id' => 32,
                'member_id' => null,
                'related_member_id' => null,
                'dependent_id' => 2,
                'related_dependent_id' => 1,
                'relationship_id' => 23,
                'active' => true,
                'created_at' => '2024-04-04 00:00:00',
                'updated_at' => '2024-04-04 00:00:00',
            ],
        ]);

        $this->artisan('datamigration:import-dependants', [
            'organization_id' => $organization->id,
            '--execute' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseCount('member_dependants', 2);
        $retainedAshaTargetId = DataMigrationMapping::query()
            ->where('organization_id', $organization->id)
            ->where('source_connection', 'legacy')
            ->where('source_table', 'member_dependents')
            ->where('source_id', '3')
            ->value('target_id');
        $this->assertSame(
            $retainedAshaTargetId,
            DataMigrationMapping::query()
                ->where('organization_id', $organization->id)
                ->where('source_connection', 'legacy')
                ->where('source_table', 'member_dependents')
                ->where('source_id', '1')
                ->value('target_id')
        );
        $this->assertDatabaseHas('member_dependants', [
            'id' => $retainedAshaTargetId,
            'first_name' => 'ASHA',
            'last_name' => 'NAIR',
        ]);
        $this->assertDatabaseCount('dependant_relationships', 2);
        $this->assertDatabaseCount('member_relationships', 4);
        $this->assertDatabaseCount('member_dependant_relationships', 1);
        $this->assertTrue($memberB->fresh()->relatedFromMembers->first()->is($memberA));
        $this->assertDatabaseHas('member_relationships', [
            'member_id' => $memberA->id,
            'related_member_id' => $memberB->id,
            'relationship_type' => 'spouse',
        ]);
        $this->assertDatabaseHas('member_relationships', [
            'member_id' => $memberA->id,
            'related_member_id' => $memberB->id,
            'relationship_type' => 'sibling',
        ]);
        $this->assertDatabaseHas('member_relationships', [
            'member_id' => $memberA->id,
            'related_member_id' => $memberB->id,
            'relationship_type' => 'grand_parent',
        ]);
        $this->assertDatabaseHas('member_relationships', [
            'member_id' => $memberB->id,
            'related_member_id' => $memberA->id,
            'relationship_type' => 'grand_parent',
        ]);

        $this->assertDatabaseHas('data_migration_mappings', [
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'member_dependents',
            'source_id' => '1',
            'target_table' => 'member_dependants',
        ]);

        $this->assertDatabaseHas('data_migration_mappings', [
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'member_dependents',
            'source_id' => '3',
            'target_table' => 'member_dependants',
        ]);

        // Rows 20 and 21 encode both endpoint categories. Row 22 encodes
        // only a member-to-member pair and must not receive a dependant mapping.
        foreach (['20', '21', '22'] as $sourceId) {
            $this->assertDatabaseHas('data_migration_mappings', [
                'organization_id' => $organization->id,
                'source_connection' => 'legacy',
                'source_table' => 'member_relations_member_member',
                'source_id' => $sourceId,
            ]);
        }

        foreach (['20', '21'] as $sourceId) {
            $this->assertDatabaseHas('data_migration_mappings', [
                'organization_id' => $organization->id,
                'source_connection' => 'legacy',
                'source_table' => 'member_relations_member_dependant',
                'source_id' => $sourceId,
            ]);
        }

        $this->assertDatabaseMissing('data_migration_mappings', [
            'organization_id' => $organization->id,
            'source_connection' => 'legacy',
            'source_table' => 'member_relations_member_dependant',
            'source_id' => '22',
        ]);

        $this->assertDatabaseHas('dependant_relationships', [
            'dependant_id' => DataMigrationMapping::query()
                ->where('organization_id', $organization->id)
                ->where('source_connection', 'legacy')
                ->where('source_table', 'member_dependents')
                ->where('source_id', '2')
                ->value('target_id'),
            'related_dependant_id' => DataMigrationMapping::query()
                ->where('organization_id', $organization->id)
                ->where('source_connection', 'legacy')
                ->where('source_table', 'member_dependents')
                ->where('source_id', '1')
                ->value('target_id'),
            'relationship_type' => 'grand_parent',
        ]);

        $this->assertSame(
            4,
            DataMigrationMapping::query()
                ->where('organization_id', $organization->id)
                ->where('source_connection', 'legacy')
                ->where('source_table', 'member_relations_dependant_dependant')
                ->count()
        );

        // Verify rerun mapping validation when source dependant order resolves
        // to descending destination IDs. The relationship itself is symmetric
        // and must still validate against its canonical destination endpoints.
        $firstDependantTargetId = DataMigrationMapping::query()
            ->where('organization_id', $organization->id)
            ->where('source_connection', 'legacy')
            ->where('source_table', 'member_dependents')
            ->where('source_id', '1')
            ->value('target_id');
        $secondDependantTargetId = DataMigrationMapping::query()
            ->where('organization_id', $organization->id)
            ->where('source_connection', 'legacy')
            ->where('source_table', 'member_dependents')
            ->where('source_id', '2')
            ->value('target_id');

        DataMigrationMapping::query()
            ->where('organization_id', $organization->id)
            ->where('source_connection', 'legacy')
            ->where('source_table', 'member_dependents')
            ->whereIn('source_id', ['1', '3'])
            ->update(['target_id' => $secondDependantTargetId]);

        DataMigrationMapping::query()
            ->where('organization_id', $organization->id)
            ->where('source_connection', 'legacy')
            ->where('source_table', 'member_dependents')
            ->where('source_id', '2')
            ->update(['target_id' => $firstDependantTargetId]);

        // Keep the already-imported member-to-dependant relationship consistent
        // with the deliberately reassigned source dependant mapping. This test
        // is isolating dependant-to-dependant endpoint canonicalization; without
        // this update, the importer should correctly reject the stale mapping.
        DB::table('member_dependant_relationships')
            ->where('dependant_id', $firstDependantTargetId)
            ->update(['dependant_id' => $secondDependantTargetId]);

        // Keep the directional grand_parent relationship aligned with the
        // deliberately swapped source mappings.
        DB::table('dependant_relationships')
            ->where('relationship_type', 'grand_parent')
            ->update([
                'dependant_id' => $firstDependantTargetId,
                'related_dependant_id' => $secondDependantTargetId,
            ]);

        $this->artisan('datamigration:import-dependants', [
            'organization_id' => $organization->id,
            '--execute' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseCount('dependant_relationships', 2);
        $this->assertDatabaseCount('member_relationships', 4);
        $this->assertDatabaseCount('member_dependant_relationships', 1);
    }

    public function test_dependant_deduplication_requires_corroborating_identity_fields(): void
    {
        $organization = Organization::factory()->create();

        DB::connection('legacy')->table('member_dependents')->insert([
            // Same parent and placeholder civil ID, but different people.
            [
                'id' => 101,
                'parent_user_id' => 900,
                'name' => 'Naiga Githindas',
                'dob' => '2021-01-01',
                'civil_id' => '300000000000',
                'created_at' => '2024-01-01 00:00:00',
                'updated_at' => '2024-01-01 00:00:00',
            ],
            [
                'id' => 102,
                'parent_user_id' => 900,
                'name' => 'Navin Githin',
                'dob' => '2022-01-01',
                'civil_id' => '300000000000',
                'created_at' => '2024-01-02 00:00:00',
                'updated_at' => '2024-01-02 00:00:00',
            ],
            // Same parent and real civil ID, but conflicting names and DOBs.
            [
                'id' => 103,
                'parent_user_id' => 901,
                'name' => 'Devitha Dijo',
                'dob' => '2020-01-16',
                'civil_id' => '323092401579',
                'created_at' => '2024-01-03 00:00:00',
                'updated_at' => '2024-01-03 00:00:00',
            ],
            [
                'id' => 104,
                'parent_user_id' => 901,
                'name' => 'Dhakshith Dijo',
                'dob' => '2023-09-24',
                'civil_id' => '323092401579',
                'created_at' => '2024-01-04 00:00:00',
                'updated_at' => '2024-01-04 00:00:00',
            ],
            // Exact identity match: these should still merge.
            [
                'id' => 105,
                'parent_user_id' => 902,
                'name' => 'Abhishek K P',
                'dob' => '2015-10-02',
                'civil_id' => '315100201922',
                'created_at' => '2024-01-05 00:00:00',
                'updated_at' => '2024-01-05 00:00:00',
            ],
            [
                'id' => 106,
                'parent_user_id' => 902,
                'name' => 'Abhishek K P',
                'dob' => '2015-10-02',
                'civil_id' => '315100201922',
                'created_at' => '2024-01-06 00:00:00',
                'updated_at' => '2024-01-06 00:00:00',
            ],
        ]);

        $this->artisan('datamigration:import-dependants', [
            'organization_id' => $organization->id,
            '--execute' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseCount('member_dependants', 5);

        $mapping = fn (string $sourceId) => DataMigrationMapping::query()
            ->where('organization_id', $organization->id)
            ->where('source_connection', 'legacy')
            ->where('source_table', 'member_dependents')
            ->where('source_id', $sourceId)
            ->value('target_id');

        $this->assertNotSame($mapping('101'), $mapping('102'));
        $this->assertNotSame($mapping('103'), $mapping('104'));
        $this->assertSame($mapping('105'), $mapping('106'));
    }
}
