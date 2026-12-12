<?php

namespace Modules\Banners\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Banners\Models\Banner;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class BannerMediaService
{
    public const FEATURED_COLLECTION = 'banner-featured';

    public function storeFeatured(Banner $banner, UploadedFile $image): Media
    {
        return $banner->addMedia($image)->toMediaCollection(self::FEATURED_COLLECTION);
    }

    public function remove(Banner $banner, int $mediaId): void
    {
        $media = $banner->media()
            ->whereKey($mediaId)
            ->where('collection_name', self::FEATURED_COLLECTION)
            ->first();

        if (! $media) {
            throw (new ModelNotFoundException())->setModel(Media::class, [$mediaId]);
        }

        $media->delete();
    }

    /** @return array<string, mixed> */
    public function payload(Banner $banner): array
    {
        return [
            'featured_image' => $this->mediaPayload($banner, $banner->getFirstMedia(self::FEATURED_COLLECTION)),
        ];
    }

    /** @return array<string, mixed>|null */
    public function mediaPayload(Banner $banner, ?Media $media): ?array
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
            'url' => route('api.banners.public.media.show', [
                'banner' => $banner->getKey(),
                'media' => $media->getKey(),
            ]),
        ];
    }
}
