<?php

use Illuminate\Support\Facades\Route;
use Modules\Banners\Http\Controllers\Api\BannerCategoryController;
use Modules\Banners\Http\Controllers\Api\BannerController;
use Modules\Banners\Http\Controllers\Api\BannerMediaController;

// Public feed: public banner is readable without login. Restricted records are
// included only for authenticated users with a publication-time audience snapshot.
Route::middleware(['organization', 'module:Banners'])->prefix('v1')->group(function (): void {
    Route::get('banners', [BannerController::class, 'publicIndex'])->name('banners.public.index');
    Route::get('banners/{banner}', [BannerController::class, 'publicShow'])->name('banners.public.show');
    Route::get('banners/{banner}/media/{media}', [BannerMediaController::class, 'show'])
        ->whereNumber('banner')->whereNumber('media')->name('banners.public.media.show');
});

Route::middleware(['auth', 'organization', 'organization.access', 'module:Banners'])
    ->prefix('v1/manage/banners')
    ->name('banners.manage.')
    ->group(function (): void {
        Route::middleware('permission:banners.view')->get('/', [BannerController::class, 'index'])->name('index');
        Route::middleware('permission:banners.manage_audiences')->get('audience-providers', [BannerController::class, 'audienceProviders'])->name('audiences.providers');
        Route::prefix('categories')->name('categories.')->middleware('permission:banners.manage_categories')->group(function (): void {
            Route::get('/', [BannerCategoryController::class, 'index'])->name('index');
            Route::post('/', [BannerCategoryController::class, 'store'])->name('store');
            Route::put('{category}', [BannerCategoryController::class, 'update'])->name('update');
            Route::delete('{category}', [BannerCategoryController::class, 'destroy'])->name('destroy');
        });
        Route::middleware('permission:banners.view')->get('{banner}', [BannerController::class, 'show'])->name('show');
        Route::middleware('permission:banners.create')->post('/', [BannerController::class, 'store'])->name('store');
        Route::middleware('permission:banners.update')->put('{banner}', [BannerController::class, 'update'])->name('update');
        Route::prefix('{banner}/media')->name('media.')->middleware('permission:banners.manage_media')->group(function (): void {
            Route::post('featured', [BannerMediaController::class, 'storeFeatured'])->name('featured.store');
            Route::delete('{media}', [BannerMediaController::class, 'destroy'])->whereNumber('media')->name('destroy');
        });
        Route::middleware('permission:banners.delete')->delete('{banner}', [BannerController::class, 'destroy'])->name('destroy');
        Route::middleware('permission:banners.publish')->post('{banner}/publish', [BannerController::class, 'publish'])->name('publish');
        Route::middleware('permission:banners.schedule')->post('{banner}/schedule', [BannerController::class, 'schedule'])->name('schedule');
        Route::middleware('permission:banners.schedule')->delete('{banner}/schedule', [BannerController::class, 'cancelSchedule'])->name('schedule.cancel');
        Route::middleware('permission:banners.archive')->post('{banner}/archive', [BannerController::class, 'archive'])->name('archive');
        Route::middleware('permission:banners.archive')->post('{banner}/restore', [BannerController::class, 'restoreArchived'])->name('restore');
        Route::middleware('permission:banners.unpublish')->post('{banner}/unpublish', [BannerController::class, 'unpublish'])->name('unpublish');
        Route::middleware('permission:banners.pin')->patch('{banner}/pin', [BannerController::class, 'pin'])->name('pin');
        Route::middleware('permission:banners.reorder')->post('reorder', [BannerController::class, 'reorder'])->name('reorder');
        Route::middleware('permission:banners.view_revisions')->get('{banner}/revisions', [BannerController::class, 'revisions'])->name('revisions');
        Route::middleware('permission:banners.manage_audiences')->put('{banner}/audiences', [BannerController::class, 'replaceAudiences'])->name('audiences.replace');

    });
