<?php

namespace Modules\News\Services;

use InvalidArgumentException;
use Modules\News\Contracts\NewsAudienceProvider;

class NewsAudienceProviderRegistry
{
    /** @var array<string, NewsAudienceProvider> */
    private array $providers = [];

    public function register(NewsAudienceProvider $provider): void
    {
        $this->providers[$provider->providerKey()] = $provider;
    }

    public function get(string $key): NewsAudienceProvider
    {
        return $this->providers[$key]
            ?? throw new InvalidArgumentException("News audience provider [{$key}] is not registered.");
    }

    /** @return array<int, NewsAudienceProvider> */
    public function providers(): array
    {
        return array_values($this->providers);
    }

    /** @return array<int, array{provider:string, types:array<int,string>}> */
    public function available(): array
    {
        return collect($this->providers)
            ->map(fn (NewsAudienceProvider $provider): array => [
                'provider' => $provider->providerKey(),
                'types' => $provider->audienceTypes(),
            ])
            ->values()
            ->all();
    }
}
