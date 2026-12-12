<?php

namespace Modules\Committee\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Core\Services\AuthorizationContributorRegistry;
use Modules\Core\Services\PermissionRegistry;
use Modules\Member\Services\MemberProfileSectionExtensionRegistry;
use Modules\Committee\Services\TrusteeMemberProfileSection;

class CommitteeServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Committee';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'committee';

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
    ];

    public function register(): void
    {
        parent::register();

        $this->app->afterResolving(
            PermissionRegistry::class,
            function (PermissionRegistry $registry): void {
                $registry->registerProvider(new CommitteePermissionProvider());
            }
        );

        $this->app->afterResolving(
            AuthorizationContributorRegistry::class,
            function (AuthorizationContributorRegistry $registry): void {
                $registry->register(
                    new \Modules\Committee\Services\CommitteeAuthorizationContributor()
                );
            }
        );

        $this->app->afterResolving(
            MemberProfileSectionExtensionRegistry::class,
            function (MemberProfileSectionExtensionRegistry $registry): void {
                $registry->register($this->app->make(TrusteeMemberProfileSection::class));
            }
        );

        $this->app->afterResolving(
            \Modules\Core\Services\NavigationRegistry::class,
            function (\Modules\Core\Services\NavigationRegistry $registry): void {
                $registry->register('Committee', [
                    ['label' => 'Overview', 'route' => 'committee.dashboard', 'permissions' => ['committee.view', 'committee.manage', 'committee.memberships.view', 'committee.memberships.manage', 'committee.designations.view', 'committee.designations.manage', 'trustee.view', 'trustee.manage'], 'group' => 'Committee', 'group_order' => 20, 'icon' => '⌂'],
                    ['label' => 'Committees', 'route' => 'committee.committees', 'permissions' => ['committee.view', 'committee.manage'], 'group' => 'Committee', 'group_order' => 20, 'icon' => '▦'],
                    ['label' => 'Designations', 'route' => 'committee.designations', 'permissions' => ['committee.designations.view', 'committee.designations.manage'], 'group' => 'Committee', 'group_order' => 20, 'icon' => '▤'],
                    ['label' => 'Trustees', 'route' => 'committee.trustees.index', 'permissions' => ['trustee.view', 'trustee.manage'], 'group' => 'Committee', 'group_order' => 20, 'icon' => '♙'],
                ]);
            }
        );

    }

    /**
     * Define module schedules.
     * 
     * @param $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}
