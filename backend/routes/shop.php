<?php

use App\Domains\Webshop\Storefront\ProductPageController;
use Illuminate\Support\Facades\Route;

/*
 * Shop pages drawn by Vue with Inertia SSR (ADR 0154). Loaded without the `web` and `api` groups: no session, no
 * cookies of our own, no CSRF. The old storefront keeps the visitor's state; these routes only render.
 * /test/product/... is the test address next to the real /product/ page (Melding: TAK-0151): removing this
 * route (and its nginx location) undoes the test.
 */
Route::get('/test/product/{slug}/{pack?}', ProductPageController::class)
    ->where(['slug' => '[A-Za-z0-9][A-Za-z0-9._~-]*', 'pack' => '[A-Za-z0-9][A-Za-z0-9._~-]*']);
