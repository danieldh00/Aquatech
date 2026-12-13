<?php

use App\Domains\Locations\Http\ExportLocationsController;
use App\Domains\Locations\Http\LocationsController;
use Illuminate\Support\Facades\Route;

/*
 * Installatiedossier per locatie (ADR 0101). Every request reads all addresses of the tenant, so it is limited per
 * visitor. Staff fall under the module klantdossier, the customer under installatiedossier (part of portaal).
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,locaties', 'right:werkorders', 'module:klantdossier'])->prefix('locations')->group(function (): void {
    Route::get('/', [LocationsController::class, 'index'])->name('locations');
    Route::get('/export', ExportLocationsController::class)->name('locations.export');
    Route::get('/{key}', [LocationsController::class, 'show'])->where('key', 'l-[0-9a-f]{16}')->name('locations.show');
});

Route::middleware(['auth:sanctum', 'throttle:120,1,locaties', 'right:portaal', 'module:portaal', 'module:installatiedossier'])->group(function (): void {
    Route::get('portal/locations/{key}', [LocationsController::class, 'portal'])->where('key', 'l-[0-9a-f]{16}')->name('portal.locations.show');
});
