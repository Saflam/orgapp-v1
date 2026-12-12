<?php

namespace Modules\News\Tests\Feature;

use Modules\Core\Services\ModuleDependencyRegistry;
use Modules\Core\Services\PermissionRegistry;
use Modules\News\Providers\NewsPermissionProvider;
use Modules\News\Providers\MemberNewsAudienceProvider;
use Modules\News\Services\NewsAudienceProviderRegistry;
use Tests\TestCase;

class NewsModuleProviderRegistrationTest extends TestCase
{
    public function test_news_permission_provider_is_registered(): void
    {
        $providers = app(PermissionRegistry::class)->providers();

        $this->assertTrue(collect($providers)->contains(
            fn ($provider) => $provider instanceof NewsPermissionProvider
        ));
    }

    public function test_news_declares_core_and_member_dependencies(): void
    {
        $this->assertSame(
            ['Core', 'Member'],
            app(ModuleDependencyRegistry::class)->dependencies('News'),
        );
    }

    public function test_member_audience_provider_is_registered(): void
    {
        $provider = app(NewsAudienceProviderRegistry::class)->get('member');

        $this->assertInstanceOf(MemberNewsAudienceProvider::class, $provider);
        $this->assertSame(['all_members', 'unit'], $provider->audienceTypes());
    }

    public function test_news_permissions_are_individually_defined(): void
    {
        $codes = collect((new NewsPermissionProvider())->permissions())->pluck('code')->all();

        $this->assertContains('news.create', $codes);
        $this->assertContains('news.publish', $codes);
        $this->assertContains('news.manage_audiences', $codes);
        $this->assertContains('news.manage_categories', $codes);
    }
}
