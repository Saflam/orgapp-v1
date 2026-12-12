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
// Publish News items when their UTC scheduled publication instant is reached.
Schedule::command('news:publish-scheduled --limit=100')
    ->everyMinute()
    ->withoutOverlapping()
    ->description('Publish due scheduled News articles');

// Publish Articles when their UTC scheduled publication instant is reached.
Schedule::command('articles:publish-scheduled --limit=100')
    ->everyMinute()
    ->withoutOverlapping()
    ->description('Publish due scheduled Articles');
