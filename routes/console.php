<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Deliver Saflivo profile changes to the legacy Saradhi portal.
Schedule::command('datamigration:process-profile-sync-outbox --limit=100')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('datamigration:process-unit-outbox --limit=100')
    ->everyMinute()
    ->withoutOverlapping()
    ->description('Deliver pending Unit synchronization events to Saradhi');