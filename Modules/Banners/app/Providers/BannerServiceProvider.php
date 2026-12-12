<?php

namespace Modules\Banners\Providers;

use Modules\Core\Services\ModuleDependencyRegistry;
use Modules\Core\Services\NavigationRegistry;
use Modules\Core\Services\PermissionRegistry;
use Modules\Banners\Services\BannerAudienceProviderRegistry;
use Nwidart\Modules\Support\ModuleServiceProvider;

class BannerServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Banners';
    protected string $nameLower = 'banners';

    protected array $providers = [RouteServiceProvider::class];

    public function register(): void
    {
        parent::register();

        $this->commands([\Modules\Banners\Console\Commands\PublishScheduledBanner::class]);

        $this->app->singleton(BannerAudienceProviderRegistry::class, function (): BannerAudienceProviderRegistry {
            $registry = new BannerAudienceProviderRegistry();
            $registry->register(new MemberBannerAudienceProvider());
            $registry->register(new CommitteeBannerAudienceProvider());
            return $registry;
        });

        $this->app->afterResolving(\Modules\Core\Services\PublicHomepageContentRegistry::class, function ($registry): void {
            $registry->register('banners', new \Modules\Banners\Services\PublicBannersHomepageProvider(app(\Modules\Banners\Services\BannerMediaService::class)));
        });

        $this->app->afterResolving(PermissionRegistry::class, function (PermissionRegistry $registry): void {
            $registry->registerProvider(new BannerPermissionProvider());
        });

        $this->app->afterResolving(ModuleDependencyRegistry::class, function (ModuleDependencyRegistry $registry): void {
            $registry->register('Banners', ['Core', 'Member']);
        });

        $this->app->afterResolving(NavigationRegistry::class, function (NavigationRegistry $registry): void {
            $registry->register('Banners', [
                [
                    'label' => 'Banners',
                    'route' => 'banners.management',
                    'permissions' => [
                        'banners.view',
                        'banners.create',
                        'banners.update',
                        'banners.publish',
                        'banners.delete',
                        'banners.schedule',
                        'banners.unpublish',
                        'banners.archive',
                        'banners.manage_categories',
                        'banners.manage_media',
                        'banners.manage_audiences',
                        'banners.reorder',
                        'banners.pin',
                        'banners.view_revisions',
                        'banners.restore_revision',
                        'banners.view_analytics',
                        'banners.manage_comments',
                    ],
                    'group' => 'Banners',
                    'group_order' => 35,
                    'icon' => '▤',
                ],
            ]);
        });
    }
}
