<?php

namespace Modules\Core\Tests\Feature\Organization\Ui;

use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\OrganizationModule;
use Modules\Core\Models\Permission;
use Modules\Core\Models\Role;
use Modules\Core\Models\RoleAssignment;
use Modules\Core\Services\AuthorizationDefinitionProvisioningService;
use Modules\Core\Services\OrganizationNavigationService;
use Tests\TestCase;

class OrganizationNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(AuthorizationDefinitionProvisioningService::class)->provision();
    }

    public function test_dashboard_is_available_to_a_member_with_an_events_permission(): void
    {
        [$organization, $user] = $this->createOrganizationMemberWithPermission('events.view', 'Events');

        $navigation = app(OrganizationNavigationService::class);

        $this->assertTrue($navigation->canAccessDashboard($user, $organization));
        $this->assertSame(
            ['events.management'],
            array_column($navigation->itemsFor($user, $organization), 'route'),
        );
    }

    public function test_sidebar_groups_follow_the_configured_organization_navigation_order(): void
    {
        [$organization, $user] = $this->createOrganizationMemberWithPermission('events.view', 'Events');

        foreach (['Committee', 'Finance'] as $module) {
            OrganizationModule::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'module' => $module],
                ['is_enabled' => true],
            );
        }

        $membership = OrganizationMembership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        foreach ([
            'members.view',
            'committee.view',
            'finance.account.view',
            'organization.users.view',
            'organization.settings.manage',
        ] as $permissionCode) {
            $permission = Permission::query()->where('code', $permissionCode)->firstOrFail();
            $role = Role::query()->create([
                'organization_id' => $organization->id,
                'name' => 'Navigation Order '.str_replace('.', ' ', $permissionCode),
                'code' => 'navigation_order_'.str_replace('.', '_', $permissionCode),
                'description' => null,
                'is_system' => false,
            ]);
            $role->permissions()->attach($permission->id);

            RoleAssignment::query()->create([
                'organization_membership_id' => $membership->id,
                'role_id' => $role->id,
                'context_type' => 'organization',
                'context_id' => $organization->id,
                'starts_at' => now()->subMinute(),
                'ends_at' => null,
            ]);
        }

        $items = app(OrganizationNavigationService::class)->itemsFor($user, $organization);
        $groups = array_values(array_unique(array_column($items, 'group')));

        $this->assertSame([
            'Members',
            'Committee',
            'Events',
            'Finance',
            'Access Control',
            'Settings',
        ], $groups);
    }

    public function test_disabled_optional_module_navigation_is_not_returned(): void
    {
        [$organization, $user] = $this->createOrganizationMemberWithPermission('events.view', 'Events');
        OrganizationModule::query()
            ->where('organization_id', $organization->id)
            ->where('module', 'Events')
            ->update(['is_enabled' => false]);

        $navigation = app(OrganizationNavigationService::class);

        $this->assertFalse($navigation->canAccessDashboard($user, $organization));
        $this->assertSame([], $navigation->itemsFor($user, $organization));
    }

    public function test_member_without_an_organization_permission_cannot_access_dashboard(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create(['is_system_admin' => false]);
        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);
        OrganizationModule::query()->create([
            'organization_id' => $organization->id,
            'module' => 'Core',
            'is_enabled' => true,
        ]);

        $this->assertFalse(app(OrganizationNavigationService::class)->canAccessDashboard($user, $organization));
    }

    /** @return array{Organization, User} */
    private function createOrganizationMemberWithPermission(string $permissionCode, string $module): array
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create(['is_system_admin' => false]);
        $membership = OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        OrganizationModule::query()->create([
            'organization_id' => $organization->id,
            'module' => 'Core',
            'is_enabled' => true,
        ]);
        OrganizationModule::query()->create([
            'organization_id' => $organization->id,
            'module' => 'Member',
            'is_enabled' => true,
        ]);
        OrganizationModule::query()->create([
            'organization_id' => $organization->id,
            'module' => $module,
            'is_enabled' => true,
        ]);

        $permission = Permission::query()->where('code', $permissionCode)->firstOrFail();
        $role = Role::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Navigation Test Role',
            'code' => 'navigation_test_role',
            'description' => null,
            'is_system' => false,
        ]);
        $role->permissions()->attach($permission->id);

        RoleAssignment::query()->create([
            'organization_membership_id' => $membership->id,
            'role_id' => $role->id,
            'context_type' => 'organization',
            'context_id' => $organization->id,
            'starts_at' => now()->subMinute(),
            'ends_at' => null,
        ]);

        return [$organization, $user];
    }
}
