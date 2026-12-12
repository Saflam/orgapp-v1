<?php

namespace Modules\Articles\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Articles\Enums\ArticleStatus;
use Modules\Articles\Models\Article;
use Modules\Articles\Jobs\DispatchArticlePublicationNotifications;

class ArticlePublishingService
{
    public function __construct(
        private readonly ArticleAudienceService $audiences,
    ) {}

    public function publish(Article $article, Organization $organization, int $actorUserId, ?CarbonInterface $publishedAt = null): Article
    {
        return DB::transaction(function () use ($article, $organization, $actorUserId, $publishedAt): Article {
            $locked = Article::query()
                ->where('organization_id', $organization->id)
                ->lockForUpdate()
                ->findOrFail($article->id);

            if (! in_array($locked->status, [ArticleStatus::DRAFT, ArticleStatus::SCHEDULED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft or scheduled article can be published.',
                ]);
            }

            $at = $publishedAt ?? now('UTC');
            $this->completePublication($locked, $organization, $actorUserId, $at, 'published');

            return $locked->fresh(['categories', 'audiences']);
        });
    }

    /** Publish a due scheduled item exactly once; returns false if it is no longer due. */
    public function publishScheduled(Article $article): bool
    {
        return DB::transaction(function () use ($article): bool {
            $locked = Article::query()->lockForUpdate()->find($article->id);
            if (! $locked
                || $locked->status !== ArticleStatus::SCHEDULED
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
        Article $article,
        Organization $organization,
        int $actorUserId,
        CarbonInterface $publishedAt,
        string $revisionEvent,
    ): void {
        $at = Carbon::instance($publishedAt)->utc();
        $this->audiences->snapshot($article, $organization, $at);

        $article->forceFill([
            'status' => ArticleStatus::PUBLISHED->value,
            'published_at' => $at,
            'scheduled_at' => null,
            'published_by' => $actorUserId,
        ])->save();

        $article->revisions()->create([
            'user_id' => $actorUserId,
            'event' => $revisionEvent,
            'snapshot' => $article->revisionPayload(),
        ]);

        if ($article->notification_enabled) {
            DispatchArticlePublicationNotifications::dispatch(
                $article->id,
                $organization->id,
                $at->format('Y-m-d H:i:s'),
            )->afterCommit();
        }
    }
}
