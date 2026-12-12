<?php

namespace Modules\Member\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Member\Console\Commands\SendScheduledMemberNotifications;
use Modules\Member\Console\Commands\GenerateMemberPaymentObligations;
use Modules\Core\Services\PermissionRegistry;
use Modules\Core\Services\RoleRegistry;
use Modules\Member\Providers\RouteServiceProvider;

class MemberServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Member';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'member';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    protected array $commands = [
        SendScheduledMemberNotifications::class,
        GenerateMemberPaymentObligations::class,
    ];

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
                $registry->registerProvider(
                    new MemberPermissionProvider()
                );
            }
        );

        $this->app->afterResolving(
            RoleRegistry::class,
            function (RoleRegistry $registry): void {
                $registry->registerProvider(
                    new MemberRoleProvider()
                );
            }
        );

        $this->app->singleton(
            \Modules\Member\Services\MemberProfileSectionExtensionRegistry::class,
            function ($app) {
                return new \Modules\Member\Services\MemberProfileSectionExtensionRegistry(
                    $app->make(\Modules\Core\Services\OrganizationModuleService::class),
                );
            },
        );

        $this->app->singleton(
            \Modules\Member\Services\MembershipApplicationExtensionRegistry::class,
            function ($app) {
                return new \Modules\Member\Services\MembershipApplicationExtensionRegistry(
                    $app->make(\Modules\Core\Services\OrganizationModuleService::class),
                );
            },
        );

        $this->app->afterResolving(
            \Modules\Core\Services\NavigationRegistry::class,
            function (\Modules\Core\Services\NavigationRegistry $registry): void {
                $registry->register('Member', [
                    ['label' => 'Members', 'route' => 'member.directory', 'permissions' => ['members.view', 'members.update'], 'group' => 'Members', 'group_order' => 10, 'icon' => '♙', 'unit_scoped' => true],
                    ['label' => 'Membership Applications', 'route' => 'member.membership-applications', 'permissions' => ['membership.application.view', 'membership.application.edit', 'membership.application.verify', 'membership.application.review', 'membership.application.approve', 'membership.application.confirm'], 'group' => 'Members', 'group_order' => 10, 'icon' => '▤'],
                    ['label' => 'Membership Types', 'route' => 'member.membership-types', 'permissions' => ['membership.payment-item.view', 'membership.payment-item.manage'], 'group' => 'Members', 'group_order' => 10, 'icon' => '▦'],
                    ['label' => 'Payment Categories', 'route' => 'member.payment-categories', 'permissions' => ['membership.payment-item.view', 'membership.payment-item.manage'], 'group' => 'Members', 'group_order' => 10, 'icon' => '▦'],
                    ['label' => 'Membership Payments', 'route' => 'member.payments.index', 'permissions' => ['membership.payment.view', 'membership.payment.receive'], 'group' => 'Members', 'group_order' => 10, 'icon' => '₹', 'unit_scoped' => true],
                    ['label' => 'Unit Transfers', 'route' => 'member.unit-transfers', 'permissions' => ['member.unit-transfer.view', 'member.unit-transfer.submit', 'member.unit-transfer.approve', 'member.unit-transfer.reject', 'member.unit-transfer.complete'], 'group' => 'Members', 'group_order' => 10, 'icon' => '⇄', 'unit_scoped' => true],
                ]);
            }
        );

    }


    /**
     * Define module schedules.
     * 
     * @param $schedule
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command('member:generate-payment-obligations')->dailyAt('07:45');
        $schedule->command('member:send-scheduled-notifications')->dailyAt('08:00');
    }
}
