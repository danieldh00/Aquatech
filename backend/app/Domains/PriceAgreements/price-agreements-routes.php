<?php

use App\Domains\PriceAgreements\Http\DeletePriceGroupController;
use App\Domains\PriceAgreements\Http\ShowPriceAgreementsController;
use App\Domains\PriceAgreements\Http\StorePriceGroupController;
use App\Domains\PriceAgreements\Http\UpdatePriceGroupController;
use App\Domains\PriceAgreements\Http\UpdatePriceGroupRulesController;
use Illuminate\Support\Facades\Route;

/*
 * Prijsafspraken (ADR 0150, Melding: TAK-0043): price groups and the matrix, right `beheer`.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1,prijsafspraken', 'right:beheer'])->prefix('price-agreements')->group(function (): void {
    Route::get('/', ShowPriceAgreementsController::class)->name('price-agreements.show');
    Route::put('/rules', UpdatePriceGroupRulesController::class)->name('price-agreements.rules.update');
    Route::post('/groups', StorePriceGroupController::class)->name('price-agreements.groups.store');
    Route::patch('/groups/{group}', UpdatePriceGroupController::class)->whereUuid('group')->name('price-agreements.groups.update');
    Route::delete('/groups/{group}', DeletePriceGroupController::class)->whereUuid('group')->name('price-agreements.groups.destroy');
});
