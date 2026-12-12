<?php

use App\Domains\News\Http\DeleteNewsController;
use App\Domains\News\Http\ListNewsController;
use App\Domains\News\Http\MarkNewsSeenController;
use App\Domains\News\Http\StoreNewsController;
use App\Domains\News\Http\UpdateNewsController;
use Illuminate\Support\Facades\Route;

/*
 * The page Nieuws. Reading and marking as seen: every signed-in user (customers only see messages for everyone).
 * Placing, changing and removing: the right `nieuws`.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1'])->prefix('news')->group(function (): void {
    Route::get('/', ListNewsController::class)->name('news.index');
    Route::post('/seen', MarkNewsSeenController::class)->name('news.seen');
});

Route::middleware(['auth:sanctum', 'throttle:30,1,news-write', 'right:nieuws'])->prefix('news')->group(function (): void {
    Route::post('/', StoreNewsController::class)->name('news.store');
    Route::put('/{item}', UpdateNewsController::class)->whereUuid('item')->name('news.update');
    Route::delete('/{item}', DeleteNewsController::class)->whereUuid('item')->name('news.destroy');
});
