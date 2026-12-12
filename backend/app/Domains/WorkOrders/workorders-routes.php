<?php

use App\Domains\WorkOrders\Http\DeleteWorkOrderController;
use App\Domains\WorkOrders\Http\HoursController;
use App\Domains\WorkOrders\Http\InvoiceWorkOrderController;
use App\Domains\WorkOrders\Http\ListDeletedWorkOrdersController;
use App\Domains\WorkOrders\Http\ListWorkOrdersController;
use App\Domains\WorkOrders\Http\MaterialsController;
use App\Domains\WorkOrders\Http\RestoreWorkOrderController;
use App\Domains\WorkOrders\Http\ScheduleWorkOrderController;
use App\Domains\WorkOrders\Http\ShowWorkOrderController;
use App\Domains\WorkOrders\Http\StoreWorkOrderController;
use App\Domains\WorkOrders\Http\TimesheetController;
use App\Domains\WorkOrders\Http\UpdateWorkOrderController;
use App\Domains\WorkOrders\Http\WorkOrderStaffController;
use Illuminate\Support\Facades\Route;

/*
 * Work orders, booked hours and material, the timesheet (ADR 0080). Right `werkorders` and the module Werkorders;
 * planning, the deleted list and restoring need `planning` too, the invoice `facturen` and the module Facturen.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,werkorders', 'right:werkorders', 'module:werkorders'])->group(function (): void {
    Route::get('/workorders', ListWorkOrdersController::class)->name('workorders.index');
    Route::post('/workorders', StoreWorkOrderController::class)->name('workorders.store');
    Route::get('/workorders/{workOrder}', ShowWorkOrderController::class)->whereUuid('workOrder')->name('workorders.show');
    Route::put('/workorders/{workOrder}', UpdateWorkOrderController::class)->whereUuid('workOrder')->name('workorders.update');
    Route::delete('/workorders/{workOrder}', DeleteWorkOrderController::class)->whereUuid('workOrder')->name('workorders.destroy');
    Route::get('/workorder-staff', WorkOrderStaffController::class)->name('workorders.staff');

    Route::post('/workorders/{workOrder}/hours', [HoursController::class, 'store'])->whereUuid('workOrder')->name('workorders.hours.store');
    Route::put('/workorders/{workOrder}/hours/{entry}', [HoursController::class, 'update'])->whereUuid(['workOrder', 'entry'])->name('workorders.hours.update');
    Route::delete('/workorders/{workOrder}/hours/{entry}', [HoursController::class, 'destroy'])->whereUuid(['workOrder', 'entry'])->name('workorders.hours.destroy');
    Route::post('/workorders/{workOrder}/materials', [MaterialsController::class, 'store'])->whereUuid('workOrder')->name('workorders.materials.store');
    Route::put('/workorders/{workOrder}/materials/{entry}', [MaterialsController::class, 'update'])->whereUuid(['workOrder', 'entry'])->name('workorders.materials.update');
    Route::delete('/workorders/{workOrder}/materials/{entry}', [MaterialsController::class, 'destroy'])->whereUuid(['workOrder', 'entry'])->name('workorders.materials.destroy');

    Route::get('/worklog', [TimesheetController::class, 'show'])->name('worklog.show');
    Route::get('/worklog.xlsx', [TimesheetController::class, 'export'])->name('worklog.export');
});

Route::middleware(['auth:sanctum', 'throttle:60,1,werkorders-planning', 'right:planning', 'module:werkorders'])->group(function (): void {
    Route::post('/workorders/{workOrder}/schedule', ScheduleWorkOrderController::class)->whereUuid('workOrder')->name('workorders.schedule');
    Route::get('/workorders-deleted', ListDeletedWorkOrdersController::class)->name('workorders.deleted');
    Route::post('/workorders/{workOrderId}/restore', RestoreWorkOrderController::class)->whereUuid('workOrderId')->name('workorders.restore');
});

// The invoice: rights werkorders and facturen, both modules on.
Route::middleware(['auth:sanctum', 'throttle:20,1,werkorders-factuur', 'right:werkorders', 'right:facturen', 'module:werkorders', 'module:facturen'])->group(function (): void {
    Route::post('/workorders/{workOrder}/invoice', InvoiceWorkOrderController::class)->whereUuid('workOrder')->name('workorders.invoice');
});
