<?php

use Illuminate\Support\Facades\Route;
use Modules\Articles\Http\Controllers\Api\ArticleCategoryController;
use Modules\Articles\Http\Controllers\Api\ArticleController;
use Modules\Articles\Http\Controllers\Api\ArticleMediaController;

Route::middleware(['organization', 'module:Articles'])->prefix('v1')->group(function (): void {
    Route::get('articles', [ArticleController::class, 'publicIndex'])->name('articles.public.index');
    Route::get('articles/{article}', [ArticleController::class, 'publicShow'])->name('articles.public.show');
    Route::get('articles/{article}/media/{media}', [ArticleMediaController::class, 'show'])
        ->whereNumber('article')->whereNumber('media')->name('articles.public.media.show');
});

Route::middleware(['auth', 'organization', 'organization.access', 'module:Articles'])
    ->prefix('v1/manage/articles')
    ->name('articles.manage.')
    ->group(function (): void {
        Route::middleware('permission:articles.view')->get('/', [ArticleController::class, 'index'])->name('index');
        Route::middleware('permission:articles.manage_audiences')->get('audience-providers', [ArticleController::class, 'audienceProviders'])->name('audiences.providers');
        Route::prefix('categories')->name('categories.')->middleware('permission:articles.manage_categories')->group(function (): void {
            Route::get('/', [ArticleCategoryController::class, 'index'])->name('index');
            Route::post('/', [ArticleCategoryController::class, 'store'])->name('store');
            Route::put('{category}', [ArticleCategoryController::class, 'update'])->name('update');
            Route::delete('{category}', [ArticleCategoryController::class, 'destroy'])->name('destroy');
        });
        Route::middleware('permission:articles.view')->get('{article}', [ArticleController::class, 'show'])->name('show');
        Route::middleware('permission:articles.create')->post('/', [ArticleController::class, 'store'])->name('store');
        Route::middleware('permission:articles.update')->put('{article}', [ArticleController::class, 'update'])->name('update');
        Route::prefix('{article}/media')->name('media.')->middleware('permission:articles.manage_media')->group(function (): void {
            Route::post('featured', [ArticleMediaController::class, 'storeFeatured'])->name('featured.store');
            Route::post('inline', [ArticleMediaController::class, 'storeInline'])->name('inline.store');
            Route::delete('{media}', [ArticleMediaController::class, 'destroy'])->whereNumber('media')->name('destroy');
        });
        Route::middleware('permission:articles.delete')->delete('{article}', [ArticleController::class, 'destroy'])->name('destroy');
        Route::middleware('permission:articles.publish')->post('{article}/publish', [ArticleController::class, 'publish'])->name('publish');
        Route::middleware('permission:articles.schedule')->post('{article}/schedule', [ArticleController::class, 'schedule'])->name('schedule');
        Route::middleware('permission:articles.schedule')->delete('{article}/schedule', [ArticleController::class, 'cancelSchedule'])->name('schedule.cancel');
        Route::middleware('permission:articles.archive')->post('{article}/archive', [ArticleController::class, 'archive'])->name('archive');
        Route::middleware('permission:articles.archive')->post('{article}/restore', [ArticleController::class, 'restoreArchived'])->name('restore');
        Route::middleware('permission:articles.unpublish')->post('{article}/unpublish', [ArticleController::class, 'unpublish'])->name('unpublish');
        Route::middleware('permission:articles.pin')->patch('{article}/pin', [ArticleController::class, 'pin'])->name('pin');
        Route::middleware('permission:articles.reorder')->post('reorder', [ArticleController::class, 'reorder'])->name('reorder');
        Route::middleware('permission:articles.view_revisions')->get('{article}/revisions', [ArticleController::class, 'revisions'])->name('revisions');
        Route::middleware('permission:articles.manage_audiences')->put('{article}/audiences', [ArticleController::class, 'replaceAudiences'])->name('audiences.replace');
    });
