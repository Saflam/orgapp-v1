<?php

namespace Modules\Banners\Services;

use Illuminate\Support\Facades\DB;
use Modules\Banners\Enums\BannerStatus;
use Modules\Banners\Enums\BannerVisibility;
use Modules\Banners\Models\Banner;
use Modules\Core\Contracts\PublicHomepageContentProvider;
use Modules\Core\Models\Organization;

class PublicBannersHomepageProvider implements PublicHomepageContentProvider
{
    public function __construct(private readonly BannerMediaService $media) {}

    public function provide(Organization $organization): ?array
    {
        $enabled = DB::table('organization_modules')
            ->where('organization_id', $organization->id)
            ->where('module', 'Banners')
            ->where('is_enabled', true)
            ->exists();

        if (! $enabled) {
            return null;
        }

        $items = Banner::query()
            ->where('organization_id', $organization->id)
            ->where('status', BannerStatus::PUBLISHED->value)
            ->where('visibility', BannerVisibility::PUBLIC->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->with('media')
            ->orderByDesc('is_pinned')
            ->orderBy('display_order')
            ->orderByDesc('published_at')
            ->limit(10)
            ->get()
            ->map(function (Banner $banner): array {
                $image = $this->media->mediaPayload($banner, $banner->getFirstMedia(BannerMediaService::FEATURED_COLLECTION));

                return [
                    'id' => $banner->id,
                    'title' => $banner->title,
                    'description' => $banner->summary,
                    'image_url' => $image['url'] ?? null,
                    'link_url' => $banner->link_url,
                    'link_type' => $banner->link_type,
                ];
            })->filter(fn (array $banner): bool => filled($banner['image_url']))->values()->all();

        if ($items === []) {
            return null;
        }

        return ['title' => 'Featured', 'area' => 'sidebar', 'layout' => 'image-slider', 'position' => 10, 'anchor' => 'featured', 'nav_label' => null, 'items' => $items];
    }
}
