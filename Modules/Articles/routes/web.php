<?php

use Illuminate\Support\Facades\Route;
use Modules\Articles\Http\Controllers\Web\ArticleManagementPageController;

Route::middleware(['auth', 'organization', 'organization.access', 'module:Articles'])
    ->get('/organization/articles', ArticleManagementPageController::class)
    ->name('articles.management');
