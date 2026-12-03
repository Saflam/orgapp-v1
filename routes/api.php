<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('integration/v1/profile-photo-events', \Modules\DataMigration\Http\Controllers\Api\ReceiveLegacyProfilePhotoController::class)
    ->middleware(\Modules\DataMigration\Http\Middleware\VerifyLegacyPhotoSyncSignature::class)
    ->name('integration.v1.profile-photo-events');
