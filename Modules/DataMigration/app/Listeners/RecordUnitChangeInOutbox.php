<?php

namespace Modules\DataMigration\Listeners;

use Modules\Core\Events\UnitChanged;
use Modules\DataMigration\Services\UnitSyncService;

class RecordUnitChangeInOutbox
{
    public function __construct(
        private readonly UnitSyncService $unitSync,
    ) {
    }

    public function handle(UnitChanged $event): void
    {
        // Incoming changes from Saradhi must never echo back to Saradhi.
        if ($event->originSystem !== 'saflivo') {
            return;
        }

        $this->unitSync->recordOutgoingChange(
            unit: $event->unit,
            operation: $event->operation,
            payload: $event->payload(),
            originSystem: 'saflivo',
            destinationSystem: 'saradhi',
        );
    }
}
