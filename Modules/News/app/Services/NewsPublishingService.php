<?php

namespace Modules\News\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\News\Enums\NewsStatus;
use Modules\News\Models\News;
use Modules\News\Jobs\DispatchNewsPublicationNotifications;

class NewsPublishingService
{
    public function __construct(
        private readonly NewsAudienceService $audiences,
    ) {}

    public function publish(News $news, Organization $organization, int $actorUserId, ?CarbonInterface $publishedAt = null): News
    {
        return DB::transaction(function () use ($news, $organization, $actorUserId, $publishedAt): News {
            $locked = News::query()
                ->where('organization_id', $organization->id)
                ->lockForUpdate()
                ->findOrFail($news->id);

            if (! in_array($locked->status, [NewsStatus::DRAFT, NewsStatus::SCHEDULED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft or scheduled news can be published.',
                ]);
            }

            $at = $publishedAt ?? now('UTC');
            $this->completePublication($locked, $organization, $actorUserId, $at, 'published');

            return $locked->fresh(['categories', 'audiences']);
        });
    }

    /** Publish a due scheduled item exactly once; returns false if it is no longer due. */
    public function publishScheduled(News $news): bool
    {
        return DB::transaction(function () use ($news): bool {
            $locked = News::query()->lockForUpdate()->find($news->id);
            if (! $locked
                || $locked->status !== NewsStatus::SCHEDULED
                || ! $locked->scheduled_at
                || $locked->scheduled_at->greaterThan(now('UTC'))) {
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
        News $news,
        Organization $organization,
        int $actorUserId,
        CarbonInterface $publishedAt,
        string $revisionEvent,
    ): void {
        $at = Carbon::instance($publishedAt)->utc();
        $this->audiences->snapshot($news, $organization, $at);

        $news->forceFill([
            'status' => NewsStatus::PUBLISHED->value,
            'published_at' => $at,
            'scheduled_at' => null,
            'published_by' => $actorUserId,
        ])->save();

        $news->revisions()->create([
            'user_id' => $actorUserId,
            'event' => $revisionEvent,
            'snapshot' => $news->revisionPayload(),
        ]);

        if ($news->notification_enabled) {
            DispatchNewsPublicationNotifications::dispatch(
                $news->id,
                $organization->id,
                $at->format('Y-m-d H:i:s'),
            )->afterCommit();
        }
    }
}
