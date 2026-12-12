<?php

use App\Domains\Adres\Http\LookupAddressController;
use Illuminate\Support\Facades\Route;

/*
 * Address lookup (PDOK/BAG) for the address fields: every signed-in user, a limit per user because it calls an
 * outside service.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1,adres-zoeken'])->get('/address-lookup', LookupAddressController::class)->name('address.lookup');
