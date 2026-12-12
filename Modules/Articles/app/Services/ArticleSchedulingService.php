<?php

namespace Modules\Articles\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Articles\Enums\ArticleStatus;
use Modules\Articles\Models\Article;
use Throwable;

class ArticleSchedulingService
{
    /**
     * Accepts a local datetime from an HTML datetime-local input and stores its
     * corresponding UTC instant. The organization's timezone is read at the
     * time of scheduling; later timezone changes do not alter this instant.
     */
    public function schedule(Article $article, Organization $organization, string $localDateTime, int $actorUserId): Article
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

        return DB::transaction(function () use ($article, $organization, $scheduledAtUtc, $actorUserId): Article {
            $locked = Article::query()
                ->where('organization_id', $organization->id)
                ->lockForUpdate()
                ->findOrFail($article->id);

            if (! in_array($locked->status, [ArticleStatus::DRAFT, ArticleStatus::SCHEDULED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft or already scheduled article can be scheduled.',
                ]);
            }

            $before = $locked->revisionPayload();
            $locked->forceFill([
                'status' => ArticleStatus::SCHEDULED->value,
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

    public function cancel(Article $article, Organization $organization, int $actorUserId): Article
    {
        return DB::transaction(function () use ($article, $organization, $actorUserId): Article {
            $locked = Article::query()
                ->where('organization_id', $organization->id)
                ->lockForUpdate()
                ->findOrFail($article->id);

            if ($locked->status !== ArticleStatus::SCHEDULED) {
                throw ValidationException::withMessages([
                    'status' => 'Only scheduled article can have its schedule cancelled.',
                ]);
            }

            $before = $locked->revisionPayload();
            $locked->forceFill([
                'status' => ArticleStatus::DRAFT->value,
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
