<?php

namespace Modules\Articles\Console\Commands;

use Illuminate\Console\Command;
use Modules\Articles\Enums\ArticleStatus;
use Modules\Articles\Models\Article;
use Modules\Articles\Services\ArticlePublishingService;

class PublishScheduledArticle extends Command
{
    protected $signature = 'articles:publish-scheduled {--limit=100 : Maximum number of scheduled articles to process}';

    protected $description = 'Publish Articles whose scheduled publication time has arrived.';

    public function handle(ArticlePublishingService $publishing): int
    {
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $published = 0;

        Article::query()
            ->where('status', ArticleStatus::SCHEDULED->value)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now('UTC'))
            ->orderBy('scheduled_at')
            ->limit($limit)
            ->get()
            ->each(function (Article $article) use ($publishing, &$published): void {
                try {
                    if ($publishing->publishScheduled($article)) {
                        $published++;
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                    $this->error("Failed to publish scheduled article #{$article->id}: {$exception->getMessage()}");
                }
            });

        $this->info("Published {$published} scheduled article item(s).");

        return self::SUCCESS;
    }
}
