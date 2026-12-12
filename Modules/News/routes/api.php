<?php

use Illuminate\Support\Facades\Route;
use Modules\News\Http\Controllers\Api\NewsCategoryController;
use Modules\News\Http\Controllers\Api\NewsController;
use Modules\News\Http\Controllers\Api\NewsMediaController;

// Public feed: public news is readable without login. Restricted records are
// included only for authenticated users with a publication-time audience snapshot.
Route::middleware(['organization', 'module:News'])->prefix('v1')->group(function (): void {
    Route::get('news', [NewsController::class, 'publicIndex'])->name('news.public.index');
    Route::get('news/{news}', [NewsController::class, 'publicShow'])->name('news.public.show');
    Route::get('news/{news}/media/{media}', [NewsMediaController::class, 'show'])
        ->whereNumber('news')->whereNumber('media')->name('news.public.media.show');
});

Route::middleware(['auth', 'organization', 'organization.access', 'module:News'])
    ->prefix('v1/manage/news')
    ->name('news.manage.')
    ->group(function (): void {
        Route::middleware('permission:news.view')->get('/', [NewsController::class, 'index'])->name('index');
        Route::middleware('permission:news.manage_audiences')->get('audience-providers', [NewsController::class, 'audienceProviders'])->name('audiences.providers');
        Route::prefix('categories')->name('categories.')->middleware('permission:news.manage_categories')->group(function (): void {
            Route::get('/', [NewsCategoryController::class, 'index'])->name('index');
            Route::post('/', [NewsCategoryController::class, 'store'])->name('store');
            Route::put('{category}', [NewsCategoryController::class, 'update'])->name('update');
            Route::delete('{category}', [NewsCategoryController::class, 'destroy'])->name('destroy');
        });
        Route::middleware('permission:news.view')->get('{news}', [NewsController::class, 'show'])->name('show');
        Route::middleware('permission:news.create')->post('/', [NewsController::class, 'store'])->name('store');
        Route::middleware('permission:news.update')->put('{news}', [NewsController::class, 'update'])->name('update');
        Route::prefix('{news}/media')->name('media.')->middleware('permission:news.manage_media')->group(function (): void {
            Route::post('featured', [NewsMediaController::class, 'storeFeatured'])->name('featured.store');
            Route::post('inline', [NewsMediaController::class, 'storeInline'])->name('inline.store');
            Route::delete('{media}', [NewsMediaController::class, 'destroy'])->whereNumber('media')->name('destroy');
        });
        Route::middleware('permission:news.delete')->delete('{news}', [NewsController::class, 'destroy'])->name('destroy');
        Route::middleware('permission:news.publish')->post('{news}/publish', [NewsController::class, 'publish'])->name('publish');
        Route::middleware('permission:news.schedule')->post('{news}/schedule', [NewsController::class, 'schedule'])->name('schedule');
        Route::middleware('permission:news.schedule')->delete('{news}/schedule', [NewsController::class, 'cancelSchedule'])->name('schedule.cancel');
        Route::middleware('permission:news.archive')->post('{news}/archive', [NewsController::class, 'archive'])->name('archive');
        Route::middleware('permission:news.archive')->post('{news}/restore', [NewsController::class, 'restoreArchived'])->name('restore');
        Route::middleware('permission:news.unpublish')->post('{news}/unpublish', [NewsController::class, 'unpublish'])->name('unpublish');
        Route::middleware('permission:news.pin')->patch('{news}/pin', [NewsController::class, 'pin'])->name('pin');
        Route::middleware('permission:news.reorder')->post('reorder', [NewsController::class, 'reorder'])->name('reorder');
        Route::middleware('permission:news.view_revisions')->get('{news}/revisions', [NewsController::class, 'revisions'])->name('revisions');
        Route::middleware('permission:news.manage_audiences')->put('{news}/audiences', [NewsController::class, 'replaceAudiences'])->name('audiences.replace');

    });
