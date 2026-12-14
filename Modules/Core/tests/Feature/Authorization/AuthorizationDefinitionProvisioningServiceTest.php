<?php

namespace Modules\Core\Tests\Feature\Authorization;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Permission;
use Modules\Core\Models\Role;
use Modules\Core\Services\AuthorizationDefinitionProvisioningService;
use Tests\TestCase;

class AuthorizationDefinitionProvisioningServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_provisions_global_authorization_definitions(): void
    {
        app(AuthorizationDefinitionProvisioningService::class)
            ->provision();

        $this->assertDatabaseHas('permissions', [
            'module' => 'member',
            'code' => 'members.view',
        ]);

        $this->assertDatabaseHas('permissions', [
            'module' => 'member',
            'code' => 'members.update',
        ]);

        $this->assertDatabaseHas('permissions', [
            'module' => 'member',
            'code' => 'members.profile.view',
        ]);

        $this->assertDatabaseHas('permissions', [
            'module' => 'member',
            'code' => 'members.profile.update',
        ]);

        // Optional modules register their permission providers through the
        // shared registry. Core provisioning persists permissions for every
        // globally enabled module without coupling the root seeder to them.
        foreach ([
            'banners' => 'banners.view',
            'news' => 'news.view',
            'articles' => 'articles.view',
        ] as $module => $permissionCode) {
            $this->assertDatabaseHas('permissions', [
                'module' => $module,
                'code' => $permissionCode,
            ]);
        }

        $this->assertDatabaseHas('roles', [
            'organization_id' => null,
            'code' => 'super_admin',
            'name' => 'Super Administrator',
            'is_system' => true,
        ]);
    }

    public function test_it_is_safe_to_provision_multiple_times(): void
    {
        $service = app(
            AuthorizationDefinitionProvisioningService::class
        );

        $service->provision();

        $permissionsAfterFirstProvision = Permission::query()
            ->orderBy('code')
            ->get([
                'code',
                'module',
                'name',
                'description',
            ])
            ->toArray();

        $service->provision();

        $permissionsAfterSecondProvision = Permission::query()
            ->orderBy('code')
            ->get([
                'code',
                'module',
                'name',
                'description',
            ])
            ->toArray();

        $this->assertSame(
            $permissionsAfterFirstProvision,
            $permissionsAfterSecondProvision
        );

        $this->assertSame(
            1,
            Role::query()
                ->whereNull('organization_id')
                ->where('code', 'super_admin')
                ->count()
        );
    }
}