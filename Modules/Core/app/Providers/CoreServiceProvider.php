<?php

namespace Modules\Core\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Core\Providers\CoreRoleProvider;
use Modules\Core\Providers\EventServiceProvider;
use Modules\Core\Providers\PermissionServiceProvider;
use Modules\Core\Providers\RoleServiceProvider;
use Modules\Core\Providers\RouteServiceProvider;
use Modules\Core\Services\ModuleDependencyRegistry;
use Modules\Core\Services\RoleRegistry;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CoreServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Core';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'core';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
        PermissionServiceProvider::class,
        RoleServiceProvider::class,
        NotificationServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();
        $this->mergeConfigFrom(module_path($this->name, 'config/whatsapp.php'), 'core.whatsapp');

        $this->app->singleton(
            \Modules\Core\Services\PublicHomepageContentRegistry::class,
            fn () => new \Modules\Core\Services\PublicHomepageContentRegistry(),
        );

        $this->app->singleton(
            \Modules\Core\Services\NavigationRegistry::class,
            fn () => new \Modules\Core\Services\NavigationRegistry(),
        );

        $this->app->singleton(
            \Modules\Core\Services\OrganizationNavigationService::class,
        );

        $this->app->afterResolving(
            \Modules\Core\Services\NavigationRegistry::class,
            function (\Modules\Core\Services\NavigationRegistry $registry): void {
                $registry->register('Core', [
                    ['label' => 'Organization Settings', 'route' => 'core.organization.settings', 'permissions' => ['organization.settings.manage'], 'group' => 'Settings', 'group_order' => 60, 'icon' => '⚙'],
                    ['label' => 'Notification Settings', 'route' => 'core.organization.notifications', 'permissions' => ['notification.channel.manage'], 'group' => 'Settings', 'group_order' => 60, 'icon' => '◉'],
                    ['label' => 'Organization Users', 'route' => 'core.access-control.users', 'permissions' => ['organization.users.view'], 'group' => 'Access Control', 'group_order' => 50, 'icon' => '♙'],
                    ['label' => 'Roles & Permissions', 'route' => 'core.access-control.roles', 'permissions' => ['organization.roles.manage'], 'group' => 'Access Control', 'group_order' => 50, 'icon' => '♧'],
                    ['label' => 'Role Assignments', 'route' => 'core.access-control.assignments', 'permissions' => ['organization.roles.assign'], 'group' => 'Access Control', 'group_order' => 50, 'icon' => '⇄'],
                    ['label' => 'Identification Settings', 'route' => 'core.organization.identifications', 'permissions' => ['organization.settings.manage'], 'group' => 'Settings', 'group_order' => 60, 'icon' => '▤'],
                    ['label' => 'Unit Management', 'route' => 'core.organization.units', 'permissions' => ['organization.settings.manage'], 'group' => 'Settings', 'group_order' => 60, 'icon' => '▦'],
                ]);
            }
        );

        $this->app->singleton(
            ModuleDependencyRegistry::class,
            function (): ModuleDependencyRegistry {
                return new ModuleDependencyRegistry();
            },
        );

        $this->app->singleton(
            \Modules\Core\Services\AuthorizationContributorRegistry::class,
            fn () => new \Modules\Core\Services\AuthorizationContributorRegistry(),
        );

        $this->app->afterResolving(
            \Modules\Core\Services\PermissionRegistry::class,
            function (\Modules\Core\Services\PermissionRegistry $registry): void {
                $registry->registerProvider(new CorePermissionProvider());
            }
        );

        $this->app->afterResolving(
            RoleRegistry::class,
            function (RoleRegistry $registry): void {
                $registry->registerProvider(
                    new CoreRoleProvider()
                );
            }
        );
    }

    /**
     * Define module schedules.
     *
     * @param Schedule $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}