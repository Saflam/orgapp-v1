<?php

namespace Modules\News\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Organization;
use Modules\Core\Services\NotificationService;
use Modules\News\Enums\NewsStatus;
use Modules\News\Models\News;

/**
 * Delivers a published News announcement to the users who can currently read it.
 * The Core notification service applies organization channel configuration,
 * user channel preferences, queue delivery and deduplication.
 */
class DispatchNewsPublicationNotifications implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 4;

    public array $backoff = [30, 120, 300];

    public int $timeout = 120;

    public function __construct(
        public readonly int $newsId,
        public readonly int $organizationId,
        public readonly string $publishedAt,
    ) {}

    public function handle(NotificationService $notifications): void
    {
        $news = News::query()
            ->where('organization_id', $this->organizationId)
            ->whereKey($this->newsId)
            ->where('status', NewsStatus::PUBLISHED->value)
            ->where('notification_enabled', true)
            ->where('published_at', $this->publishedAt)
            ->first();

        if ($news === null) {
            return;
        }

        $organization = Organization::query()->find($this->organizationId);
        if ($organization === null) {
            return;
        }

        [$recipients, $chunkColumn] = $this->recipientQuery($news);
        $recipients->chunkById(250, function ($rows) use ($notifications, $news, $organization): void {
            $users = User::query()
                ->whereIn('id', $rows->pluck('user_id')->map(static fn ($id): int => (int) $id))
                ->get();

            foreach ($users as $user) {
                $notifications->notifyOnce(
                    organization: $organization,
                    user: $user,
                    event: 'news.published',
                    title: mb_substr('New article: '.$news->title, 0, 255),
                    body: trim(strip_tags((string) $news->summary)) !== ''
                        ? trim(strip_tags((string) $news->summary))
                        : 'A new news article has been published.',
                    dedupeKey: 'news:'.$news->id.':publication:'.$news->published_at->utc()->format('YmdHis'),
                    data: [
                        'news_id' => $news->id,
                        'slug' => $news->slug,
                        'visibility' => $news->visibility?->value,
                        'published_at' => $news->published_at->utc()->toISOString(),
                    ],
                    sourceModule: 'News',
                    serviceCategory: 'marketing',
                );
            }
        }, $chunkColumn, 'recipient_id');
    }

    /**
     * Public news targets all active organization users. Restricted news uses
     * its publication-time audience snapshot, intersected with current active
     * organization access to match NewsAudienceService::canView().
     */
    private function recipientQuery(News $news): array
    {
        if ($news->visibility?->value === 'public') {
            return [
                DB::table('organization_memberships')
                    ->where('organization_id', $this->organizationId)
                    ->where('status', 'active')
                    ->selectRaw('id as recipient_id, user_id')
                    ->orderBy('id'),
                'id',
            ];
        }

        return [
            DB::table('news_audience_snapshots as snapshots')
                ->join('organization_memberships as memberships', 'memberships.user_id', '=', 'snapshots.user_id')
                ->where('snapshots.news_id', $news->id)
                ->where('memberships.organization_id', $this->organizationId)
                ->where('memberships.status', 'active')
                ->selectRaw('snapshots.id as recipient_id, snapshots.user_id as user_id')
                ->orderBy('snapshots.id'),
            'snapshots.id',
        ];
    }
}
