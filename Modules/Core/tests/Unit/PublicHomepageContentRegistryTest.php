<?php

namespace Modules\Core\Tests\Unit;

use Modules\Core\Contracts\PublicHomepageContentProvider;
use Modules\Core\Models\Organization;
use Modules\Core\Services\PublicHomepageContentRegistry;
use Tests\TestCase;

class PublicHomepageContentRegistryTest extends TestCase
{
    public function test_it_returns_registered_sections_in_position_order_and_ignores_empty_providers(): void
    {
        $registry = new PublicHomepageContentRegistry();
        $organization = new Organization();

        $registry->register('later', new class implements PublicHomepageContentProvider {
            public function provide(Organization $organization): ?array
            {
                return ['title' => 'Later', 'position' => 30, 'items' => [1]];
            }
        });
        $registry->register('unavailable', new class implements PublicHomepageContentProvider {
            public function provide(Organization $organization): ?array
            {
                return null;
            }
        });
        $registry->register('earlier', new class implements PublicHomepageContentProvider {
            public function provide(Organization $organization): ?array
            {
                return ['title' => 'Earlier', 'position' => 10, 'items' => [2]];
            }
        });

        $sections = $registry->sections($organization);

        $this->assertSame(['earlier', 'later'], array_keys($sections));
        $this->assertSame('Earlier', $sections['earlier']['title']);
        $this->assertSame('Later', $sections['later']['title']);
    }
}
