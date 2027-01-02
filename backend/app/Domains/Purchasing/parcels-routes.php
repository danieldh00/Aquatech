<?php

use App\Domains\Purchasing\Parcels\DhlKeyController;
use App\Domains\Purchasing\Parcels\ParcelsController;
use App\Domains\Purchasing\Parcels\PublicTrackingController;
use Illuminate\Support\Facades\Route;

/*
 * Track & trace of purchase orders (Melding: TAK-0649, TAK-0659), for staff.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,purchasing', 'right:inkoop'])->prefix('purchasing/orders/{order}')->whereUuid(['order', 'parcel'])->group(function (): void {
    Route::post('/parcels', [ParcelsController::class, 'store'])->name('purchasing.orders.parcels.store');
    Route::put('/parcels/{parcel}', [ParcelsController::class, 'update'])->name('purchasing.orders.parcels.update');
    Route::delete('/parcels/{parcel}', [ParcelsController::class, 'destroy'])->name('purchasing.orders.parcels.destroy');
    Route::post('/supplier-link', [ParcelsController::class, 'renewLink'])->name('purchasing.orders.supplier-link.renew');
    Route::delete('/supplier-link', [ParcelsController::class, 'withdrawLink'])->name('purchasing.orders.supplier-link.withdraw');
});

// The key of DHL is set in Beheer > Koppelingen; the test asks DHL itself, so it has a lower limit.
Route::middleware(['auth:sanctum', 'throttle:30,1,dhl-tracking', 'right:instellingen'])->prefix('admin/dhl-tracking')->group(function (): void {
    Route::get('/', [DhlKeyController::class, 'show'])->name('admin.dhl-tracking.show');
    Route::put('/', [DhlKeyController::class, 'update'])->name('admin.dhl-tracking.update');
    Route::post('/test', [DhlKeyController::class, 'test'])->middleware('throttle:5,1,dhl-tracking-test')->name('admin.dhl-tracking.test');
});

/*
 * The page of the supplier, without sign-in (Melding: TAK-0650): the token only in the header X-Tracking-Token, limited per
 * visitor; sending has a tighter limit of its own.
 */
Route::middleware('throttle:30,1,leverancier-track')->get('public/tracking', [PublicTrackingController::class, 'show'])->name('public-tracking.show');
Route::middleware('throttle:6,1,leverancier-track-versturen')->post('public/tracking', [PublicTrackingController::class, 'store'])->name('public-tracking.store');
