<?php

namespace Modules\Articles\Tests\Feature;

use Modules\Core\Services\ModuleDependencyRegistry;
use Modules\Core\Services\PermissionRegistry;
use Modules\Articles\Providers\ArticlePermissionProvider;
use Modules\Articles\Providers\MemberArticleAudienceProvider;
use Modules\Articles\Services\ArticleAudienceProviderRegistry;
use Tests\TestCase;

class ArticleModuleProviderRegistrationTest extends TestCase
{
    public function test_article_permission_provider_is_registered(): void
    {
        $providers = app(PermissionRegistry::class)->providers();

        $this->assertTrue(collect($providers)->contains(
            fn ($provider) => $provider instanceof ArticlePermissionProvider
        ));
    }

    public function test_article_declares_core_and_member_dependencies(): void
    {
        $this->assertSame(
            ['Core', 'Member'],
            app(ModuleDependencyRegistry::class)->dependencies('Articles'),
        );
    }

    public function test_member_audience_provider_is_registered(): void
    {
        $provider = app(ArticleAudienceProviderRegistry::class)->get('member');

        $this->assertInstanceOf(MemberArticleAudienceProvider::class, $provider);
        $this->assertSame(['all_members', 'unit'], $provider->audienceTypes());
    }

    public function test_article_permissions_are_individually_defined(): void
    {
        $codes = collect((new ArticlePermissionProvider())->permissions())->pluck('code')->all();

        $this->assertContains('articles.create', $codes);
        $this->assertContains('articles.publish', $codes);
        $this->assertContains('articles.manage_audiences', $codes);
        $this->assertContains('articles.manage_categories', $codes);
    }
}
