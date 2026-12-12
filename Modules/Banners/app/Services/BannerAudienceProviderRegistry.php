<?php

namespace Modules\Banners\Services;

use InvalidArgumentException;
use Modules\Banners\Contracts\BannerAudienceProvider;

class BannerAudienceProviderRegistry
{
    /** @var array<string, BannerAudienceProvider> */
    private array $providers = [];

    public function register(BannerAudienceProvider $provider): void
    {
        $this->providers[$provider->providerKey()] = $provider;
    }

    public function get(string $key): BannerAudienceProvider
    {
        return $this->providers[$key]
            ?? throw new InvalidArgumentException("Banner audience provider [{$key}] is not registered.");
    }

    /** @return array<int, BannerAudienceProvider> */
    public function providers(): array
    {
        return array_values($this->providers);
    }

    /** @return array<int, array{provider:string, types:array<int,string>}> */
    public function available(): array
    {
        return collect($this->providers)
            ->map(fn (BannerAudienceProvider $provider): array => [
                'provider' => $provider->providerKey(),
                'types' => $provider->audienceTypes(),
            ])
            ->values()
            ->all();
    }
}
