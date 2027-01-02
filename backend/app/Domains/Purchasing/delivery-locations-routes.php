<?php

use App\Domains\Purchasing\DeliveryLocations\DeliveryLocationsController;
use Illuminate\Support\Facades\Route;

/*
 * Own delivery locations (Melding: TAK-0651): kept in Beheer, chosen on a purchase order and at a supplier.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1,delivery-locations', 'right:instellingen'])->prefix('admin/delivery-locations')->group(function (): void {
    Route::get('/', [DeliveryLocationsController::class, 'index'])->name('admin.delivery-locations.index');
    Route::post('/', [DeliveryLocationsController::class, 'store'])->name('admin.delivery-locations.store');
    Route::put('/{location}', [DeliveryLocationsController::class, 'update'])->whereUuid('location')->name('admin.delivery-locations.update');
    Route::delete('/{location}', [DeliveryLocationsController::class, 'destroy'])->whereUuid('location')->name('admin.delivery-locations.destroy');
});
Route::middleware(['auth:sanctum', 'throttle:120,1,purchasing', 'right:inkoop'])->get('purchasing/delivery-locations', [DeliveryLocationsController::class, 'index'])->name('purchasing.delivery-locations.index');
