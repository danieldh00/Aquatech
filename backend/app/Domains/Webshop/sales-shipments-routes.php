<?php

use App\Domains\Webshop\SalesShipments\SalesShipmentController;
use App\Domains\Webshop\SalesShipments\SalesTransportOrderController;
use Illuminate\Support\Facades\Route;

/*
 * Shipments of sales orders by an external carrier or own transport (Melding: TAK-0034). Same right as the shipments of
 * purchase orders: `voorraad`. Transport orders and price requests of a sales shipment use the routes of
 * app/Domains/Purchasing/shipments-routes.php.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,sales-shipments', 'right:verkooporders|magazijn|inkoop'])->prefix('webshop')->group(function (): void {
    Route::get('/sales-shipments', [SalesShipmentController::class, 'index'])->name('webshop.sales-shipments.index');
    Route::post('/sales-shipments', [SalesShipmentController::class, 'store'])->name('webshop.sales-shipments.store');
    Route::get('/sales-shipments/{shipment}', [SalesShipmentController::class, 'show'])->whereUuid('shipment')->name('webshop.sales-shipments.show');
    Route::put('/sales-shipments/{shipment}', [SalesShipmentController::class, 'update'])->whereUuid('shipment')->name('webshop.sales-shipments.update');
    Route::delete('/sales-shipments/{shipment}', [SalesShipmentController::class, 'destroy'])->whereUuid('shipment')->middleware('right:verkooporders.volledig|magazijn.volledig|inkoop.volledig')->name('webshop.sales-shipments.destroy');
    Route::post('/sales-shipments/{shipment}/transport-orders', [SalesTransportOrderController::class, 'store'])->whereUuid('shipment')->name('webshop.sales-shipments.transport-orders.store');
    Route::post('/transport-orders/{transportOrder}/convert', [SalesTransportOrderController::class, 'convert'])->whereUuid('transportOrder')->name('webshop.transport-orders.convert');
});
