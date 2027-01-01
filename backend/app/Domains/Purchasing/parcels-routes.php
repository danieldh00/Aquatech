<?php

use App\Domains\Purchasing\Parcels\ParcelsController;
use App\Domains\Purchasing\Parcels\PublicTrackingController;
use App\Domains\Purchasing\Parcels\SeventeenTrackController;
use Illuminate\Support\Facades\Route;

/*
 * Track & trace of purchase orders for a customer order (Melding: TAK-0649), for staff.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,purchasing', 'right:inkoop'])->prefix('purchasing/orders/{order}')->whereUuid(['order', 'parcel'])->group(function (): void {
    Route::post('/parcels', [ParcelsController::class, 'store'])->name('purchasing.orders.parcels.store');
    Route::put('/parcels/{parcel}', [ParcelsController::class, 'update'])->name('purchasing.orders.parcels.update');
    Route::delete('/parcels/{parcel}', [ParcelsController::class, 'destroy'])->name('purchasing.orders.parcels.destroy');
    Route::post('/supplier-link', [ParcelsController::class, 'renewLink'])->name('purchasing.orders.supplier-link.renew');
    Route::delete('/supplier-link', [ParcelsController::class, 'withdrawLink'])->name('purchasing.orders.supplier-link.withdraw');
});

// The key of 17TRACK is set in Beheer > Koppelingen; the test asks 17TRACK itself, so it has a lower limit.
Route::middleware(['auth:sanctum', 'throttle:30,1,seventeen-track', 'right:instellingen'])->prefix('admin/seventeen-track')->group(function (): void {
    Route::get('/', [SeventeenTrackController::class, 'show'])->name('admin.seventeen-track.show');
    Route::put('/', [SeventeenTrackController::class, 'update'])->name('admin.seventeen-track.update');
    Route::post('/test', [SeventeenTrackController::class, 'test'])->middleware('throttle:5,1,seventeen-track-test')->name('admin.seventeen-track.test');
});

/*
 * The page of the supplier, without sign-in (Melding: TAK-0650): the token only in the header X-Tracking-Token, limited per
 * visitor; sending has a tighter limit of its own.
 */
Route::middleware('throttle:30,1,leverancier-track')->get('public/tracking', [PublicTrackingController::class, 'show'])->name('public-tracking.show');
Route::middleware('throttle:6,1,leverancier-track-versturen')->post('public/tracking', [PublicTrackingController::class, 'store'])->name('public-tracking.store');
