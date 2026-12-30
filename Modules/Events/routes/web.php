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

// Signed bearer link embedded in each individually addressed invitation email.
Route::get('/events/public-pass/{organization}/{event}/{pass}', [\Modules\Events\Http\Controllers\Web\PublicEventPassController::class, 'show'])
    ->whereNumber('organization')->whereNumber('event')->whereNumber('pass')
    ->middleware(['signed', 'throttle:30,1'])
    ->name('events.public-pass');
