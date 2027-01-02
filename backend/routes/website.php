<?php

use App\Domains\Mail\Http\ShowMailLogoController;
use App\Domains\Website\Forms\AddressController;
use App\Domains\Website\Forms\ContactController;
use App\Domains\Website\Http\HandleInertiaRequests;
use App\Domains\Website\Pages\DatabasePages;
use App\Domains\Website\Pages\DraftController;
use App\Domains\Website\Pages\ImageController;
use App\Domains\Website\Pages\LocationAddress;
use App\Domains\Website\Pages\OldAddressController;
use App\Domains\Website\Pages\OldLinks;
use App\Domains\Website\Pages\PageCache;
use App\Domains\Website\Pages\PageController;
use App\Domains\Website\Pages\SitemapController;
use App\Domains\Website\Pages\VerificationFileController;
use App\Domains\Website\Statistics\ContactClickController;
use App\Domains\Website\Statistics\CookieController;
use App\Domains\Website\Statistics\VisitController;
use Illuminate\Support\Facades\Route;

/*
 * The public addresses of aquatechservice.nl (ADR 0196). Loaded once for each name in `website.hosts`, before the shop. They must not
 * change: search engines and other sites link to them. No session and no cookies, so that every page can come from the cache.
 */
Route::middleware([PageCache::class, HandleInertiaRequests::class])->group(static function (): void {
    foreach (['/', '/over-ons', '/diensten', '/projecten', '/levering-producten', '/contact', '/offerte-aanvragen', '/sitemap', '/'.DatabasePages::THANKS] as $path) {
        Route::get($path, PageController::class);
    }
    Route::get('/diensten/{slug}', PageController::class);
    Route::get('/project/{slug}', PageController::class);
    Route::get('/'.LocationAddress::FOLDER.'/{slug}', PageController::class);
    Route::get('/sitemap.xml', SitemapController::class);
});

// A draft, for who got its address in the Hub.
Route::get('/concept/{page}', DraftController::class)->middleware(['throttle:60,1', 'signed:relative', HandleInertiaRequests::class])->name('draft');

// Redirects of the old site.
Route::redirect('/login', rtrim(config()->string('app.url'), '/').'/app/'); // The website is managed in the Hub.
foreach (OldLinks::REDIRECTS as $from => $to) {
    Route::redirect($from, $to);
}
Route::get('/'.LocationAddress::OLD_FOLDER.'/{slug}', OldAddressController::class);

// Proof for Google that Search Console may show this site.
Route::get('/{file}', VerificationFileController::class)->where('file', 'google[\w-]+\.html');

// The contact form and the quote form.
Route::get(AddressController::PATH, AddressController::class);
Route::post(ContactController::PATH, ContactController::class);

// What browsers tell about a visit: a page, the answer to the cookie notice, a click on the phone number or WhatsApp.
Route::post(VisitController::PATH, VisitController::class);
Route::post(CookieController::PATH, CookieController::class);
Route::post(ContactClickController::PATH, ContactClickController::class);

// Uploaded images; the web server has the ones of the old site itself.
Route::get('/storage/images/{file}', ImageController::class)->where('file', '[\w(][\w .()-]*\.(jpg|jpeg|png|webp|gif)');

// The logo in the mails from the mailbox of the website.
Route::get('/storage/mail-logo/{hash}.png', ShowMailLogoController::class)->where('hash', '[a-f0-9]{40}');

// Anything else is not on this site. Without this the addresses of the shop would answer here too.
Route::any('/{anything}', static fn () => abort(404))->where('anything', '.*');
