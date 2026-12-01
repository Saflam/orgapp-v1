<?php

namespace Modules\Member\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Member\Models\DependantRelationship;
use Modules\Member\Models\MemberDependant;
use Tests\TestCase;

class DependantRelationshipModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_dependant_relationship_links_two_dependants(): void
    {
        $organization = Organization::factory()->create();

        $first = MemberDependant::create([
            'organization_id' => $organization->id,
            'first_name' => 'Asha',
        ]);

        $second = MemberDependant::create([
            'organization_id' => $organization->id,
            'first_name' => 'Arun',
        ]);

        $relationship = DependantRelationship::create([
            'dependant_id' => $first->id,
            'related_dependant_id' => $second->id,
            'relationship_type' => 'sibling',
        ]);

        $this->assertTrue($relationship->dependant->is($first));
        $this->assertTrue($relationship->relatedDependant->is($second));
        $this->assertCount(1, $first->dependantRelationships);
        $this->assertCount(1, $second->relatedDependantRelationships);
    }

    public function test_both_dependants_can_retrieve_the_other_side_of_the_link(): void
    {
        $organization = Organization::factory()->create();

        $first = MemberDependant::create([
            'organization_id' => $organization->id,
            'first_name' => 'Asha',
        ]);

        $second = MemberDependant::create([
            'organization_id' => $organization->id,
            'first_name' => 'Arun',
        ]);

        DependantRelationship::create([
            'dependant_id' => min($first->id, $second->id),
            'related_dependant_id' => max($first->id, $second->id),
            'relationship_type' => 'sibling',
        ]);

        $this->assertCount(1, $first->relatedDependants);
        $this->assertCount(1, $second->relatedFromDependants);
    }

    public function test_duplicate_canonical_relationships_are_rejected_by_the_database(): void
    {
        $organization = Organization::factory()->create();

        $first = MemberDependant::create([
            'organization_id' => $organization->id,
            'first_name' => 'Asha',
        ]);

        $second = MemberDependant::create([
            'organization_id' => $organization->id,
            'first_name' => 'Arun',
        ]);

        $attributes = [
            'dependant_id' => min($first->id, $second->id),
            'related_dependant_id' => max($first->id, $second->id),
            'relationship_type' => 'sibling',
        ];

        DependantRelationship::create($attributes);

        $this->expectException(\Illuminate\Database\QueryException::class);

        DependantRelationship::create($attributes);
    }
}
