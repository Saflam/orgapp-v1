<?php

namespace Modules\Events\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Events\Console\Commands\ExpireEventPasses;
use Modules\Core\Services\ModuleDependencyRegistry;
use Modules\Core\Services\PermissionRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Nwidart\Modules\Support\ModuleServiceProvider;

class EventsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Events';
    protected string $nameLower = 'events';

    protected array $commands = [
        ExpireEventPasses::class,
    ];

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        RateLimiter::for('events-attendance', function (Request $request): Limit {
            $identity = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(60)->by('events-attendance:'.$request->getHost().':'.$identity);
        });

        RateLimiter::for('events-pass-retry', function (Request $request): Limit {
            $identity = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(10)->by('events-pass-retry:'.$request->getHost().':'.$identity);
        });

        // Public endpoints use tenant-aware keys so one organization's traffic
        // does not consume another organization's quota when sharing a client IP.
        RateLimiter::for('events-public-registration', function (Request $request): Limit {
            return Limit::perMinute(10)->by('events-public-registration:'.$request->getHost().':'.$request->ip());
        });

        RateLimiter::for('events-public-pass-validation', function (Request $request): Limit {
            return Limit::perMinute(30)->by('events-public-pass-validation:'.$request->getHost().':'.$request->ip());
        });
    }

    /** Expire passes promptly after event end times. */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->command('events:expire-passes')->everyMinute()->withoutOverlapping();
    }

    public function register(): void
    {
        parent::register();

        $this->app->afterResolving(
            PermissionRegistry::class,
            function (PermissionRegistry $registry): void {
                $registry->registerProvider(new EventsPermissionProvider());
            }
        );

        $this->app->afterResolving(
            ModuleDependencyRegistry::class,
            function (ModuleDependencyRegistry $registry): void {
                $registry->register('Events', ['Core', 'Member']);
            }
        );

        $this->app->afterResolving(
            \Modules\Core\Services\NavigationRegistry::class,
            function (\Modules\Core\Services\NavigationRegistry $registry): void {
                $registry->register('Events', [
                    ['label' => 'Events', 'route' => 'events.management', 'permissions' => ['events.view', 'events.manage', 'events.publish', 'events.invitations.send', 'events.participants.no_show', 'events.attendance.scan', 'events.attendance.correct', 'events.attendance.audit.view', 'events.volunteers.manage', 'events.reports.view', 'events.settings.manage'], 'group' => 'Events', 'group_order' => 30, 'icon' => '▣', 'unit_scoped' => true],
                ]);
            }
        );

    }
}
