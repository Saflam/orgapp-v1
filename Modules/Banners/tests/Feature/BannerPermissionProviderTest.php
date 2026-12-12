<?php

namespace Modules\Banners\Tests\Feature;

use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Banners\Database\Seeders\BannersDatabaseSeeder;
use Modules\Banners\Providers\BannerPermissionProvider;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Permission;
use Modules\Core\Models\Role;
use Modules\Core\Services\AuthorizationService;
use Modules\Core\Services\RoleAssignmentService;
use Tests\TestCase;

class BannerPermissionProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_registers_all_banner_permissions_idempotently(): void
    {
        $seeder = new BannersDatabaseSeeder();

        $seeder->run();
        $seeder->run();

        $definitions = (new BannerPermissionProvider())->permissions();

        $this->assertCount(17, $definitions);

        foreach ($definitions as $definition) {
            $this->assertDatabaseHas('permissions', [
                'module' => 'banners',
                'code' => $definition['code'],
                'name' => $definition['name'],
            ]);

            $this->assertSame(
                1,
                Permission::query()
                    ->where('code', $definition['code'])
                    ->count()
            );
        }
    }

    public function test_organization_super_administrator_can_use_every_registered_banner_permission(): void
    {
        (new BannersDatabaseSeeder())->run();

        $organization = Organization::factory()->create();
        $user = User::factory()->create();

        $membership = OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $role = Role::create([
            'organization_id' => null,
            'name' => 'Super Administrator',
            'code' => 'super_admin',
            'description' => 'Full administrative access within the organization.',
            'is_system' => true,
        ]);

        app(RoleAssignmentService::class)->assign(
            $membership,
            $role,
            $organization,
            startsAt: now()->subMinute(),
        );

        $authorization = app(AuthorizationService::class);
        $context = new AuthorizationContext((int) $organization->id);

        foreach ((new BannerPermissionProvider())->permissions() as $definition) {
            $this->assertTrue(
                $authorization->can($user, $definition['code'], $context),
                'Expected organization Super Administrator to have '.$definition['code']
            );
        }
    }
}
