<?php

use App\Domains\Purchasing\Shipments\Ais\AisStreamController;
use App\Domains\Purchasing\Shipments\DeleteShipmentController;
use App\Domains\Purchasing\Shipments\ListShipmentsController;
use App\Domains\Purchasing\Shipments\OrderShipmentsController;
use App\Domains\Purchasing\Shipments\ShipmentDocumentController;
use App\Domains\Purchasing\Shipments\ShipmentLegController;
use App\Domains\Purchasing\Shipments\ShowShipmentController;
use App\Domains\Purchasing\Shipments\StoreShipmentController;
use App\Domains\Purchasing\Shipments\Transport\Go\GoController;
use App\Domains\Purchasing\Shipments\Transport\TransportOrderController;
use App\Domains\Purchasing\Shipments\Transport\Units\TransportUnitsController;
use App\Domains\Purchasing\Shipments\UpdateShipmentController;
use Illuminate\Support\Facades\Route;

/*
 * Shipments of purchase orders (Melding: TAK-0033, ADR 0145). Same right as the purchase orders: `voorraad`.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,shipments', 'right:inkoop'])->prefix('purchasing')->group(function (): void {
    Route::get('/shipments', ListShipmentsController::class)->name('purchasing.shipments.index');
    Route::post('/shipments', StoreShipmentController::class)->name('purchasing.shipments.store');
    Route::get('/shipments/{shipment}', ShowShipmentController::class)->whereUuid('shipment')->name('purchasing.shipments.show');
    Route::put('/shipments/{shipment}', UpdateShipmentController::class)->whereUuid('shipment')->name('purchasing.shipments.update');
    Route::delete('/shipments/{shipment}', DeleteShipmentController::class)->whereUuid('shipment')->middleware('right:inkoop.volledig')->name('purchasing.shipments.destroy');
    Route::post('/shipments/{shipment}/transport-orders', [TransportOrderController::class, 'store'])->whereUuid('shipment')->name('purchasing.transport-orders.store');
    Route::post('/shipments/{shipment}/apply-freight', [TransportOrderController::class, 'applyFreight'])->whereUuid('shipment')->middleware('right:gegevens.inkoopprijzen')->name('purchasing.shipments.apply-freight');
    Route::put('/transport-orders/{transportOrder}', [TransportOrderController::class, 'update'])->whereUuid('transportOrder')->name('purchasing.transport-orders.update');
    Route::delete('/transport-orders/{transportOrder}', [TransportOrderController::class, 'destroy'])->whereUuid('transportOrder')->middleware('right:inkoop.volledig')->name('purchasing.transport-orders.destroy');
    Route::get('/transport-orders/{transportOrder}/mail', [TransportOrderController::class, 'draft'])->whereUuid('transportOrder')->name('purchasing.transport-orders.draft');
    Route::post('/transport-orders/{transportOrder}/send', [TransportOrderController::class, 'send'])->whereUuid('transportOrder')->middleware('right:inkoop.versturen')->name('purchasing.transport-orders.send');
    Route::get('/transport-orders/{transportOrder}/pdf', [TransportOrderController::class, 'pdf'])->whereUuid('transportOrder')->name('purchasing.transport-orders.pdf');
    Route::get('/transport-orders/{transportOrder}/units', [TransportUnitsController::class, 'show'])->whereUuid('transportOrder')->name('purchasing.transport-orders.units.show');
    Route::put('/transport-orders/{transportOrder}/units', [TransportUnitsController::class, 'update'])->whereUuid('transportOrder')->name('purchasing.transport-orders.units.update');
    Route::post('/transport-orders/{transportOrder}/units/suggest', [TransportUnitsController::class, 'suggest'])->whereUuid('transportOrder')->name('purchasing.transport-orders.units.suggest');
    Route::post('/transport-units/stack', [TransportUnitsController::class, 'stack'])->name('purchasing.transport-units.stack');
    Route::get('/transport-orders/{transportOrder}/go', [GoController::class, 'show'])->whereUuid('transportOrder')->name('purchasing.transport-orders.go.show');
    Route::get('/transport-orders/{transportOrder}/go/label', [GoController::class, 'label'])->whereUuid('transportOrder')->name('purchasing.transport-orders.go.label');
    Route::put('/shipments/{shipment}/legs', ShipmentLegController::class)->whereUuid('shipment')->name('purchasing.shipments.legs');
    Route::post('/shipments/{shipment}/documents', [ShipmentDocumentController::class, 'store'])->whereUuid('shipment')->name('purchasing.shipments.documents.store');
    Route::get('/shipment-documents/{document}', [ShipmentDocumentController::class, 'show'])->whereUuid('document')->name('purchasing.shipment-documents.show');
    Route::put('/shipment-documents/{document}', [ShipmentDocumentController::class, 'update'])->whereUuid('document')->name('purchasing.shipment-documents.update');
    Route::delete('/shipment-documents/{document}', [ShipmentDocumentController::class, 'destroy'])->whereUuid('document')->name('purchasing.shipment-documents.destroy');
    Route::get('/orders/{order}/shipments', OrderShipmentsController::class)->whereUuid('order')->name('purchasing.orders.shipments');
});

// Registering and cancelling at GO! Express (TAK-0035) call GO! itself, so a lower limit.
Route::middleware(['auth:sanctum', 'throttle:20,1,go-express-orders', 'right:inkoop'])->prefix('purchasing')->group(function (): void {
    Route::post('/transport-orders/{transportOrder}/go/register', [GoController::class, 'register'])->whereUuid('transportOrder')->middleware('right:inkoop.versturen')->name('purchasing.transport-orders.go.register');
    Route::post('/transport-orders/{transportOrder}/go/cancel', [GoController::class, 'cancel'])->whereUuid('transportOrder')->name('purchasing.transport-orders.go.cancel');
});

// Ship tracking by AIS (TAK-0088): the connection is set in Beheer > Koppelingen, so it needs the right `instellingen`.
Route::middleware(['auth:sanctum', 'throttle:30,1,ais-stream', 'right:instellingen'])->prefix('admin/ais-stream')->group(function (): void {
    Route::get('/', [AisStreamController::class, 'show'])->name('admin.ais-stream.show');
    Route::put('/', [AisStreamController::class, 'update'])->name('admin.ais-stream.update');
    Route::post('/test', [AisStreamController::class, 'test'])->middleware('throttle:5,1,ais-stream-test')->name('admin.ais-stream.test');
});

// GO! Express link (TAK-0035): set in Beheer > Koppelingen, so it needs the right `instellingen`.
Route::middleware(['auth:sanctum', 'throttle:30,1,go-express', 'right:instellingen'])->prefix('admin/go-express')->group(function (): void {
    Route::get('/', [GoController::class, 'settings'])->name('admin.go-express.show');
    Route::put('/', [GoController::class, 'saveSettings'])->name('admin.go-express.update');
    Route::post('/test', [GoController::class, 'test'])->middleware('throttle:5,1,go-express-test')->name('admin.go-express.test');
});
