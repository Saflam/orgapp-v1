<?php

namespace Modules\Banners\Console\Commands;

use Illuminate\Console\Command;
use Modules\Banners\Enums\BannerStatus;
use Modules\Banners\Models\Banner;
use Modules\Banners\Services\BannerPublishingService;

class PublishScheduledBanner extends Command
{
    protected $signature = 'banners:publish-scheduled {--limit=100 : Maximum number of scheduled banners to process}';

    protected $description = 'Publish scheduled banners whose publication time has arrived.';

    public function handle(BannerPublishingService $publishing): int
    {
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $published = 0;

        Banner::query()
            ->where('status', BannerStatus::SCHEDULED->value)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now('UTC'))
            ->orderBy('scheduled_at')
            ->limit($limit)
            ->get()
            ->each(function (Banner $banner) use ($publishing, &$published): void {
                try {
                    if ($publishing->publishScheduled($banner)) {
                        $published++;
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                    $this->error("Failed to publish scheduled banner #{$banner->id}: {$exception->getMessage()}");
                }
            });

        $this->info("Published {$published} scheduled banner item(s).");

        return self::SUCCESS;
    }
}
