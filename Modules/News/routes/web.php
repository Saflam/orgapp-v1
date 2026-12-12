<?php

use Illuminate\Support\Facades\Route;
use Modules\News\Http\Controllers\Web\NewsManagementPageController;

Route::middleware(['auth', 'organization', 'organization.access', 'module:News'])
    ->get('/organization/news', NewsManagementPageController::class)
    ->name('news.management');
