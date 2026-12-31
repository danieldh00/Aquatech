<?php

use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\Sites\RequireServiceToken;
use App\Domains\SiteFigures\Http\SiteFiguresController;
use Illuminate\Support\Facades\Route;

// Figures of the website Aquatechservice (ADR 0195). The token of the site can only write them.
Route::put('site-figures/'.Inquiry::SERVICE, [SiteFiguresController::class, 'store'])->defaults('site', Inquiry::SERVICE)
    ->middleware(RequireServiceToken::class)->name('site-figures.store');
Route::get('site-figures', [SiteFiguresController::class, 'show'])->middleware(['auth:sanctum', 'throttle:60,1,site-figures', 'right:rapportages.inzien'])->name('site-figures.show');
