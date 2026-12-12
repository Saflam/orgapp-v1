<?php

use Illuminate\Support\Facades\Route;
use Modules\Banners\Http\Controllers\Web\BannerManagementPageController;

Route::middleware(['auth', 'organization', 'organization.access', 'module:Banners'])
    ->get('/organization/banners', BannerManagementPageController::class)
    ->name('banners.management');
