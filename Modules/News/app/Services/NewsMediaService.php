<?php

namespace Modules\News\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\News\Models\News;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class NewsMediaService
{
    public const FEATURED_COLLECTION = 'news-featured';
    public const INLINE_COLLECTION = 'news-inline';

    private const MAX_INLINE_IMAGES_PER_NEWS_ITEM = 30;

    public function storeFeatured(News $news, UploadedFile $image): Media
    {
        return $news->addMedia($image)
            ->toMediaCollection(self::FEATURED_COLLECTION);
    }

    /** @param array<int, UploadedFile> $images
     *  @return array<int, Media>
     */
    public function storeInline(News $news, array $images): array
    {
        $currentCount = $news->getMedia(self::INLINE_COLLECTION)->count();

        if ($currentCount + count($images) > self::MAX_INLINE_IMAGES_PER_NEWS_ITEM) {
            throw ValidationException::withMessages([
                'images' => 'A news item can contain no more than 30 inline images.',
            ]);
        }

        $stored = [];

        try {
            foreach ($images as $image) {
                $stored[] = $news->addMedia($image)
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

    public function remove(News $news, int $mediaId): void
    {
        $media = $news->media()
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
    public function payload(News $news): array
    {
        return [
            'featured_image' => $this->mediaPayload(
                $news,
                $news->getFirstMedia(self::FEATURED_COLLECTION),
            ),
            'inline_images' => $news->getMedia(self::INLINE_COLLECTION)
                ->map(fn (Media $media): array => $this->mediaPayload($news, $media))
                ->values()
                ->all(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function mediaPayload(News $news, ?Media $media): ?array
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
            'url' => route('api.news.public.media.show', [
                'news' => $news->getKey(),
                'media' => $media->getKey(),
            ]),
        ];
    }
}
