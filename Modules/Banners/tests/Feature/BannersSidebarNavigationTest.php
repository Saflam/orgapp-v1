<?php

namespace Modules\Banners\Tests\Feature;

use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Permission;
use Modules\Core\Models\Role;
use Modules\Core\Services\OrganizationModuleService;
use Modules\Core\Services\OrganizationNavigationService;
use Modules\Core\Services\RoleAssignmentService;
use Tests\TestCase;

class BannersSidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_banners_navigation_is_registered_and_visible_to_a_user_with_permission(): void
    {
        config([
            'app.deployment_mode' => 'multi',
            'app.organization_base_domain' => 'lvh.me',
        ]);

        $organization = Organization::factory()->create();
        $modules = app(OrganizationModuleService::class);
        $modules->enable($organization, 'Core');
        $modules->enable($organization, 'Member');
        $modules->enable($organization, 'Banners');

        $user = User::factory()->create();
        $membership = OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $permission = Permission::create([
            'module' => 'banners',
            'name' => 'View Banners',
            'code' => 'banners.view',
            'description' => 'View banner administration.',
        ]);

        $role = Role::create([
            'organization_id' => $organization->id,
            'name' => 'Banners Navigation Role',
            'code' => 'banners_navigation_' . Str::lower(Str::random(8)),
        ]);
        $role->permissions()->attach($permission->id);
        app(RoleAssignmentService::class)->assign($membership, $role, $organization);

        $items = app(OrganizationNavigationService::class)->itemsFor($user, $organization);

        $this->assertContains('banners.management', array_column($items, 'route'));

        $url = 'http://' . $organization->slug . '.lvh.me:8000'
            . route('banners.management', [], false);

        $this->actingAs($user)
            ->get($url)
            ->assertOk()
            ->assertSee('Search banners by title or description')
            ->assertSee('Destination URL')
            ->assertDontSee('Article content (HTML)');
    }

    public function test_banners_navigation_is_not_returned_without_a_banners_permission(): void
    {
        $organization = Organization::factory()->create();
        $modules = app(OrganizationModuleService::class);
        $modules->enable($organization, 'Core');
        $modules->enable($organization, 'Member');
        $modules->enable($organization, 'Banners');

        $user = User::factory()->create(['is_system_admin' => false]);
        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $items = app(OrganizationNavigationService::class)->itemsFor($user, $organization);

        $this->assertNotContains('banners.management', array_column($items, 'route'));
    }
}
