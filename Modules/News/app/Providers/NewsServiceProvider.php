<?php

namespace Modules\News\Providers;

use Modules\Core\Services\ModuleDependencyRegistry;
use Modules\Core\Services\NavigationRegistry;
use Modules\Core\Services\PermissionRegistry;
use Modules\News\Services\NewsAudienceProviderRegistry;
use Nwidart\Modules\Support\ModuleServiceProvider;

class NewsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'News';
    protected string $nameLower = 'news';

    protected array $providers = [RouteServiceProvider::class];

    public function register(): void
    {
        parent::register();

        $this->commands([\Modules\News\Console\Commands\PublishScheduledNews::class]);

        $this->app->singleton(NewsAudienceProviderRegistry::class, function (): NewsAudienceProviderRegistry {
            $registry = new NewsAudienceProviderRegistry();
            $registry->register(new MemberNewsAudienceProvider());
            $registry->register(new CommitteeNewsAudienceProvider());
            return $registry;
        });

        $this->app->afterResolving(\Modules\Core\Services\PublicHomepageContentRegistry::class, function ($registry): void {
            $registry->register('news', new \Modules\News\Services\PublicNewsHomepageProvider(app(\Modules\News\Services\NewsMediaService::class)));
        });

        $this->app->afterResolving(PermissionRegistry::class, function (PermissionRegistry $registry): void {
            $registry->registerProvider(new NewsPermissionProvider());
        });

        $this->app->afterResolving(ModuleDependencyRegistry::class, function (ModuleDependencyRegistry $registry): void {
            $registry->register('News', ['Core', 'Member']);
        });

        $this->app->afterResolving(NavigationRegistry::class, function (NavigationRegistry $registry): void {
            $registry->register('News', [
                [
                    'label' => 'News',
                    'route' => 'news.management',
                    'permissions' => [
                        'news.view',
                        'news.create',
                        'news.update',
                        'news.publish',
                        'news.delete',
                        'news.schedule',
                        'news.unpublish',
                        'news.archive',
                        'news.manage_categories',
                        'news.manage_media',
                        'news.manage_audiences',
                        'news.reorder',
                        'news.pin',
                        'news.view_revisions',
                        'news.restore_revision',
                        'news.view_analytics',
                        'news.manage_comments',
                    ],
                    'group' => 'News',
                    'group_order' => 35,
                    'icon' => '▤',
                ],
            ]);
        });
    }
}
