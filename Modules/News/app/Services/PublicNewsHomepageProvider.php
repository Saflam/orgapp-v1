<?php

namespace Modules\News\Services;

use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\PublicHomepageContentProvider;
use Modules\Core\Models\Organization;
use Modules\News\Enums\NewsStatus;
use Modules\News\Enums\NewsVisibility;
use Modules\News\Models\News;

class PublicNewsHomepageProvider implements PublicHomepageContentProvider
{
    public function __construct(private readonly NewsMediaService $media) {}

    public function provide(Organization $organization): ?array
    {
        $enabled = DB::table('organization_modules')
            ->where('organization_id', $organization->id)
            ->where('module', 'News')
            ->where('is_enabled', true)
            ->exists();

        if (! $enabled) {
            return null;
        }

        $query = News::query()
            ->where('organization_id', $organization->id)
            ->where('status', NewsStatus::PUBLISHED->value)
            ->where('visibility', NewsVisibility::PUBLIC->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->with('media')
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at');

        $hasMore = (clone $query)->skip(10)->take(1)->exists();

        $items = $query->limit(10)->get()->map(function (News $news): array {
            $image = $this->media->mediaPayload($news, $news->getFirstMedia(NewsMediaService::FEATURED_COLLECTION));

            return [
                'id' => $news->id,
                'title' => $news->title,
                'description' => $news->summary,
                'image_url' => $image['url'] ?? null,
                'published_at' => $news->published_at?->toISOString(),
                'is_pinned' => (bool) $news->is_pinned,
            ];
        })->values()->all();

        if ($items === []) {
            return null;
        }

        return [
            'title' => 'Latest News',
            'area' => 'main',
            'layout' => 'feed-list',
            'position' => 20,
            'anchor' => 'latest-news',
            'nav_label' => 'News',
            'items' => $items,
            'has_more' => $hasMore,
            'more_url' => url('/api/v1/news?per_page=10&page=2'),
        ];
    }
}
