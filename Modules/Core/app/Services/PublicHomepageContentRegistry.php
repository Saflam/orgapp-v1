<?php

namespace Modules\Core\Services;

use Modules\Core\Contracts\PublicHomepageContentProvider;
use Modules\Core\Models\Organization;

class PublicHomepageContentRegistry
{
    /** @var array<string, PublicHomepageContentProvider> */
    private array $providers = [];

    public function register(string $key, PublicHomepageContentProvider $provider): void
    {
        $this->providers[$key] = $provider;
    }

    /** @return array<string, array<string, mixed>> */
    public function sections(Organization $organization): array
    {
        $sections = [];

        foreach ($this->providers as $key => $provider) {
            $section = $provider->provide($organization);
            if ($section !== null && $section !== []) {
                $sections[$key] = $section;
            }
        }

        uasort($sections, static fn (array $left, array $right): int => ((int) ($left['position'] ?? 100)) <=> ((int) ($right['position'] ?? 100)));

        return $sections;
    }
}
