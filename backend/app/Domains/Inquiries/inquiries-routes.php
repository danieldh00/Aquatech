<?php

use App\Domains\Backups\Http\RequireSingleOrganisation;
use App\Domains\Inquiries\Http\InquiriesController;
use App\Domains\Inquiries\Http\InquiryLessonsController;
use App\Domains\Inquiries\Http\InquiryMailSetupController;
use App\Domains\Inquiries\Http\InquiryRepliesController;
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
    Route::get('/{inquiry}/files/{file}', [InquiryRepliesController::class, 'file'])->whereUuid(['inquiry', 'file'])->name('inquiries.file');
    Route::get('/{inquiry}/earlier', [InquiryLessonsController::class, 'earlier'])->whereUuid('inquiry')->name('inquiries.earlier');
    Route::put('/{inquiry}/lesson', [InquiryLessonsController::class, 'learn'])->whereUuid('inquiry')->name('inquiries.lesson.learn');
    Route::put('/{inquiry}/lesson/{lesson}', [InquiryLessonsController::class, 'link'])->whereUuid(['inquiry', 'lesson'])->name('inquiries.lesson.link');
    Route::delete('/{inquiry}/lesson', [InquiryLessonsController::class, 'unlink'])->whereUuid('inquiry')->name('inquiries.lesson.unlink');
    // Every reply is a mail to a customer: a limit of its own.
    Route::middleware('throttle:20,1,aanvragen-antwoord')->group(function (): void {
        Route::post('/{inquiry}/replies', [InquiryRepliesController::class, 'store'])->whereUuid('inquiry')->name('inquiries.replies.store');
        Route::post('/{inquiry}/replies/{message}/retry', [InquiryRepliesController::class, 'retry'])->whereUuid(['inquiry', 'message'])->name('inquiries.replies.retry');
    });
});

Route::middleware(['auth:sanctum', 'throttle:120,1,aanvragen', 'right:klanten'])->prefix('inquiry-lessons')->group(function (): void {
    Route::get('/', [InquiryLessonsController::class, 'index'])->name('inquiry-lessons.index');
    Route::put('/{lesson}', [InquiryLessonsController::class, 'update'])->whereUuid('lesson')->name('inquiry-lessons.update');
    Route::delete('/{lesson}', [InquiryLessonsController::class, 'destroy'])->whereUuid('lesson')->middleware('right:klanten.volledig')->name('inquiry-lessons.destroy');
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

// Beheer > Koppelingen > Websites: the mailboxes of the aanvragen (ADR 0193). Who links them can read what customers mail.
Route::middleware(['auth:sanctum', 'right:beheer'])->prefix('admin/inquiry-mail')->group(function (): void {
    Route::get('/', [InquiryMailSetupController::class, 'show'])->middleware('throttle:60,1')->name('inquiry-mail.show');
    Route::post('/setup', [InquiryMailSetupController::class, 'start'])->middleware(['throttle:10,60,inquiry-mail-setup', RequireSingleOrganisation::class])->name('inquiry-mail.setup.start');
    Route::middleware('throttle:30,1,inquiry-mail-setup-poll')->group(function (): void {
        Route::post('/setup/{id}/poll', [InquiryMailSetupController::class, 'poll'])->where('id', '[a-z0-9]{32}')->name('inquiry-mail.setup.poll');
        Route::delete('/setup/{id}', [InquiryMailSetupController::class, 'cancel'])->where('id', '[a-z0-9]{32}')->name('inquiry-mail.setup.cancel');
    });
});
