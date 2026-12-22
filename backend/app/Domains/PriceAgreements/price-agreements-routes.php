<?php

use App\Domains\PriceAgreements\Http\AssignSignUpController;
use App\Domains\PriceAgreements\Http\CheckCustomerPricesController;
use App\Domains\PriceAgreements\Http\DeletePriceGroupController;
use App\Domains\PriceAgreements\Http\ListSignUpsController;
use App\Domains\PriceAgreements\Http\ShowCustomerPriceAgreementsController;
use App\Domains\PriceAgreements\Http\ShowPriceAgreementsController;
use App\Domains\PriceAgreements\Http\StorePriceGroupController;
use App\Domains\PriceAgreements\Http\UpdateCustomerPriceAgreementsController;
use App\Domains\PriceAgreements\Http\UpdatePriceGroupController;
use App\Domains\PriceAgreements\Http\UpdatePriceGroupRulesController;
use Illuminate\Support\Facades\Route;

/*
 * Prijsafspraken (ADR 0150, Melding: TAK-0043): price groups and the matrix, right `beheer`.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1,prijsafspraken', 'right:instellingen'])->prefix('price-agreements')->group(function (): void {
    Route::get('/', ShowPriceAgreementsController::class)->name('price-agreements.show');
    Route::put('/rules', UpdatePriceGroupRulesController::class)->name('price-agreements.rules.update');
    Route::post('/groups', StorePriceGroupController::class)->name('price-agreements.groups.store');
    Route::patch('/groups/{group}', UpdatePriceGroupController::class)->whereUuid('group')->name('price-agreements.groups.update');
    Route::delete('/groups/{group}', DeletePriceGroupController::class)->whereUuid('group')->middleware('right:instellingen.volledig')->name('price-agreements.groups.destroy');
    // Klanten > Nieuwe aanmeldingen: business sign-ups waiting for a price group.
    Route::get('/sign-ups', ListSignUpsController::class)->name('price-agreements.sign-ups');
    Route::post('/sign-ups/{customer}', AssignSignUpController::class)->whereUuid('customer')->name('price-agreements.sign-ups.assign');
});

// The Prijsafspraken block on the customer card (price group, custom agreements, check table), right `beheer`.
Route::middleware(['auth:sanctum', 'throttle:60,1,prijsafspraken-klant', 'right:instellingen'])->prefix('customers/{customer}')->whereUuid('customer')->group(function (): void {
    Route::get('/price-agreements', ShowCustomerPriceAgreementsController::class)->name('customers.price-agreements.show');
    Route::put('/price-agreements', UpdateCustomerPriceAgreementsController::class)->name('customers.price-agreements.update');
    Route::post('/price-check', CheckCustomerPricesController::class)->name('customers.price-check');
});
