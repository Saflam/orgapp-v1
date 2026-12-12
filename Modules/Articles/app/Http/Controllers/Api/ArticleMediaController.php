<?php

namespace Modules\Articles\Http\Controllers\Api;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Articles\Enums\ArticleStatus;
use Modules\Articles\Http\Requests\StoreArticleImagesRequest;
use Modules\Articles\Models\Article;
use Modules\Articles\Services\ArticleAudienceService;
use Modules\Articles\Services\ArticleMediaService;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ArticleMediaController
{
    public function __construct(
        private readonly CurrentOrganization $currentOrganization,
        private readonly ArticleAudienceService $audiences,
        private readonly ArticleMediaService $media,
    ) {}

    public function storeFeatured(StoreArticleImagesRequest $request, Article $article): JsonResponse
    {
        $this->ensureOrganizationArticle($article);
        $stored = $this->media->storeFeatured($article, $request->file('image'));
        $this->recordMediaRevision($article, $request, 'featured_image_updated');

        return response()->json([
            'message' => 'Featured image uploaded.',
            'media' => $this->media->mediaPayload($article, $stored),
        ], 201);
    }

    public function storeInline(StoreArticleImagesRequest $request, Article $article): JsonResponse
    {
        $this->ensureOrganizationArticle($article);
        $stored = $this->media->storeInline($article, $request->file('images'));
        $this->recordMediaRevision($article, $request, 'inline_images_added');

        return response()->json([
            'message' => 'Inline images uploaded.',
            'media' => collect($stored)
                ->map(fn (Media $item): array => $this->media->mediaPayload($article, $item))
                ->values(),
        ], 201);
    }

    public function destroy(Request $request, Article $article, int $media): JsonResponse
    {
        $this->ensureOrganizationArticle($article);
        $this->media->remove($article, $media);
        $this->recordMediaRevision($article, $request, 'media_removed');

        return response()->json([], 204);
    }

    /**
     * Public route, but every request is checked against the article's current
     * publication state and its publication-time audience snapshot.
     */
    public function show(Request $request, Article $article, int $media): mixed
    {
        $this->ensureOrganizationArticle($article);

        abort_unless(
            $article->status === ArticleStatus::PUBLISHED
            && $article->published_at !== null
            && $article->published_at->lte(now())
            && $this->audiences->canView($article, $request->user()?->id),
            404,
        );

        $file = $article->media()
            ->whereKey($media)
            ->whereIn('collection_name', [
                ArticleMediaService::FEATURED_COLLECTION,
                ArticleMediaService::INLINE_COLLECTION,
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

    private function recordMediaRevision(Article $article, Request $request, string $event): void
    {
        $article->revisions()->create([
            'user_id' => $request->user()->id,
            'event' => $event,
            'snapshot' => [
                ...$article->revisionPayload(),
                'media' => $this->media->payload($article),
            ],
        ]);
    }

    private function ensureOrganizationArticle(Article $article): void
    {
        $organization = $this->currentOrganization->get();
        abort_unless((int) $article->organization_id === (int) $organization->id, 404);
    }
}
