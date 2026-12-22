<?php

use App\Domains\Orderpick\Http\GoLabelController;
use App\Domains\Orderpick\Http\ListBackordersController;
use App\Domains\Orderpick\Http\ListPickOrdersController;
use App\Domains\Orderpick\Http\PackingSlipController;
use App\Domains\Orderpick\Http\PickingStatusController;
use App\Domains\Orderpick\Http\PickOrderController;
use App\Domains\Orderpick\Http\PrePickSlipsController;
use App\Domains\Orderpick\Http\ShipmentLabelController;
use App\Domains\Orderpick\Http\ShowDpdController;
use App\Domains\Orderpick\Http\ShowPickOrderController;
use App\Domains\Orderpick\Http\TestDpdController;
use App\Domains\Orderpick\Http\UpdateDpdController;
use App\Domains\Orderpick\Http\UpdateShipmentTrackingController;
use Illuminate\Support\Facades\Route;

/*
 * Orderpick (ADR 0055): the orders to pick, one order, the pick itself (one shipment), the packing slip and the label
 * of a shipment. Right `orderpick` (role Picker; beheerders have it too), module `orderpick`. The picker never gets
 * prices or the address in JSON; the address is only on the packing slip and the label.
 * DPD (ADR 0056): the connection in Beheer > Koppelingen, right `instellingen`.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,orderpick', 'right:magazijn', 'module:orderpick'])->prefix('orderpick')->group(function (): void {
    Route::get('/orders', ListPickOrdersController::class)->name('orderpick.orders.index');
    Route::get('/orders/{order}', ShowPickOrderController::class)->whereUuid('order')->name('orderpick.orders.show');
    Route::post('/orders/{order}/picking/{action}', PickingStatusController::class)->whereUuid('order')->whereIn('action', ['start', 'cancel', 'finish'])->name('orderpick.orders.picking');
    Route::post('/orders/{order}/pick', PickOrderController::class)->whereUuid('order')->name('orderpick.orders.pick');
    Route::get('/orders/{order}/go', [GoLabelController::class, 'show'])->whereUuid('order')->name('orderpick.orders.go.show');
    Route::post('/orders/{order}/go/prepare', [GoLabelController::class, 'prepare'])->whereUuid('order')->name('orderpick.orders.go.prepare');
    Route::put('/orders/{order}/shipments/{shipment}/tracking', UpdateShipmentTrackingController::class)->whereUuid(['order', 'shipment'])->name('orderpick.tracking');
});

// PDFs and labels: a tighter limit (a label is a paid parcel at DPD; the lock and the stored label stop doubles).
Route::middleware(['auth:sanctum', 'throttle:30,1,orderpick-documents', 'right:magazijn', 'module:orderpick'])->prefix('orderpick')->group(function (): void {
    Route::get('/orders/{order}/shipments/{shipment}/packing-slip.pdf', PackingSlipController::class)->whereUuid(['order', 'shipment'])->name('orderpick.packing-slip');
    Route::post('/packing-slips', PrePickSlipsController::class)->name('orderpick.packing-slips');
    Route::post('/orders/{order}/go', [GoLabelController::class, 'register'])->whereUuid('order')->middleware('right:magazijn.labels')->name('orderpick.orders.go.register');
    Route::get('/orders/{order}/go/label', [GoLabelController::class, 'label'])->whereUuid('order')->name('orderpick.orders.go.label');
    Route::post('/orders/{order}/shipments/{shipment}/label', ShipmentLabelController::class)->whereUuid(['order', 'shipment'])->middleware('right:magazijn.labels')->name('orderpick.label');
});

Route::middleware(['auth:sanctum', 'throttle:60,1,backorders', 'right:voorraad|verkooporders'])->get('/orderpick/backorders', ListBackordersController::class)->name('orderpick.backorders');

Route::middleware(['auth:sanctum', 'throttle:30,1,dpd', 'right:instellingen'])->prefix('admin/dpd')->group(function (): void {
    Route::get('/', ShowDpdController::class)->name('admin.dpd.show');
    Route::put('/', UpdateDpdController::class)->name('admin.dpd.update');
    Route::post('/test', TestDpdController::class)->name('admin.dpd.test');
});
