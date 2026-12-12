<?php

namespace Modules\News\Http\Controllers\Api;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\News\Enums\NewsStatus;
use Modules\News\Http\Requests\StoreNewsImagesRequest;
use Modules\News\Models\News;
use Modules\News\Services\NewsAudienceService;
use Modules\News\Services\NewsMediaService;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class NewsMediaController
{
    public function __construct(
        private readonly CurrentOrganization $currentOrganization,
        private readonly NewsAudienceService $audiences,
        private readonly NewsMediaService $media,
    ) {}

    public function storeFeatured(StoreNewsImagesRequest $request, News $news): JsonResponse
    {
        $this->ensureOrganizationNews($news);
        $stored = $this->media->storeFeatured($news, $request->file('image'));
        $this->recordMediaRevision($news, $request, 'featured_image_updated');

        return response()->json([
            'message' => 'Featured image uploaded.',
            'media' => $this->media->mediaPayload($news, $stored),
        ], 201);
    }

    public function storeInline(StoreNewsImagesRequest $request, News $news): JsonResponse
    {
        $this->ensureOrganizationNews($news);
        $stored = $this->media->storeInline($news, $request->file('images'));
        $this->recordMediaRevision($news, $request, 'inline_images_added');

        return response()->json([
            'message' => 'Inline images uploaded.',
            'media' => collect($stored)
                ->map(fn (Media $item): array => $this->media->mediaPayload($news, $item))
                ->values(),
        ], 201);
    }

    public function destroy(Request $request, News $news, int $media): JsonResponse
    {
        $this->ensureOrganizationNews($news);
        $this->media->remove($news, $media);
        $this->recordMediaRevision($news, $request, 'media_removed');

        return response()->json([], 204);
    }

    /**
     * Public route, but every request is checked against the article's current
     * publication state and its publication-time audience snapshot.
     */
    public function show(Request $request, News $news, int $media): mixed
    {
        $this->ensureOrganizationNews($news);

        abort_unless(
            $news->status === NewsStatus::PUBLISHED
            && $news->published_at !== null
            && $news->published_at->lte(now())
            && $this->audiences->canView($news, $request->user()?->id),
            404,
        );

        $file = $news->media()
            ->whereKey($media)
            ->whereIn('collection_name', [
                NewsMediaService::FEATURED_COLLECTION,
                NewsMediaService::INLINE_COLLECTION,
            ])
            ->firstOrFail();

        abort_unless(in_array($file->mime_type, [
            'image/jpeg', 'image/png', 'image/webp',
        ], true), 404);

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

    private function recordMediaRevision(News $news, Request $request, string $event): void
    {
        $news->revisions()->create([
            'user_id' => $request->user()->id,
            'event' => $event,
            'snapshot' => [
                ...$news->revisionPayload(),
                'media' => $this->media->payload($news),
            ],
        ]);
    }

    private function ensureOrganizationNews(News $news): void
    {
        $organization = $this->currentOrganization->get();
        abort_unless((int) $news->organization_id === (int) $organization->id, 404);
    }
}
