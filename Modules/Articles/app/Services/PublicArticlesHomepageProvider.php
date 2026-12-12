<?php

namespace Modules\Articles\Services;

use Illuminate\Support\Facades\DB;
use Modules\Articles\Enums\ArticleStatus;
use Modules\Articles\Enums\ArticleVisibility;
use Modules\Articles\Models\Article;
use Modules\Core\Contracts\PublicHomepageContentProvider;
use Modules\Core\Models\Organization;

class PublicArticlesHomepageProvider implements PublicHomepageContentProvider
{
    public function __construct(private readonly ArticleMediaService $media) {}

    public function provide(Organization $organization): ?array
    {
        $enabled = DB::table('organization_modules')
            ->where('organization_id', $organization->id)
            ->where('module', 'Articles')
            ->where('is_enabled', true)
            ->exists();

        if (! $enabled) {
            return null;
        }

        $items = Article::query()
            ->where('organization_id', $organization->id)
            ->where('status', ArticleStatus::PUBLISHED->value)
            ->where('visibility', ArticleVisibility::PUBLIC->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->with('media')
            ->orderByDesc('published_at')
            ->limit(20)
            ->get()
            ->map(function (Article $article): array {
                $image = $this->media->mediaPayload($article, $article->getFirstMedia(ArticleMediaService::FEATURED_COLLECTION));

                return [
                    'id' => $article->id,
                    'title' => $article->title_english ?: $article->title,
                    'image_url' => $image['url'] ?? null,
                    'published_at' => $article->published_at?->toISOString(),
                ];
            })->values()->all();

        if ($items === []) {
            return null;
        }

        return ['title' => 'Articles', 'area' => 'main', 'layout' => 'card-grid', 'position' => 30, 'anchor' => 'articles', 'nav_label' => 'Articles', 'items' => $items];
    }
}
