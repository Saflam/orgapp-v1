<?php

use Illuminate\Support\Facades\Route;
use Modules\Events\Http\Controllers\Web\EventManagementPageController;
use Modules\Events\Http\Middleware\EnsureEventListViewPermission;

Route::middleware(['auth', 'organization', 'organization.access', 'module:Events'])
    ->get('/organization/events', EventManagementPageController::class)
    ->middleware(EnsureEventListViewPermission::class)
    ->name('events.management');

Route::middleware(['auth', 'organization', 'organization.access', 'module:Events'])
    ->get('/organization/events/{event}', [EventManagementPageController::class, 'show'])
    ->whereNumber('event')
    ->middleware(EnsureEventListViewPermission::class)
    ->name('events.management.show');
