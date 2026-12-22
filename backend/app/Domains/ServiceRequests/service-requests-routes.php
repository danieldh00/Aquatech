<?php

use App\Domains\ServiceRequests\Http\PortalServiceRequestsController;
use App\Domains\ServiceRequests\Http\SeasonRemindersController;
use App\Domains\ServiceRequests\Http\ServiceRequestsController;
use Illuminate\Support\Facades\Route;

/*
 * Meldingen (ADR 0100). The customer in Mijn portaal (right and module `portaal`); staff with the right `werkorders`.
 * Making a melding has its own small limit, reading a photo a wider one (a melding shows its thumbnails).
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,portaal', 'right:portaal', 'module:portaal', 'module:meldingen'])->prefix('portal/requests')->group(function (): void {
    Route::get('/', [PortalServiceRequestsController::class, 'index'])->name('portal.requests');
    Route::get('/{id}', [PortalServiceRequestsController::class, 'show'])->whereUuid('id')->name('portal.requests.show');
    Route::delete('/{id}/photos/{photo}', [PortalServiceRequestsController::class, 'removePhoto'])->whereUuid(['id', 'photo'])->name('portal.requests.photos.remove');
    Route::post('/{id}/withdraw', [PortalServiceRequestsController::class, 'withdraw'])->whereUuid('id')->name('portal.requests.withdraw');
});

Route::middleware(['auth:sanctum', 'throttle:10,60,portaal-melding', 'right:portaal', 'module:portaal', 'module:meldingen'])->prefix('portal/requests')->group(function (): void {
    Route::post('/', [PortalServiceRequestsController::class, 'store'])->name('portal.requests.store');
});

Route::middleware(['auth:sanctum', 'throttle:60,60,portaal-melding-foto', 'right:portaal', 'module:portaal', 'module:meldingen'])->prefix('portal/requests')->group(function (): void {
    Route::post('/{id}/photos', [PortalServiceRequestsController::class, 'addPhoto'])->whereUuid('id')->name('portal.requests.photos');
});

Route::middleware(['auth:sanctum', 'throttle:600,1,melding-foto', 'right:portaal', 'module:portaal', 'module:meldingen'])->group(function (): void {
    Route::get('portal/requests/{id}/photos/{photo}', [PortalServiceRequestsController::class, 'photo'])->whereUuid(['id', 'photo'])->name('portal.requests.photo');
});

Route::middleware(['auth:sanctum', 'throttle:120,1,meldingen', 'right:werkorders', 'module:meldingen'])->prefix('service-requests')->group(function (): void {
    Route::get('/', [ServiceRequestsController::class, 'index'])->name('service-requests');
    Route::get('/{id}', [ServiceRequestsController::class, 'show'])->whereUuid('id')->name('service-requests.show');
    Route::put('/{id}', [ServiceRequestsController::class, 'update'])->whereUuid('id')->name('service-requests.update');
    Route::post('/{id}/workorder', [ServiceRequestsController::class, 'toWorkOrder'])->whereUuid('id')->middleware('module:werkorders')->name('service-requests.workorder');
});

Route::middleware(['auth:sanctum', 'throttle:600,1,melding-foto', 'right:werkorders', 'module:meldingen'])->group(function (): void {
    Route::get('service-requests/{id}/photos/{photo}', [ServiceRequestsController::class, 'photo'])->whereUuid(['id', 'photo'])->name('service-requests.photo');
});

// Seizoensherinneringen (ADR 0102): the reminders in Beheer, and in Mijn portaal what is due plus the switch for the mails.
Route::middleware(['auth:sanctum', 'throttle:60,1,seizoensherinneringen', 'right:instellingen'])->prefix('admin/season-reminders')->group(function (): void {
    Route::get('/', [SeasonRemindersController::class, 'show'])->name('season-reminders.show');
    Route::put('/', [SeasonRemindersController::class, 'update'])->name('season-reminders.update');
});

Route::middleware(['auth:sanctum', 'throttle:60,1,portaal-seizoen', 'right:portaal', 'module:portaal'])->prefix('portal/season')->group(function (): void {
    Route::get('/', [SeasonRemindersController::class, 'portal'])->name('portal.season');
    Route::put('/', [SeasonRemindersController::class, 'subscribe'])->name('portal.season.subscribe');
});
