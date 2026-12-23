<?php

use App\Domains\WorkOrders\Http\AppointmentController;
use App\Domains\WorkOrders\Http\ArchiveWorkOrdersController;
use App\Domains\WorkOrders\Http\CostingController;
use App\Domains\WorkOrders\Http\DeleteWorkOrderController;
use App\Domains\WorkOrders\Http\ExportPlanningController;
use App\Domains\WorkOrders\Http\ExportWorkOrderController;
use App\Domains\WorkOrders\Http\ExportWorkOrdersController;
use App\Domains\WorkOrders\Http\ExtrasController;
use App\Domains\WorkOrders\Http\HoursController;
use App\Domains\WorkOrders\Http\InvoiceWorkOrderController;
use App\Domains\WorkOrders\Http\LinkWorkOrderCustomersController;
use App\Domains\WorkOrders\Http\ListDeletedWorkOrdersController;
use App\Domains\WorkOrders\Http\ListWorkOrdersController;
use App\Domains\WorkOrders\Http\MaterialsController;
use App\Domains\WorkOrders\Http\MyDayController;
use App\Domains\WorkOrders\Http\PhotosController;
use App\Domains\WorkOrders\Http\PublicAppointmentController;
use App\Domains\WorkOrders\Http\PurgeWorkOrderController;
use App\Domains\WorkOrders\Http\RefreshWorkOrderController;
use App\Domains\WorkOrders\Http\RestoreWorkOrderController;
use App\Domains\WorkOrders\Http\ScheduleWorkOrderController;
use App\Domains\WorkOrders\Http\ShowWorkOrderController;
use App\Domains\WorkOrders\Http\StockPanelController;
use App\Domains\WorkOrders\Http\StoreWorkOrderController;
use App\Domains\WorkOrders\Http\TimesheetController;
use App\Domains\WorkOrders\Http\UpdateWorkOrderController;
use App\Domains\WorkOrders\Http\WorkOrderResultsController;
use App\Domains\WorkOrders\Http\WorkOrderSourcesController;
use App\Domains\WorkOrders\Http\WorkOrderStaffController;
use Illuminate\Support\Facades\Route;

/*
 * Work orders, booked hours and material, the timesheet (ADR 0080). Right `werkorders` and the module Werkorders;
 * planning, the appointment link, the deleted list and restoring need `planning` too, the invoice `facturen` and the module Facturen.
 */
// A photo list loads many thumbnails at once: reading a picture has its own, wider limit.
Route::middleware(['auth:sanctum', 'throttle:600,1,werkorders-foto-lezen', 'right:werkorders', 'module:werkorders'])->group(function (): void {
    Route::get('/workorders/{workOrder}/photos/{photo}', [PhotosController::class, 'show'])->whereUuid(['workOrder', 'photo'])->name('workorders.photos.show');
});

Route::middleware(['auth:sanctum', 'throttle:120,1,werkorders', 'right:werkorders', 'module:werkorders'])->group(function (): void {
    Route::get('/workorders', ListWorkOrdersController::class)->name('workorders.index');
    Route::get('/workorders.xlsx', ExportWorkOrdersController::class)->name('workorders.export');
    Route::post('/workorders', StoreWorkOrderController::class)->name('workorders.store');
    Route::get('/workorders/{workOrder}', ShowWorkOrderController::class)->whereUuid('workOrder')->name('workorders.show');
    Route::put('/workorders/{workOrder}', UpdateWorkOrderController::class)->whereUuid('workOrder')->name('workorders.update');
    Route::delete('/workorders/{workOrder}', DeleteWorkOrderController::class)->whereUuid('workOrder')->middleware('right:werkorders.volledig')->name('workorders.destroy');
    Route::get('/workorders/{workOrder}.xlsx', ExportWorkOrderController::class)->whereUuid('workOrder')->name('workorders.export-one');
    Route::post('/workorders/{workOrder}/rezones', [RefreshWorkOrderController::class, 'zones'])->whereUuid('workOrder')->middleware('throttle:10,1,werkorders-opnieuw')->name('workorders.rezones');
    Route::post('/workorders/{workOrder}/rematerials', [RefreshWorkOrderController::class, 'materials'])->whereUuid('workOrder')->middleware('throttle:10,1,werkorders-opnieuw')->name('workorders.rematerials');
    Route::get('/workorders/{workOrder}/stock', StockPanelController::class)->whereUuid('workOrder')->name('workorders.stock');
    Route::get('/workorder-staff', WorkOrderStaffController::class)->name('workorders.staff');

    Route::post('/workorders/{workOrder}/hours', [HoursController::class, 'store'])->whereUuid('workOrder')->name('workorders.hours.store');
    Route::put('/workorders/{workOrder}/hours/{entry}', [HoursController::class, 'update'])->whereUuid(['workOrder', 'entry'])->name('workorders.hours.update');
    Route::delete('/workorders/{workOrder}/hours/{entry}', [HoursController::class, 'destroy'])->whereUuid(['workOrder', 'entry'])->name('workorders.hours.destroy');
    Route::post('/workorders/{workOrder}/materials', [MaterialsController::class, 'store'])->whereUuid('workOrder')->name('workorders.materials.store');
    Route::put('/workorders/{workOrder}/materials/{entry}', [MaterialsController::class, 'update'])->whereUuid(['workOrder', 'entry'])->name('workorders.materials.update');
    Route::delete('/workorders/{workOrder}/materials/{entry}', [MaterialsController::class, 'destroy'])->whereUuid(['workOrder', 'entry'])->name('workorders.materials.destroy');

    // Meerwerk (ADR 0170): anyone who works on the work order adds and sends, only the administrator decides.
    Route::get('/workorders/{workOrder}/extras', [ExtrasController::class, 'index'])->whereUuid('workOrder')->name('workorders.extras.index');
    Route::get('/workorders/{workOrder}/extras/articles', [ExtrasController::class, 'articles'])->whereUuid('workOrder')->name('workorders.extras.articles');
    Route::post('/workorders/{workOrder}/extras', [ExtrasController::class, 'store'])->whereUuid('workOrder')->name('workorders.extras.store');
    Route::put('/workorders/{workOrder}/extras/{extra}', [ExtrasController::class, 'update'])->whereUuid(['workOrder', 'extra'])->name('workorders.extras.update');
    Route::delete('/workorders/{workOrder}/extras/{extra}', [ExtrasController::class, 'destroy'])->whereUuid(['workOrder', 'extra'])->name('workorders.extras.destroy');
    Route::post('/workorders/{workOrder}/extras/submit', [ExtrasController::class, 'submit'])->whereUuid('workOrder')->name('workorders.extras.submit');
    Route::post('/workorders/{workOrder}/extras/decide', [ExtrasController::class, 'decide'])->whereUuid('workOrder')->middleware('right:gegevens.nacalculatie')->name('workorders.extras.decide');

    // What a new work order can be made from: numbers, names and dates, no amounts.
    Route::get('/workorder-sources/quotes', [WorkOrderSourcesController::class, 'quotes'])->middleware(['right:werkorders.bewerken', 'right:offertes.inzien'])->name('workorders.sources.quotes');
    Route::get('/workorder-sources/orders', [WorkOrderSourcesController::class, 'orders'])->middleware(['right:werkorders.bewerken', 'right:verkooporders.inzien'])->name('workorders.sources.orders');

    Route::get('/my-day', MyDayController::class)->name('workorders.my-day');

    Route::get('/workorders/{workOrder}/photos', [PhotosController::class, 'index'])->whereUuid('workOrder')->name('workorders.photos.index');
    Route::patch('/workorders/{workOrder}/photos/{photo}', [PhotosController::class, 'update'])->whereUuid(['workOrder', 'photo'])->name('workorders.photos.update');
    Route::delete('/workorders/{workOrder}/photos/{photo}', [PhotosController::class, 'destroy'])->whereUuid(['workOrder', 'photo'])->name('workorders.photos.destroy');

    Route::get('/worklog', [TimesheetController::class, 'show'])->name('worklog.show');
    Route::get('/worklog.xlsx', [TimesheetController::class, 'export'])->name('worklog.export');
});

// Nacalculatie and result per project (ADR 0084, 0170): purchase prices and the cost per hour, so its own right on top of `werkorders`.
Route::middleware(['auth:sanctum', 'throttle:60,1,werkorders-nacalculatie', 'right:werkorders', 'right:gegevens.nacalculatie', 'module:werkorders'])->group(function (): void {
    Route::get('/workorders/{workOrder}/costing', [CostingController::class, 'show'])->whereUuid('workOrder')->name('workorders.costing');
    Route::get('/workorders/{workOrder}/costing.xlsx', [CostingController::class, 'export'])->whereUuid('workOrder')->name('workorders.costing.export');
    Route::post('/workorders/{workOrder}/costing/preview', [CostingController::class, 'preview'])->whereUuid('workOrder')->withoutMiddleware('throttle:60,1,werkorders-nacalculatie')->middleware('throttle:240,1,werkorders-nacalculatie-voorbeeld')->name('workorders.costing.preview');
    Route::put('/workorders/{workOrder}/costing', [CostingController::class, 'update'])->whereUuid('workOrder')->name('workorders.costing.update');
    Route::post('/workorders/{workOrder}/costing/finalize', [CostingController::class, 'finalize'])->whereUuid('workOrder')->name('workorders.costing.finalize');
    Route::get('/workorders-results', [WorkOrderResultsController::class, 'index'])->name('workorders-results.index');
    Route::put('/workorders-results/owner', [WorkOrderResultsController::class, 'owner'])->name('workorders-results.owner');
    Route::get('/workorders-results.xlsx', [WorkOrderResultsController::class, 'export'])->name('workorders-results.export');
});

Route::middleware(['auth:sanctum', 'throttle:60,1,werkorders-planning', 'right:planning', 'module:werkorders'])->group(function (): void {
    Route::post('/workorders/{workOrder}/schedule', ScheduleWorkOrderController::class)->whereUuid('workOrder')->name('workorders.schedule');
    Route::get('/workorders-deleted', ListDeletedWorkOrdersController::class)->name('workorders.deleted');
    Route::get('/planning.xlsx', ExportPlanningController::class)->name('planning.export');
    Route::post('/workorders/{workOrderId}/restore', RestoreWorkOrderController::class)->whereUuid('workOrderId')->name('workorders.restore');
    Route::post('/workorders/{workOrder}/share', [AppointmentController::class, 'share'])->whereUuid('workOrder')->name('workorders.share');
    Route::delete('/workorders/{workOrder}/share', [AppointmentController::class, 'unshare'])->whereUuid('workOrder')->name('workorders.unshare');
    Route::get('/workorders/{workOrder}/appointment-mail', [AppointmentController::class, 'draft'])->whereUuid('workOrder')->middleware('right:planning.bewerken')->name('workorders.appointment-mail');
});

// Wiping for good (a request under the privacy law): only the administrator.
Route::middleware(['auth:sanctum', 'throttle:20,1,werkorders-wissen', 'right:systeem.volledig', 'module:werkorders'])->group(function (): void {
    Route::delete('/admin/workorders/{workOrderId}', PurgeWorkOrderController::class)->whereUuid('workOrderId')->name('workorders.purge');
});

// Uploading photos: a phone sends at most 30 a minute per user.
Route::middleware(['auth:sanctum', 'throttle:30,1,werkorders-fotos', 'right:werkorders', 'module:werkorders'])->group(function (): void {
    Route::post('/workorders/{workOrder}/photos', [PhotosController::class, 'store'])->whereUuid('workOrder')->name('workorders.photos.store');
});

// Mailing the appointment: 30 an hour per user.
Route::middleware(['auth:sanctum', 'throttle:30,60,werkorders-afspraakmail', 'right:planning', 'module:werkorders'])->group(function (): void {
    Route::post('/workorders/{workOrder}/send', [AppointmentController::class, 'send'])->whereUuid('workOrder')->name('workorders.send');
});

/*
 * The appointment page without an account (ADR 0081): the token in the header X-Afspraak-Token. Per visitor 30 views and
 * 10 answers a minute; the module Werkorders off closes it too.
 */
Route::prefix('public/appointment')->middleware('module:werkorders')->group(function (): void {
    Route::get('/', [PublicAppointmentController::class, 'show'])->middleware('throttle:30,1,afspraak-lezen')->name('public.appointment.show');
    Route::post('/respond', [PublicAppointmentController::class, 'respond'])->middleware('throttle:10,1,afspraak-reageren')->name('public.appointment.respond');
});

// The archive: rights werkorders and beheer.
Route::middleware(['auth:sanctum', 'throttle:20,1,werkorders-archief', 'right:werkorders', 'right:systeem.volledig', 'module:werkorders'])->group(function (): void {
    Route::post('/workorders/archive', ArchiveWorkOrdersController::class)->name('workorders.archive');
});

// Linking by name needs the right to see customers as well.
Route::middleware(['auth:sanctum', 'throttle:10,1,werkorders-koppelen', 'right:werkorders', 'right:klanten', 'module:werkorders'])->group(function (): void {
    Route::post('/workorders/link-customers', LinkWorkOrderCustomersController::class)->name('workorders.link-customers');
});

// The invoice: rights werkorders and facturen, both modules on.
Route::middleware(['auth:sanctum', 'throttle:20,1,werkorders-factuur', 'right:werkorders', 'right:facturen', 'module:werkorders', 'module:facturen'])->group(function (): void {
    Route::post('/workorders/{workOrder}/invoice', InvoiceWorkOrderController::class)->whereUuid('workOrder')->name('workorders.invoice');
});
