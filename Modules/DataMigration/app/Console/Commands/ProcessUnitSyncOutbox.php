<?php

namespace Modules\DataMigration\Console\Commands;

use Illuminate\Console\Command;
use Modules\DataMigration\Services\UnitSyncOutboxProcessor;

class ProcessUnitSyncOutbox extends Command
{
    protected $signature = 'datamigration:process-unit-outbox {--limit=100 : Maximum number of events to process}';

    protected $description = 'Deliver pending Unit synchronization events to Saradhi';

    public function handle(UnitSyncOutboxProcessor $processor): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);

        if ($limit === false || $limit < 1 || $limit > 1000) {
            $this->error('The --limit option must be an integer between 1 and 1000.');

            return self::FAILURE;
        }

        $processed = $processor->processPending($limit);

        $this->info("Claimed {$processed} Unit synchronization event(s).");

        return self::SUCCESS;
    }
}
