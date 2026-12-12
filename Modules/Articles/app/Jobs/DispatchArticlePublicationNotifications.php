<?php

namespace Modules\Articles\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Organization;
use Modules\Core\Services\NotificationService;
use Modules\Articles\Enums\ArticleStatus;
use Modules\Articles\Models\Article;

/**
 * Delivers a published Article announcement to the users who can currently read it.
 * The Core notification service applies organization channel configuration,
 * user channel preferences, queue delivery and deduplication.
 */
class DispatchArticlePublicationNotifications implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 4;

    public array $backoff = [30, 120, 300];

    public int $timeout = 120;

    public function __construct(
        public readonly int $articleId,
        public readonly int $organizationId,
        public readonly string $publishedAt,
    ) {}

    public function handle(NotificationService $notifications): void
    {
        $article = Article::query()
            ->where('organization_id', $this->organizationId)
            ->whereKey($this->articleId)
            ->where('status', ArticleStatus::PUBLISHED->value)
            ->where('notification_enabled', true)
            ->where('published_at', $this->publishedAt)
            ->first();

        if ($article === null) {
            return;
        }

        $organization = Organization::query()->find($this->organizationId);
        if ($organization === null) {
            return;
        }

        [$recipients, $chunkColumn] = $this->recipientQuery($article);
        $recipients->chunkById(250, function ($rows) use ($notifications, $article, $organization): void {
            $users = User::query()
                ->whereIn('id', $rows->pluck('user_id')->map(static fn ($id): int => (int) $id))
                ->get();

            foreach ($users as $user) {
                $notifications->notifyOnce(
                    organization: $organization,
                    user: $user,
                    event: 'articles.published',
                    title: mb_substr('New article: '.$article->title, 0, 255),
                    body: trim(strip_tags((string) $article->content_html)) !== ''
                        ? mb_substr(trim(strip_tags((string) $article->content_html)), 0, 240)
                        : 'A new article has been published.',
                    dedupeKey: 'articles:'.$article->id.':publication:'.$article->published_at->utc()->format('YmdHis'),
                    data: [
                        'article_id' => $article->id,
                        'slug' => $article->slug,
                        'visibility' => $article->visibility?->value,
                        'published_at' => $article->published_at->utc()->toISOString(),
                    ],
                    sourceModule: 'Articles',
                    serviceCategory: 'marketing',
                );
            }
        }, $chunkColumn, 'recipient_id');
    }

    /**
     * Public article targets all active organization users. Restricted article uses
     * its publication-time audience snapshot, intersected with current active
     * organization access to match ArticleAudienceService::canView().
     */
    private function recipientQuery(Article $article): array
    {
        if ($article->visibility?->value === 'public') {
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
            DB::table('article_audience_snapshots as snapshots')
                ->join('organization_memberships as memberships', 'memberships.user_id', '=', 'snapshots.user_id')
                ->where('snapshots.article_id', $article->id)
                ->where('memberships.organization_id', $this->organizationId)
                ->where('memberships.status', 'active')
                ->selectRaw('snapshots.id as recipient_id, snapshots.user_id as user_id')
                ->orderBy('snapshots.id'),
            'snapshots.id',
        ];
    }
}
