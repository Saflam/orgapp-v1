<?php

namespace Modules\DataMigration\Console\Commands;

use Illuminate\Console\Command;
use Modules\DataMigration\Services\ProfileSyncOutboxProcessor;

class ProcessProfileSyncOutbox extends Command
{
    protected $signature = 'datamigration:process-profile-sync-outbox {--limit=100}';

    protected $description = 'Deliver pending Saflivo profile updates to the legacy Saradhi portal.';

    public function handle(ProfileSyncOutboxProcessor $processor): int
    {
        $result = $processor->processPending((int) $this->option('limit'));
        $this->info("Delivered: {$result['sent']}; scheduled for retry or failed: {$result['failed']}.");

        return self::SUCCESS;
    }
}
