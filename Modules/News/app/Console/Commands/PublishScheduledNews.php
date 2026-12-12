<?php

namespace Modules\News\Console\Commands;

use Illuminate\Console\Command;
use Modules\News\Enums\NewsStatus;
use Modules\News\Models\News;
use Modules\News\Services\NewsPublishingService;

class PublishScheduledNews extends Command
{
    protected $signature = 'news:publish-scheduled {--limit=100 : Maximum number of scheduled articles to process}';

    protected $description = 'Publish News articles whose scheduled publication time has arrived.';

    public function handle(NewsPublishingService $publishing): int
    {
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $published = 0;

        News::query()
            ->where('status', NewsStatus::SCHEDULED->value)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now('UTC'))
            ->orderBy('scheduled_at')
            ->limit($limit)
            ->get()
            ->each(function (News $news) use ($publishing, &$published): void {
                try {
                    if ($publishing->publishScheduled($news)) {
                        $published++;
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                    $this->error("Failed to publish scheduled news #{$news->id}: {$exception->getMessage()}");
                }
            });

        $this->info("Published {$published} scheduled news item(s).");

        return self::SUCCESS;
    }
}
