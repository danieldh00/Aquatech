<?php

use App\Domains\Inquiries\Http\InquiriesController;
use Illuminate\Support\Facades\Route;

/*
 * Aanvragen (ADR 0191): what visitors ask through the contact form of a site. Reading needs `klanten.inzien`, handling
 * `klanten.bewerken`. They arrive through the form itself (Webshop\Http\Contact), never through these routes.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,aanvragen', 'right:klanten'])->prefix('inquiries')->group(function (): void {
    Route::get('/', [InquiriesController::class, 'index'])->name('inquiries.index');
    Route::get('/{inquiry}', [InquiriesController::class, 'show'])->whereUuid('inquiry')->name('inquiries.show');
    Route::put('/{inquiry}', [InquiriesController::class, 'update'])->whereUuid('inquiry')->name('inquiries.update');
});
