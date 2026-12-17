<?php

use App\Domains\Webshop\Storefront\BrowsePageController;
use App\Domains\Webshop\Storefront\LiveBrowsePageController;
use App\Domains\Webshop\Storefront\LiveProductPageController;
use App\Domains\Webshop\Storefront\LiveSearchPageController;
use App\Domains\Webshop\Storefront\OldShopPage;
use App\Domains\Webshop\Storefront\ProductPageController;
use App\Domains\Webshop\Storefront\SearchPageController;
use Illuminate\Support\Facades\Route;

/*
 * Shop pages drawn by Vue with Inertia SSR (ADR 0154). Loaded without the `web` and `api` groups: no session, no
 * cookies of our own, no CSRF. The old storefront keeps the visitor's state; these routes only render.
 */
$segments = ['slug' => '[A-Za-z0-9][A-Za-z0-9._~-]*', 'pack' => '[A-Za-z0-9][A-Za-z0-9._~-]*'];

// Test address next to the real page (Melding: TAK-0151): always drawn with SSR.
Route::get('/test/product/{slug}/{pack?}', ProductPageController::class)->where($segments);

// The real product page (Melding: TAK-0154): SSR while the switch `shopVueProduct` is on, else the old storefront.
// Every other request under /product/ (other methods, other paths) goes to the old storefront unchanged.
Route::get('/product/{slug}/{pack?}', LiveProductPageController::class)->where($segments);
Route::any('/product/{rest?}', OldShopPage::class)->where('rest', '.*');

// Main category and category pages (Melding: TAK-0155): the test addresses always draw with SSR; the real addresses
// only while the switch `shopVueBrowse` is on. Every other request under /groep/ and /categorie/ goes to the old storefront.
foreach (['groep', 'categorie'] as $kind) {
    Route::get('/test/'.$kind.'/{slug}', BrowsePageController::class)->where($segments)->defaults('kind', $kind);
    Route::get('/'.$kind.'/{slug}', LiveBrowsePageController::class)->where($segments)->defaults('kind', $kind);
    Route::any('/'.$kind.'/{rest?}', OldShopPage::class)->where('rest', '.*');
}

// The search page (Melding: TAK-0158): /test/zoeken/ always with SSR, /zoeken/ only while the switch `shopVueSearch` is
// on. Every other request under /zoeken/ (the suggestions at /zoeken/suggesties/, other methods) goes to the old storefront.
Route::get('/test/zoeken', SearchPageController::class);
Route::get('/zoeken', LiveSearchPageController::class);
Route::any('/zoeken/{rest?}', OldShopPage::class)->where('rest', '.*');
