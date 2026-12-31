<?php

use App\Domains\Backups\Http\RequireSingleOrganisation;
use App\Domains\Inquiries\Http\InquiriesController;
use App\Domains\Inquiries\Http\ReceiveInquiryController;
use App\Domains\Inquiries\Http\SiteTokenController;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\Sites\RequireServiceToken;
use App\Domains\Inquiries\Sites\RequireShopToken;
use Illuminate\Support\Facades\Route;

/*
 * Aanvragen (ADR 0191): what visitors ask through the contact form of a site. Reading needs `klanten.inzien`, handling
 * `klanten.bewerken`. They arrive through the form of the webshop (Webshop\Http\Contact)
 * or from another site with its own token (Melding: TAK-0622); that token can only add an aanvraag.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,aanvragen', 'right:klanten'])->prefix('inquiries')->group(function (): void {
    Route::get('/', [InquiriesController::class, 'index'])->name('inquiries.index');
    Route::get('/{inquiry}', [InquiriesController::class, 'show'])->whereUuid('inquiry')->name('inquiries.show');
    Route::put('/{inquiry}', [InquiriesController::class, 'update'])->whereUuid('inquiry')->name('inquiries.update');
    Route::get('/{inquiry}/photo', [InquiriesController::class, 'photo'])->whereUuid('inquiry')->name('inquiries.photo');
});

Route::post('site-inquiries/'.Inquiry::SHOP, ReceiveInquiryController::class)->defaults('site', Inquiry::SHOP)
    ->middleware(RequireShopToken::class)->name('site-inquiries.shop');
Route::post('site-inquiries/'.Inquiry::SERVICE, ReceiveInquiryController::class)->defaults('site', Inquiry::SERVICE)
    ->middleware(RequireServiceToken::class)->name('site-inquiries.service');

Route::middleware(['auth:sanctum', 'right:beheer'])->prefix('admin/inquiry-tokens')->group(function (): void {
    Route::get('/{site}', [SiteTokenController::class, 'show'])->whereIn('site', array_keys(Inquiry::SITES))->middleware('throttle:60,1')->name('inquiry-tokens.show');
    Route::post('/{site}', [SiteTokenController::class, 'store'])->whereIn('site', array_keys(Inquiry::SITES))
        ->middleware(['throttle:6,1,inquiry-tokens', RequireSingleOrganisation::class])->name('inquiry-tokens.create');
});
