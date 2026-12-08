<?php

namespace Modules\Committee\Tests\Feature;

use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Permission;
use Modules\Core\Models\Role;
use Modules\Core\Services\OrganizationModuleService;
use Modules\Core\Services\RoleAssignmentService;
use Modules\Member\Models\Member;
use Modules\Member\Models\Membership;
use Modules\Member\Models\MembershipType;
use Tests\TestCase;

class CommitteeMemberSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.deployment_mode' => 'multi',
            'app.organization_base_domain' => 'example.test',
        ]);
    }

    public function test_committee_member_picker_endpoint_uses_the_shared_search_service(): void
    {
        $organization = Organization::factory()->create([
            'slug' => 'committee-search',
        ]);

        $modules = app(OrganizationModuleService::class);
        $modules->enable($organization, 'Core');
        $modules->enable($organization, 'Member');
        $modules->enable($organization, 'Committee');

        $user = User::factory()->create();

        $organizationMembership = OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $permission = Permission::query()->firstOrCreate(
            ['code' => 'committee.memberships.manage'],
            [
                'module' => 'committee',
                'name' => 'Manage committee memberships',
            ],
        );

        $role = Role::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Committee Search Manager',
            'code' => 'committee_search_manager',
        ]);

        $role->permissions()->attach($permission);

        app(RoleAssignmentService::class)->assign(
            $organizationMembership,
            $role,
            $organization,
        );

        $member = Member::factory()
            ->forOrganization($organization)
            ->create([
                'membership_number' => 'SAA-0123',
            ]);

        $member->user->update([
            'name' => 'Jonathan Searchable',
        ]);

        // Create an active Member-module membership for the test member.
        $membershipType = MembershipType::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Regular',
            'code' => 'REG',
            'is_active' => true,
        ]);

        Membership::query()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'starts_at' => now()->toDateString(),
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->getJson(
                'http://committee-search.example.test/organization/committee/member-search?search=than%20search'
            )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $member->id)
            ->assertJsonPath('data.0.name', 'Jonathan Searchable');
    }

    public function test_committee_member_picker_endpoint_rejects_users_without_membership_management_permission(): void
    {
        $organization = Organization::factory()->create([
            'slug' => 'committee-search-denied',
        ]);

        app(OrganizationModuleService::class)->enable(
            $organization,
            'Committee',
        );

        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson(
                'http://committee-search-denied.example.test/organization/committee/member-search?search=member'
            )
            ->assertForbidden();
    }
}
