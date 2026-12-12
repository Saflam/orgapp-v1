<?php

namespace Modules\Banners\Http\Controllers\Api;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Banners\Enums\BannerStatus;
use Modules\Banners\Http\Requests\StoreBannerImagesRequest;
use Modules\Banners\Models\Banner;
use Modules\Banners\Services\BannerAudienceService;
use Modules\Banners\Services\BannerMediaService;

class BannerMediaController
{
    public function __construct(
        private readonly CurrentOrganization $currentOrganization,
        private readonly BannerAudienceService $audiences,
        private readonly BannerMediaService $media,
    ) {}

    public function storeFeatured(StoreBannerImagesRequest $request, Banner $banner): JsonResponse
    {
        $this->ensureOrganizationBanner($banner);
        $stored = $this->media->storeFeatured($banner, $request->file('image'));
        $this->recordMediaRevision($banner, $request, 'featured_image_updated');

        return response()->json([
            'message' => 'Banner image uploaded.',
            'media' => $this->media->mediaPayload($banner, $stored),
        ], 201);
    }

    public function destroy(Request $request, Banner $banner, int $media): JsonResponse
    {
        $this->ensureOrganizationBanner($banner);
        abort_if(
            in_array($banner->status, [BannerStatus::PUBLISHED, BannerStatus::SCHEDULED], true),
            409,
            'Unpublish the banner or cancel its schedule before removing its image.',
        );
        $this->media->remove($banner, $media);
        $this->recordMediaRevision($banner, $request, 'featured_image_removed');

        return response()->json([], 204);
    }

    public function show(Request $request, Banner $banner, int $media): mixed
    {
        $this->ensureOrganizationBanner($banner);

        abort_unless(
            $banner->status === BannerStatus::PUBLISHED
            && $banner->published_at !== null
            && $banner->published_at->lte(now())
            && $this->audiences->canView($banner, $request->user()?->id),
            404,
        );

        $file = $banner->media()
            ->whereKey($media)
            ->where('collection_name', BannerMediaService::FEATURED_COLLECTION)
            ->firstOrFail();

        abort_unless(in_array($file->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        $disk = Storage::disk($file->disk);
        $path = $file->getPathRelativeToRoot();
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $file->file_name, [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Cross-Origin-Resource-Policy' => 'same-site',
        ], 'inline');
    }

    private function recordMediaRevision(Banner $banner, Request $request, string $event): void
    {
        $banner->revisions()->create([
            'user_id' => $request->user()->id,
            'event' => $event,
            'snapshot' => [
                ...$banner->revisionPayload(),
                'media' => $this->media->payload($banner),
            ],
        ]);
    }

    private function ensureOrganizationBanner(Banner $banner): void
    {
        $organization = $this->currentOrganization->get();
        abort_unless((int) $banner->organization_id === (int) $organization->id, 404);
    }
}
