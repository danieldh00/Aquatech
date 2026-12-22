<?php

use App\Domains\News\Http\DeleteNewsController;
use App\Domains\News\Http\ListNewsController;
use App\Domains\News\Http\MarkNewsSeenController;
use App\Domains\News\Http\StoreNewsController;
use App\Domains\News\Http\UpdateNewsController;
use Illuminate\Support\Facades\Route;

/*
 * The page Nieuws. Reading and marking as seen: `nieuws.inzien`.
 * Placing, changing and removing: `nieuws.bewerken`, removing `nieuws.volledig`.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:nieuws.inzien'])->prefix('news')->group(function (): void {
    Route::get('/', ListNewsController::class)->name('news.index');
    Route::post('/seen', MarkNewsSeenController::class)->name('news.seen');
});

Route::middleware(['auth:sanctum', 'throttle:30,1,news-write', 'right:nieuws'])->prefix('news')->group(function (): void {
    Route::post('/', StoreNewsController::class)->name('news.store');
    Route::put('/{item}', UpdateNewsController::class)->whereUuid('item')->name('news.update');
    Route::delete('/{item}', DeleteNewsController::class)->whereUuid('item')->middleware('right:nieuws.volledig')->name('news.destroy');
});
