<?php

namespace Modules\Banners\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Banners\Enums\BannerStatus;
use Modules\Banners\Models\Banner;
use Throwable;

class BannerSchedulingService
{
    /**
     * Accepts a local datetime from an HTML datetime-local input and stores its
     * corresponding UTC instant. The organization's timezone is read at the
     * time of scheduling; later timezone changes do not alter this instant.
     */
    public function schedule(Banner $banner, Organization $organization, string $localDateTime, int $actorUserId): Banner
    {
        $timezone = $organization->timezone ?: config('app.timezone', 'UTC');

        try {
            $local = Carbon::createFromFormat('!Y-m-d\\TH:i', $localDateTime, $timezone);
            if (! $local || $local->format('Y-m-d\\TH:i') !== $localDateTime) {
                throw new \InvalidArgumentException('Invalid local datetime.');
            }
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'scheduled_at' => 'Provide a valid local date and time in YYYY-MM-DDTHH:MM format.',
            ]);
        }

        $scheduledAtUtc = $local->copy()->utc();
        if ($scheduledAtUtc->lessThanOrEqualTo(now('UTC'))) {
            throw ValidationException::withMessages([
                'scheduled_at' => 'The scheduled publication time must be in the future.',
            ]);
        }

        return DB::transaction(function () use ($banner, $organization, $scheduledAtUtc, $actorUserId): Banner {
            $locked = Banner::query()
                ->where('organization_id', $organization->id)
                ->lockForUpdate()
                ->findOrFail($banner->id);

            if (! in_array($locked->status, [BannerStatus::DRAFT, BannerStatus::SCHEDULED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft or already scheduled banner can be scheduled.',
                ]);
            }

            if (! $locked->getFirstMedia(BannerMediaService::FEATURED_COLLECTION)) {
                throw ValidationException::withMessages(['image' => 'Upload a banner image before scheduling publication.']);
            }

            $before = $locked->revisionPayload();
            $locked->forceFill([
                'status' => BannerStatus::SCHEDULED->value,
                'scheduled_at' => $scheduledAtUtc,
                'published_at' => null,
                'published_by' => null,
                'last_edited_by' => $actorUserId,
            ])->save();

            $locked->revisions()->create([
                'user_id' => $actorUserId,
                'event' => 'scheduled',
                'snapshot' => ['before' => $before, 'after' => $locked->revisionPayload()],
            ]);

            return $locked->fresh(['categories', 'audiences']);
        });
    }

    public function cancel(Banner $banner, Organization $organization, int $actorUserId): Banner
    {
        return DB::transaction(function () use ($banner, $organization, $actorUserId): Banner {
            $locked = Banner::query()
                ->where('organization_id', $organization->id)
                ->lockForUpdate()
                ->findOrFail($banner->id);

            if ($locked->status !== BannerStatus::SCHEDULED) {
                throw ValidationException::withMessages([
                    'status' => 'Only scheduled banner can have its schedule cancelled.',
                ]);
            }

            $before = $locked->revisionPayload();
            $locked->forceFill([
                'status' => BannerStatus::DRAFT->value,
                'scheduled_at' => null,
                'last_edited_by' => $actorUserId,
            ])->save();

            $locked->revisions()->create([
                'user_id' => $actorUserId,
                'event' => 'schedule_cancelled',
                'snapshot' => ['before' => $before, 'after' => $locked->revisionPayload()],
            ]);

            return $locked->fresh(['categories', 'audiences']);
        });
    }
}
