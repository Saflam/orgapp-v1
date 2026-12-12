<?php

namespace Modules\Articles\Tests\Feature;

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

class ArticleSidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_article_navigation_is_registered_and_visible_to_a_user_with_article_permission(): void
    {
        config([
            'app.deployment_mode' => 'multi',
            'app.organization_base_domain' => 'lvh.me',
        ]);

        $organization = Organization::factory()->create();
        $modules = app(OrganizationModuleService::class);
        $modules->enable($organization, 'Core');
        $modules->enable($organization, 'Member');
        $modules->enable($organization, 'Articles');

        $user = User::factory()->create();
        $membership = OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $permission = Permission::create([
            'module' => 'articles',
            'name' => 'View Article',
            'code' => 'articles.view',
            'description' => 'View article administration.',
        ]);

        $role = Role::create([
            'organization_id' => $organization->id,
            'name' => 'Article Navigation Role',
            'code' => 'article_navigation_' . Str::lower(Str::random(8)),
        ]);
        $role->permissions()->attach($permission->id);
        app(RoleAssignmentService::class)->assign($membership, $role, $organization);

        $items = app(OrganizationNavigationService::class)->itemsFor($user, $organization);

        $this->assertContains('articles.management', array_column($items, 'route'));

        $url = 'http://' . $organization->slug . '.lvh.me:8000'
            . route('articles.management', [], false);

        $this->actingAs($user)
            ->get($url)
            ->assertOk()
            ->assertSee('Search by title (English or Malayalam)')
            ->assertDontSee('browser-based article editor');
    }

    public function test_article_navigation_is_not_returned_without_a_article_permission(): void
    {
        $organization = Organization::factory()->create();
        $modules = app(OrganizationModuleService::class);
        $modules->enable($organization, 'Core');
        $modules->enable($organization, 'Member');
        $modules->enable($organization, 'Articles');

        $user = User::factory()->create(['is_system_admin' => false]);
        OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $items = app(OrganizationNavigationService::class)->itemsFor($user, $organization);

        $this->assertNotContains('articles.management', array_column($items, 'route'));
    }
}
