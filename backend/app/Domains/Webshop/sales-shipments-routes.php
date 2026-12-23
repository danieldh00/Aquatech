<?php

use App\Domains\Webshop\SalesShipments\SalesShipmentController;
use App\Domains\Webshop\SalesShipments\SalesTransportOrderController;
use Illuminate\Support\Facades\Route;

/*
 * Shipments of sales orders by an external carrier or own transport (Melding: TAK-0034). Right `verkooporders` or
 * `inkoop`; not `magazijn`, a picker only works in the pick screens. Transport orders and price requests are purchasing: they need `inkoop` and
 * further use the routes of app/Domains/Purchasing/shipments-routes.php.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,sales-shipments', 'right:verkooporders|inkoop'])->prefix('webshop')->group(function (): void {
    Route::get('/sales-shipments', [SalesShipmentController::class, 'index'])->name('webshop.sales-shipments.index');
    Route::post('/sales-shipments', [SalesShipmentController::class, 'store'])->name('webshop.sales-shipments.store');
    Route::get('/sales-shipments/defaults', [SalesShipmentController::class, 'defaults'])->name('webshop.sales-shipments.defaults');
    Route::get('/sales-shipments/{shipment}', [SalesShipmentController::class, 'show'])->whereUuid('shipment')->name('webshop.sales-shipments.show');
    Route::put('/sales-shipments/{shipment}', [SalesShipmentController::class, 'update'])->whereUuid('shipment')->name('webshop.sales-shipments.update');
    Route::delete('/sales-shipments/{shipment}', [SalesShipmentController::class, 'destroy'])->whereUuid('shipment')->middleware('right:verkooporders.volledig|inkoop.volledig')->name('webshop.sales-shipments.destroy');
    Route::post('/sales-shipments/{shipment}/transport-orders', [SalesTransportOrderController::class, 'store'])->whereUuid('shipment')->middleware('right:inkoop')->name('webshop.sales-shipments.transport-orders.store');
    Route::post('/transport-orders/{transportOrder}/convert', [SalesTransportOrderController::class, 'convert'])->whereUuid('transportOrder')->middleware('right:inkoop')->name('webshop.transport-orders.convert');
});
