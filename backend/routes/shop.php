<?php

use App\Domains\Webshop\Storefront\AccountPageController;
use App\Domains\Webshop\Storefront\BrowsePageController;
use App\Domains\Webshop\Storefront\CartPageController;
use App\Domains\Webshop\Storefront\CmsPageController;
use App\Domains\Webshop\Storefront\ContactPageController;
use App\Domains\Webshop\Storefront\EmailChangePageController;
use App\Domains\Webshop\Storefront\Forms\CheckoutFormController;
use App\Domains\Webshop\Storefront\Forms\GuestAccountFormController;
use App\Domains\Webshop\Storefront\Forms\OrderFormController;
use App\Domains\Webshop\Storefront\Forms\OrderPaymentFormController;
use App\Domains\Webshop\Storefront\Forms\PackingSlipFormController;
use App\Domains\Webshop\Storefront\Forms\PlannerCartController;
use App\Domains\Webshop\Storefront\Forms\PlannerSignupController;
use App\Domains\Webshop\Storefront\Forms\ProjectListFormController;
use App\Domains\Webshop\Storefront\Forms\ReturnFormController;
use App\Domains\Webshop\Storefront\Forms\ShopAccountFormController;
use App\Domains\Webshop\Storefront\Forms\ShopCartFormController;
use App\Domains\Webshop\Storefront\Forms\ShopContactFormController;
use App\Domains\Webshop\Storefront\Forms\ShopQuoteFormController;
use App\Domains\Webshop\Storefront\Forms\ShopWholesaleFormController;
use App\Domains\Webshop\Storefront\HomePageController;
use App\Domains\Webshop\Storefront\LiveAccountPageController;
use App\Domains\Webshop\Storefront\LiveBrowsePageController;
use App\Domains\Webshop\Storefront\LiveCartPageController;
use App\Domains\Webshop\Storefront\LiveCmsPageController;
use App\Domains\Webshop\Storefront\LiveContactPageController;
use App\Domains\Webshop\Storefront\LiveHomePageController;
use App\Domains\Webshop\Storefront\LiveOrderPageController;
use App\Domains\Webshop\Storefront\LiveProductPageController;
use App\Domains\Webshop\Storefront\LiveSearchPageController;
use App\Domains\Webshop\Storefront\LiveWholesalePageController;
use App\Domains\Webshop\Storefront\OrderPageController;
use App\Domains\Webshop\Storefront\ProductPageController;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\Routes\ShopFileController;
use App\Domains\Webshop\Storefront\Routes\ShopGate;
use App\Domains\Webshop\Storefront\Routes\ShopLookupController;
use App\Domains\Webshop\Storefront\Routes\ShopSeoController;
use App\Domains\Webshop\Storefront\Routes\ShopUtilityController;
use App\Domains\Webshop\Storefront\SearchPageController;
use App\Domains\Webshop\Storefront\SeasonUnsubscribePageController;
use App\Domains\Webshop\Storefront\ShopFallbackController;
use App\Domains\Webshop\Storefront\WholesalePageController;
use Illuminate\Support\Facades\Route;

/*
 * Shop pages drawn by Vue with Inertia SSR (ADR 0154). Loaded without the `web` and `api` groups: no session, no
 * cookies of our own, no CSRF. The visitor's state lives in the shop's own cookies; these routes only render and handle
 * the shop forms. Every other request under a page prefix (other methods, deeper paths, an address without slash) gets
 * the shop's own answer (ShopFallbackController): a redirect to the address with slash or the shop's 404 page.
 */
$segments = ['slug' => '[A-Za-z0-9][A-Za-z0-9._~-]*', 'pack' => '[A-Za-z0-9][A-Za-z0-9._~-]*'];

// Files and small routes the old storefront answered (Melding: TAK-0184): pictures from Beheer, article pictures and
// PDFs, the VAT display switch, signing out and robots.txt. Live for everyone; another method gets the storefront's 405.
Route::get('/media/{id}', [ShopFileController::class, 'media']);
Route::get('/artikelfoto/{id}', [ShopFileController::class, 'articlePicture']);
Route::get('/artikelfoto/{id}/miniatuur', [ShopFileController::class, 'smallArticlePicture']);
Route::get('/artikelfoto/{id}/middel', [ShopFileController::class, 'mediumArticlePicture']);
// The address of the small picture before TAK-0533, in pages that are still open.
Route::get('/artikelfoto/{id}/klein', [ShopFileController::class, 'smallArticlePicture']);
Route::get('/artikel-pdf/{id}/{name}', [ShopFileController::class, 'articleDocument']);
Route::get('/btw/{keuze}', [ShopUtilityController::class, 'vatChoice']);
Route::get('/robots.txt', [ShopUtilityController::class, 'robots']);
Route::get('/sitemap.xml', [ShopSeoController::class, 'sitemap']);
Route::get('/llms.txt', [ShopSeoController::class, 'llms']);
Route::get('/productfeed.xml', [ShopSeoController::class, 'productFeed']);
Route::get('/zoeken/suggesties', [ShopSeoController::class, 'suggestions']);
Route::get('/adres', [ShopLookupController::class, 'address']);
Route::get('/btw', [ShopLookupController::class, 'vat']);
Route::post('/uitloggen', [ShopUtilityController::class, 'logout']);
Route::match(['GET', 'HEAD', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], '/uitloggen', [ShopGate::class, 'unknown']);
foreach (['/media/{id}', '/artikelfoto/{id}', '/artikelfoto/{id}/miniatuur', '/artikelfoto/{id}/middel', '/artikelfoto/{id}/klein', '/artikel-pdf/{id}/{name}', '/btw/{keuze}', '/robots.txt', '/sitemap.xml', '/llms.txt', '/productfeed.xml', '/zoeken/suggesties', '/adres', '/btw'] as $filePath) {
    Route::match(['POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], $filePath, [ShopGate::class, 'notAllowed']);
}

// Test address next to the real page (Melding: TAK-0151): always drawn with SSR.
Route::get('/test/product/{slug}/{pack?}', ProductPageController::class)->where($segments);

// The real product page (Melding: TAK-0154).
Route::get('/product/{slug}/{pack?}', LiveProductPageController::class)->where($segments);
Route::any('/product/{rest?}', ShopFallbackController::class)->where('rest', '.*');

// Main category and category pages (Melding: TAK-0155), with their test addresses.
foreach (['groep', 'categorie'] as $kind) {
    Route::get('/test/'.$kind.'/{slug}', BrowsePageController::class)->where($segments)->defaults('kind', $kind);
    Route::get('/'.$kind.'/{slug}', LiveBrowsePageController::class)->where($segments)->defaults('kind', $kind);
    Route::any('/'.$kind.'/{rest?}', ShopFallbackController::class)->where('rest', '.*');
}

// The search page (Melding: TAK-0158) and /test/zoeken/. The suggestions (/zoeken/suggesties/) are a route above.
Route::get('/test/zoeken', SearchPageController::class);
Route::get('/zoeken', LiveSearchPageController::class);
Route::any('/zoeken/{rest?}', ShopFallbackController::class)->where('rest', '.*');

// The CMS pages (Melding: TAK-0161): Over ons, fixed pages, the knowledge base and advice, with their test addresses.
$cmsPaths = [
    '/over-ons',
    '/pagina/{slug}',
    '/kennisbank',
    '/kennisbank/{rubriek}',
    '/kennisbank/{rubriek}/{slug}',
    '/advies',
    '/advies/{slug}',
    '/beregening',
    '/beregening/{slug}',
];
foreach ($cmsPaths as $cmsPath) {
    Route::get('/test'.$cmsPath, CmsPageController::class)->where($segments + ['rubriek' => $segments['slug']]);
    Route::get($cmsPath, LiveCmsPageController::class)->where($segments + ['rubriek' => $segments['slug']]);
}
foreach (['over-ons', 'pagina', 'kennisbank', 'advies', 'beregening'] as $cmsPrefix) {
    Route::any('/'.$cmsPrefix.'/{rest?}', ShopFallbackController::class)->where('rest', '.*');
}

// The home page (Melding: TAK-0163) and /test/. Only the exact address / comes here (nginx `location = /`).
Route::get('/test', HomePageController::class);
Route::get('/', LiveHomePageController::class);

// Mijn profiel of a webshop customer (Melding: TAK-0172). The forms
// post to the same address; the link to confirm a new e-mail address has its own page. Before the catch-all below.
Route::get('/account/profiel', [ProfilePageController::class, 'show']);
Route::post('/account/profiel', [ProfilePageController::class, 'submit']);
Route::get('/account/profiel/e-mail', [EmailChangePageController::class, 'show']);
Route::post('/account/profiel/e-mail', [EmailChangePageController::class, 'confirm']);
// The unsubscribe link in a seizoensherinnering (Melding: TAK-0531): works without login.
Route::get('/account/seizoensherinneringen', [SeasonUnsubscribePageController::class, 'show']);
Route::post('/account/seizoensherinneringen', [SeasonUnsubscribePageController::class, 'stop']);

// The account pages (Melding: TAK-0168): log in, register, password, e-mail, Mijn account with its project lists and
// quotes, and Mijn bestellingen, with their test addresses. An unknown identifier gets the shop's 404 page.
$accountPaths = [
    '/inloggen',
    '/registreren',
    '/wachtwoord-vergeten',
    '/wachtwoord-herstellen',
    '/e-mail-bevestigen',
    '/account',
    '/account/projectlijsten',
    '/account/projectlijsten/{id}',
    '/account/offertes',
    '/account/offertes/{id}',
    '/bestellingen',
    // The quote request form below the cart (Melding: TAK-0176): an account page, before the /winkelwagen/ catch-all.
    '/winkelwagen/offerte',
];
// The forms of the account pages and of an order (Melding: TAK-0176). Also under /test/ so the forms on the test pages
// work. Before the catch-alls below.
foreach (['', '/test'] as $formPrefix) {
    Route::post($formPrefix.'/account/projectlijsten/{id}/winkelwagen', [ProjectListFormController::class, 'cart'])->where('id', $segments['slug']);
    Route::post($formPrefix.'/account/projectlijsten/{id}/verwijderen', [ProjectListFormController::class, 'delete'])->where('id', $segments['slug']);
    Route::get($formPrefix.'/account/offertes/{id}/offerte.pdf', [ShopQuoteFormController::class, 'pdf'])->where('id', $segments['slug']);
    Route::get($formPrefix.'/account/offertes/{id}/voorwaarden.pdf', [ShopQuoteFormController::class, 'terms'])->where('id', $segments['slug']);
    Route::post($formPrefix.'/account/offertes/{id}/akkoord', [ShopQuoteFormController::class, 'accept'])->where('id', $segments['slug']);
    // The account forms (Melding: TAK-0184): log in, register, password, e-mail confirmation, business request.
    Route::post($formPrefix.'/inloggen', [ShopAccountFormController::class, 'login']);
    Route::post($formPrefix.'/registreren', [ShopAccountFormController::class, 'register']);
    Route::post($formPrefix.'/wachtwoord-vergeten', [ShopAccountFormController::class, 'forgot']);
    Route::post($formPrefix.'/wachtwoord-herstellen', [ShopAccountFormController::class, 'reset']);
    Route::post($formPrefix.'/e-mail-bevestigen', [ShopAccountFormController::class, 'verify']);
    Route::post($formPrefix.'/account/bevestigen', [ShopAccountFormController::class, 'resendVerification']);
    Route::post($formPrefix.'/account/zakelijk', [ShopAccountFormController::class, 'business']);
}
Route::post('/bestelling/{id}/opnieuw', [OrderFormController::class, 'again'])->where('id', $segments['slug']);
Route::post('/bestelling/{id}/wijzigen', [OrderFormController::class, 'change'])->where('id', $segments['slug']);
Route::get('/bestelling/{id}/pakbon.pdf', [OrderFormController::class, 'slip'])->where('id', $segments['slug']);
foreach ($accountPaths as $accountPath) {
    Route::get('/test'.$accountPath, AccountPageController::class)->where('id', $segments['slug']);
    Route::get($accountPath, LiveAccountPageController::class)->where('id', $segments['slug']);
}
foreach (['inloggen', 'registreren', 'wachtwoord-vergeten', 'wachtwoord-herstellen', 'e-mail-bevestigen', 'account', 'bestellingen'] as $accountPrefix) {
    Route::any('/'.$accountPrefix.'/{rest?}', ShopFallbackController::class)->where('rest', '.*');
}
// The cart page (Melding: TAK-0164) and /test/winkelwagen/, with the cart's forms.
// "Alles in winkelwagen" from the planner (Melding: TAK-0181): handled by Laravel itself, before the catch-all below.
Route::post('/winkelwagen/planner', PlannerCartController::class);
// The cart actions, Vaak samen besteld and the stock alert (Melding: TAK-0184): Laravel's, also under /test/.
foreach (['', '/test'] as $formPrefix) {
    Route::post($formPrefix.'/winkelwagen', [ShopCartFormController::class, 'cart']);
    Route::post($formPrefix.'/winkelwagen/samen', [ShopCartFormController::class, 'together']);
    Route::post($formPrefix.'/voorraadmelding', [ShopCartFormController::class, 'stockAlert']);
    Route::post($formPrefix.'/winkelwagen/offerte', [ShopCartFormController::class, 'quote']);
    Route::post($formPrefix.'/winkelwagen/projectlijst', [ShopCartFormController::class, 'projectList']);
    Route::post($formPrefix.'/contact', ShopContactFormController::class);
    Route::post($formPrefix.'/groothandel', ShopWholesaleFormController::class);
}
Route::get('/test/winkelwagen', CartPageController::class);
Route::get('/winkelwagen', LiveCartPageController::class);
Route::any('/winkelwagen/{rest?}', ShopFallbackController::class)->where('rest', '.*');

// The contact page (Melding: TAK-0171) and /test/contact/; the form is a route above.
Route::get('/test/contact', ContactPageController::class);
Route::get('/contact', LiveContactPageController::class);
Route::any('/contact/{rest?}', ShopFallbackController::class)->where('rest', '.*');

// The wholesale window (Melding: TAK-0171) and /test/groothandel/; the actions are a route above.
Route::get('/test/groothandel', WholesalePageController::class);
Route::get('/groothandel', LiveWholesalePageController::class);
Route::any('/groothandel/{rest?}', ShopFallbackController::class)->where('rest', '.*');

// Checkout and the order page (Melding: TAK-0179) with their test addresses. The checkout form (POST, Melding: TAK-0181):
// shipping, totals and placing the order in PHP, the re-render drawn with Vue. The forms and visits of an order page
// (Melding: TAK-0181): a guest's account, the returns, the packing slip upload, the payment redirect (betalen/) and the
// invoice PDF. Both pages carry the captcha of the new stack.
Route::get('/test/afrekenen', OrderPageController::class);
Route::get('/test/bestelling/{id}', OrderPageController::class)->where('id', $segments['slug']);
Route::get('/afrekenen', [LiveOrderPageController::class, 'show']);
Route::post('/afrekenen', CheckoutFormController::class);
Route::get('/bestelling/{id}', [LiveOrderPageController::class, 'show'])->where('id', $segments['slug']);
Route::post('/bestelling/{id}/account', GuestAccountFormController::class)->where('id', $segments['slug']);
Route::post('/bestelling/{id}/retour', [ReturnFormController::class, 'request'])->where('id', $segments['slug']);
Route::post('/bestelling/{id}/retour/{returnId}/intrekken', [ReturnFormController::class, 'withdraw'])->where(['id' => $segments['slug'], 'returnId' => $segments['slug']]);
Route::post('/bestelling/{id}/pakbon', PackingSlipFormController::class)->where('id', $segments['slug']);
Route::get('/bestelling/{id}/betalen', [OrderPaymentFormController::class, 'pay'])->where('id', $segments['slug']);
Route::get('/bestelling/{id}/factuur.pdf', [OrderPaymentFormController::class, 'invoice'])->where('id', $segments['slug']);
Route::any('/afrekenen/{rest?}', ShopFallbackController::class)->where('rest', '.*');
Route::any('/bestelling/{rest?}', ShopFallbackController::class)->where('rest', '.*');

// The planner link (Melding: TAK-0179): its sign-up page (/planner/?account=1; without it the storefront redirects into the
// planner) is an account page (Vue page Shop/AccountPage). The sign-up form (POST, Melding: TAK-0181).
Route::get('/test/planner', OrderPageController::class);
Route::get('/planner', [LiveOrderPageController::class, 'show']);
Route::post('/planner', PlannerSignupController::class);
Route::any('/planner/{rest?}', ShopFallbackController::class)->where('rest', '.*');

// Every other shop address (Melding: TAK-0183): nginx hands it over here with the original address in the FastCGI
// parameter SHOP_ORIGINAL_URI. Answered as the old app answered it (redirects of old addresses, /sw.js, the address
// with slash, or the shop's 404 page). The catch-alls above answer the same way.
Route::any('/__shop-fallback', ShopFallbackController::class);
