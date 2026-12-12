<?php

namespace Modules\Banners\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Banners\Enums\BannerStatus;
use Modules\Banners\Models\Banner;
use Modules\Banners\Jobs\DispatchBannerPublicationNotifications;

class BannerPublishingService
{
    public function __construct(
        private readonly BannerAudienceService $audiences,
    ) {}

    public function publish(Banner $banner, Organization $organization, int $actorUserId, ?CarbonInterface $publishedAt = null): Banner
    {
        return DB::transaction(function () use ($banner, $organization, $actorUserId, $publishedAt): Banner {
            $locked = Banner::query()
                ->where('organization_id', $organization->id)
                ->lockForUpdate()
                ->findOrFail($banner->id);

            if (! in_array($locked->status, [BannerStatus::DRAFT, BannerStatus::SCHEDULED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft or scheduled banner can be published.',
                ]);
            }

            if (! $locked->getFirstMedia(BannerMediaService::FEATURED_COLLECTION)) {
                throw ValidationException::withMessages(['image' => 'Upload a banner image before publishing.']);
            }

            $at = $publishedAt ?? now('UTC');
            $this->completePublication($locked, $organization, $actorUserId, $at, 'published');

            return $locked->fresh(['categories', 'audiences']);
        });
    }

    /** Publish a due scheduled item exactly once; returns false if it is no longer due. */
    public function publishScheduled(Banner $banner): bool
    {
        return DB::transaction(function () use ($banner): bool {
            $locked = Banner::query()->lockForUpdate()->find($banner->id);
            if (! $locked
                || $locked->status !== BannerStatus::SCHEDULED
                || ! $locked->scheduled_at
                || $locked->scheduled_at->greaterThan(now('UTC'))) {
                return false;
            }

            if (! $locked->getFirstMedia(BannerMediaService::FEATURED_COLLECTION)) {
                // Keep the scheduled record intact so an administrator can restore its image.
                return false;
            }

            $organization = $locked->organization;
            if (! $organization) {
                return false;
            }

            // The author is the recorded publisher for automated publication;
            // no synthetic user or additional database column is required.
            $this->completePublication(
                $locked,
                $organization,
                (int) $locked->author_id,
                now('UTC'),
                'scheduled_published',
            );

            return true;
        });
    }

    private function completePublication(
        Banner $banner,
        Organization $organization,
        int $actorUserId,
        CarbonInterface $publishedAt,
        string $revisionEvent,
    ): void {
        $at = Carbon::instance($publishedAt)->utc();
        $this->audiences->snapshot($banner, $organization, $at);

        $banner->forceFill([
            'status' => BannerStatus::PUBLISHED->value,
            'published_at' => $at,
            'scheduled_at' => null,
            'published_by' => $actorUserId,
        ])->save();

        $banner->revisions()->create([
            'user_id' => $actorUserId,
            'event' => $revisionEvent,
            'snapshot' => $banner->revisionPayload(),
        ]);

        if ($banner->notification_enabled) {
            DispatchBannerPublicationNotifications::dispatch(
                $banner->id,
                $organization->id,
                $at->format('Y-m-d H:i:s'),
            )->afterCommit();
        }
    }
}
