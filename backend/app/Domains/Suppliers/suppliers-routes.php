<?php

use App\Domains\Suppliers\Http\ArchiveSupplierController;
use App\Domains\Suppliers\Http\CheckSupplierVatController;
use App\Domains\Suppliers\Http\DeleteSupplierController;
use App\Domains\Suppliers\Http\ListSuppliersController;
use App\Domains\Suppliers\Http\LookupSupplierVatController;
use App\Domains\Suppliers\Http\RestoreSupplierController;
use App\Domains\Suppliers\Http\ShowSupplierController;
use App\Domains\Suppliers\Http\StoreSupplierController;
use App\Domains\Suppliers\Http\UpdateSupplierController;
use Illuminate\Support\Facades\Route;

/*
 * Suppliers (ADR 0023). Everything needs the right `voorraad`, as in the old application.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:inkoop'])->prefix('suppliers')->group(function (): void {
    Route::get('/', ListSuppliersController::class)->withoutMiddleware('right:inkoop')->middleware('right:inkoop|artikelen|voorraad')->name('suppliers.index');
    Route::post('/', StoreSupplierController::class)->name('suppliers.store');
    Route::get('/{supplier}', ShowSupplierController::class)->whereUuid('supplier')->name('suppliers.show');
    Route::put('/{supplier}', UpdateSupplierController::class)->whereUuid('supplier')->name('suppliers.update');
    Route::post('/{supplier}/archive', ArchiveSupplierController::class)->whereUuid('supplier')->name('suppliers.archive');
    Route::post('/{supplier}/restore', RestoreSupplierController::class)->whereUuid('supplier')->name('suppliers.restore');
    Route::delete('/{supplier}', DeleteSupplierController::class)->whereUuid('supplier')->middleware('right:inkoop.volledig')->name('suppliers.destroy');
});

// VIES: an outside service, so a limit of its own per user.
Route::middleware(['auth:sanctum', 'throttle:20,1,leveranciers-vies', 'right:inkoop'])->prefix('suppliers')->group(function (): void {
    Route::get('/vat-lookup', LookupSupplierVatController::class)->name('suppliers.vat-lookup');
    Route::post('/{supplier}/vat-check', CheckSupplierVatController::class)->whereUuid('supplier')->name('suppliers.vat-check');
});
