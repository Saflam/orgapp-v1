<?php

namespace Modules\Articles\Providers;

use Modules\Core\Services\ModuleDependencyRegistry;
use Modules\Core\Services\NavigationRegistry;
use Modules\Core\Services\PermissionRegistry;
use Modules\Articles\Services\ArticleAudienceProviderRegistry;
use Nwidart\Modules\Support\ModuleServiceProvider;

class ArticleServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Articles';
    protected string $nameLower = 'articles';

    protected array $providers = [RouteServiceProvider::class];

    public function register(): void
    {
        parent::register();

        $this->commands([\Modules\Articles\Console\Commands\PublishScheduledArticle::class]);

        $this->app->singleton(ArticleAudienceProviderRegistry::class, function (): ArticleAudienceProviderRegistry {
            $registry = new ArticleAudienceProviderRegistry();
            $registry->register(new MemberArticleAudienceProvider());
            $registry->register(new CommitteeArticleAudienceProvider());
            return $registry;
        });

        $this->app->afterResolving(\Modules\Core\Services\PublicHomepageContentRegistry::class, function ($registry): void {
            $registry->register('articles', new \Modules\Articles\Services\PublicArticlesHomepageProvider(app(\Modules\Articles\Services\ArticleMediaService::class)));
        });

        $this->app->afterResolving(PermissionRegistry::class, function (PermissionRegistry $registry): void {
            $registry->registerProvider(new ArticlePermissionProvider());
        });

        $this->app->afterResolving(ModuleDependencyRegistry::class, function (ModuleDependencyRegistry $registry): void {
            $registry->register('Articles', ['Core', 'Member']);
        });

        $this->app->afterResolving(NavigationRegistry::class, function (NavigationRegistry $registry): void {
            $registry->register('Articles', [
                [
                    'label' => 'Articles',
                    'route' => 'articles.management',
                    'permissions' => [
                        'articles.view',
                        'articles.create',
                        'articles.update',
                        'articles.publish',
                        'articles.delete',
                        'articles.schedule',
                        'articles.unpublish',
                        'articles.archive',
                        'articles.manage_categories',
                        'articles.manage_media',
                        'articles.manage_audiences',
                        'articles.reorder',
                        'articles.pin',
                        'articles.view_revisions',
                        'articles.restore_revision',
                        'articles.view_analytics',
                        'articles.manage_comments',
                    ],
                    'group' => 'Articles',
                    'group_order' => 35,
                    'icon' => '▤',
                ],
            ]);
        });
    }
}
