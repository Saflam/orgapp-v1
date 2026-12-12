<?php

namespace Modules\Articles\Services;

use InvalidArgumentException;
use Modules\Articles\Contracts\ArticleAudienceProvider;

class ArticleAudienceProviderRegistry
{
    /** @var array<string, ArticleAudienceProvider> */
    private array $providers = [];

    public function register(ArticleAudienceProvider $provider): void
    {
        $this->providers[$provider->providerKey()] = $provider;
    }

    public function get(string $key): ArticleAudienceProvider
    {
        return $this->providers[$key]
            ?? throw new InvalidArgumentException("Article audience provider [{$key}] is not registered.");
    }

    /** @return array<int, ArticleAudienceProvider> */
    public function providers(): array
    {
        return array_values($this->providers);
    }

    /** @return array<int, array{provider:string, types:array<int,string>}> */
    public function available(): array
    {
        return collect($this->providers)
            ->map(fn (ArticleAudienceProvider $provider): array => [
                'provider' => $provider->providerKey(),
                'types' => $provider->audienceTypes(),
            ])
            ->values()
            ->all();
    }
}
