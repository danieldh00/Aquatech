<?php

use App\Domains\Purchasing\Shipments\DeleteShipmentController;
use App\Domains\Purchasing\Shipments\ListShipmentsController;
use App\Domains\Purchasing\Shipments\OrderShipmentsController;
use App\Domains\Purchasing\Shipments\ShowShipmentController;
use App\Domains\Purchasing\Shipments\StoreShipmentController;
use App\Domains\Purchasing\Shipments\UpdateShipmentController;
use Illuminate\Support\Facades\Route;

/*
 * Shipments of purchase orders (Melding: TAK-0033, ADR 0145). Same right as the purchase orders: `voorraad`.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,shipments', 'right:voorraad'])->prefix('purchasing')->group(function (): void {
    Route::get('/shipments', ListShipmentsController::class)->name('purchasing.shipments.index');
    Route::post('/shipments', StoreShipmentController::class)->name('purchasing.shipments.store');
    Route::get('/shipments/{shipment}', ShowShipmentController::class)->whereUuid('shipment')->name('purchasing.shipments.show');
    Route::put('/shipments/{shipment}', UpdateShipmentController::class)->whereUuid('shipment')->name('purchasing.shipments.update');
    Route::delete('/shipments/{shipment}', DeleteShipmentController::class)->whereUuid('shipment')->name('purchasing.shipments.destroy');
    Route::get('/orders/{order}/shipments', OrderShipmentsController::class)->whereUuid('order')->name('purchasing.orders.shipments');
});
