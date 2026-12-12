<?php

namespace Modules\Banners\Tests\Feature;

use Modules\Core\Services\ModuleDependencyRegistry;
use Modules\Core\Services\PermissionRegistry;
use Modules\Banners\Providers\BannerPermissionProvider;
use Modules\Banners\Providers\MemberBannerAudienceProvider;
use Modules\Banners\Services\BannerAudienceProviderRegistry;
use Tests\TestCase;

class BannersModuleProviderRegistrationTest extends TestCase
{
    public function test_banners_permission_provider_is_registered(): void
    {
        $providers = app(PermissionRegistry::class)->providers();

        $this->assertTrue(collect($providers)->contains(
            fn ($provider) => $provider instanceof BannerPermissionProvider
        ));
    }

    public function test_banners_declares_core_and_member_dependencies(): void
    {
        $this->assertSame(
            ['Core', 'Member'],
            app(ModuleDependencyRegistry::class)->dependencies('Banners'),
        );
    }

    public function test_member_audience_provider_is_registered(): void
    {
        $provider = app(BannerAudienceProviderRegistry::class)->get('member');

        $this->assertInstanceOf(MemberBannerAudienceProvider::class, $provider);
        $this->assertSame(['all_members', 'unit'], $provider->audienceTypes());
    }

    public function test_banners_permissions_are_individually_defined(): void
    {
        $codes = collect((new BannerPermissionProvider())->permissions())->pluck('code')->all();

        $this->assertContains('banners.create', $codes);
        $this->assertContains('banners.publish', $codes);
        $this->assertContains('banners.manage_audiences', $codes);
        $this->assertContains('banners.manage_categories', $codes);
    }
}
