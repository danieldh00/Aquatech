<?php

use App\Domains\Adres\Http\LookupAddressController;
use App\Domains\Adres\Http\RouteSettingsController;
use Illuminate\Support\Facades\Route;

/*
 * Address lookup (PDOK/BAG) for the address fields: every signed-in user, a limit per user because it calls an
 * outside service.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1,adres-zoeken'])->get('/address-lookup', LookupAddressController::class)->name('address.lookup');

// The route service for travel time (TAK-0364): Beheer > Koppelingen > Reistijd.
Route::middleware(['auth:sanctum', 'throttle:30,1,reistijd-koppeling', 'right:instellingen'])->prefix('admin/route-service')->group(function (): void {
    Route::get('/', [RouteSettingsController::class, 'show'])->name('admin.route-service.show');
    Route::put('/', [RouteSettingsController::class, 'update'])->name('admin.route-service.update');
    Route::post('/test', [RouteSettingsController::class, 'test'])->middleware('throttle:5,1,reistijd-koppeling-test')->name('admin.route-service.test');
});
