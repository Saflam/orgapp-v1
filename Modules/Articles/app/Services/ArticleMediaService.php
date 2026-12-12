<?php

namespace Modules\Articles\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Articles\Models\Article;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ArticleMediaService
{
    public const FEATURED_COLLECTION = 'articles-featured';
    public const INLINE_COLLECTION = 'articles-inline';

    private const MAX_INLINE_IMAGES_PER_ARTICLE = 30;

    public function storeFeatured(Article $article, UploadedFile $image): Media
    {
        return $article->addMedia($image)
            ->toMediaCollection(self::FEATURED_COLLECTION);
    }

    /** @param array<int, UploadedFile> $images
     *  @return array<int, Media>
     */
    public function storeInline(Article $article, array $images): array
    {
        $currentCount = $article->getMedia(self::INLINE_COLLECTION)->count();

        if ($currentCount + count($images) > self::MAX_INLINE_IMAGES_PER_ARTICLE) {
            throw ValidationException::withMessages([
                'images' => 'An article can contain no more than 30 inline images.',
            ]);
        }

        $stored = [];

        try {
            foreach ($images as $image) {
                $stored[] = $article->addMedia($image)
                    ->toMediaCollection(self::INLINE_COLLECTION);
            }
        } catch (Throwable $exception) {
            foreach ($stored as $media) {
                $media->delete();
            }

            throw $exception;
        }

        return $stored;
    }

    public function remove(Article $article, int $mediaId): void
    {
        $media = $article->media()
            ->whereKey($mediaId)
            ->whereIn('collection_name', [
                self::FEATURED_COLLECTION,
                self::INLINE_COLLECTION,
            ])
            ->first();

        if (! $media) {
            throw (new ModelNotFoundException())->setModel(Media::class, [$mediaId]);
        }

        $media->delete();
    }

    /** @return array<string, mixed> */
    public function payload(Article $article): array
    {
        return [
            'featured_image' => $this->mediaPayload(
                $article,
                $article->getFirstMedia(self::FEATURED_COLLECTION),
            ),
            'inline_images' => $article->getMedia(self::INLINE_COLLECTION)
                ->map(fn (Media $media): array => $this->mediaPayload($article, $media))
                ->values()
                ->all(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function mediaPayload(Article $article, ?Media $media): ?array
    {
        if (! $media) {
            return null;
        }

        return [
            'id' => $media->getKey(),
            'collection' => $media->collection_name,
            'name' => $media->name,
            'file_name' => $media->file_name,
            'mime_type' => $media->mime_type,
            'size' => $media->size,
            'url' => route('api.articles.public.media.show', [
                'article' => $article->getKey(),
                'media' => $media->getKey(),
            ]),
        ];
    }
}
