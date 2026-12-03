<?php

use Illuminate\Support\Facades\Route;
use Modules\DataMigration\Http\Controllers\Api\LegacyUserSyncController;
use Modules\DataMigration\Http\Middleware\VerifyLegacyIntegrationSignature;

Route::post('users/events', LegacyUserSyncController::class)
    ->middleware(VerifyLegacyIntegrationSignature::class)
    ->name('users.events');
