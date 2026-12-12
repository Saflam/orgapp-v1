<?php

namespace Modules\Articles\Tests\Feature;

use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Permission;
use Modules\Core\Models\Role;
use Modules\Core\Services\AuthorizationService;
use Modules\Articles\Providers\ArticlePermissionProvider;
use Tests\TestCase;

class ArticleSuperAdminAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_organization_super_admin_has_all_article_permissions(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create();
        $membership = OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $permissionCodes = collect((new ArticlePermissionProvider())->permissions())
            ->pluck('code')
            ->all();

        foreach ((new ArticlePermissionProvider())->permissions() as $definition) {
            Permission::create($definition);
        }

        $role = Role::create([
            'organization_id' => null,
            'name' => 'Super Administrator',
            'code' => 'super_admin',
            'is_system' => true,
        ]);

        \Modules\Core\Models\RoleAssignment::create([
            'organization_membership_id' => $membership->id,
            'role_id' => $role->id,
            'context_type' => 'organization',
            'context_id' => $organization->id,
            'starts_at' => now()->subMinute(),
        ]);

        $authorization = app(AuthorizationService::class);
        $context = new AuthorizationContext($organization->id);

        foreach ($permissionCodes as $permissionCode) {
            $this->assertTrue(
                $authorization->can($user, $permissionCode, $context),
                "Organization Super Administrator should have [{$permissionCode}].",
            );
        }
    }
}
