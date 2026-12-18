# ADR 0154: Shop product page rendered by Vue with Inertia SSR (test page)

**Status:** accepted · **Date:** 2026-12-17 · **Extends:** ADR 0010 (Laravel + Vue), ADR 0015 (webshop stays), ADR 0060 (shop on the new API) · Melding: TAK-0151

## Context
The webshop storefront still runs in the old Node app (`hub/backend/src/webshop/storefront*.js`), which builds every page
as HTML strings. Daniël asked (2026-12-17, "als test") to convert ONE shop page fully to Vue with Inertia and server-side
rendering in the new stack, with hard conditions: pixel for pixel identical ("er mag absoluut niets veranderen"), built
from reusable components, and no loss on SEO or performance. He also asked to put it behind a test address so it is easy
to revert. The product page (`/product/<slug>/`, `/product/<slug>/<verpakking>/`) was chosen: it is the most
representative page (prices per customer type, subartikelen, packagings, stock, delivery time, related items, SEO).

## Decision
- **Test address next to the old page.** The Vue page answers on `/test/product/<slug>/[<verpakking>/]`; the old
  `/product/...` is not touched. The test page keeps the old page's canonical address (so it never competes in search
  results) and is `noindex` (nginx `laravel.conf` adds `X-Robots-Tag: noindex` to everything Laravel serves). Revert =
  remove the route in `backend/routes/shop.php` and the `location /test/product/` in `ops/docker/web/nginx.conf`.
- **Resolved view model from the storefront.** The storefront serves an internal JSON route
  `GET /__shop-vm/product/:slug[/:pack]` (header `X-Shop-View-Model: 1`, `storefront-vue-model.js`) with the page state
  already worked out by the existing shop code: prices per customer type, stock text, delivery time, packagings, related
  items, GA4 items, SEO head (title, description, canonical, JSON-LD as text). Money, stock and SEO rules therefore stay
  in one place (ADR 0016); the Vue side only presents. A non-standard outcome (404, redirect, preview) is answered as the
  old route would, and Laravel passes it on unchanged. nginx serves `/__shop-vm/` only on an internal port `:8082`
  (alias `hub-nginx` on the stack network `web`); on `:8080`, where the tunnel points, it is a 404.
- **Laravel answers with Inertia** (`inertiajs/inertia-laravel`): `ProductPageController` in
  `backend/app/Domains/Webshop/Storefront/`, route in `routes/shop.php`, loaded without the `web` middleware group (no
  session, no cookie encryption: the shop's own cookies pass unchanged, no new cookie). It forwards the visitor's cookies
  and address headers to the storefront, renders `Shop/ProductPage` through the SSR gateway and copies the storefront's
  response headers (CSP, Cache-Control, X-Robots-Tag, Set-Cookie). If the storefront or the SSR server fails, it
  redirects (302) to the old page.
- **SSR in its own container** `ssr` (same app image, Node is already in it; `node resources/shop-ssr/ssr.mjs`, port
  13714, only on the internal network `web` as `hub-ssr`, `mem_limit 128m`, read-only, no secrets, no database). The
  bundle is built in the app image with `vite build --config vite.shop.config.ts` (everything bundled, no
  `node_modules` at runtime).
- **No hydration, no new script.** The old page is static HTML plus the shop's own scripts (menu, subartikelen, search
  suggestions, analytics, captcha); these stay exactly as they are. The SSR answer drops Inertia's wrapper div and
  `<script data-page>` (which would also publish view-model fields the page never shows). Head and `<body …>` attributes
  come from `frontend/src/shop/head.ts`. Hydration comes when a page gets real Vue interactivity, with a trimmed model.
- **Reusable components** in `frontend/src/shop/components/` (header, menu, footer, VAT switch, order form, price/VAT
  label, trust strip, product card and grid, related sections, details, description, crumbs, stock alert, captcha
  fields, read-more) and formatting in `frontend/src/shop/format.ts` / `description.ts`. Templates compile with Vue's
  `condense` whitespace.
- **Proof of equality:** a Vitest test (`frontend/src/shop/__tests__/product-page.test.ts`) renders the old
  `productPage()` and the Vue page from the same fixtures and compares the normalized DOM for six variants (plain,
  subartikel, packaging page, business excl. btw with analytics, not in stock with stock alert, indexing on with
  JSON-LD). Before the PR the real pages were compared end to end (old app, nginx, Laravel, SSR server) at 1440 and
  375 px: zero differing pixels and an identical DOM for a product, its packaging page and an out-of-stock product.
- **No throttle on the route:** it does no work of its own beyond what the old page does (Cloudflare in front, the old
  route has none); a Laravel limiter would add a database write per view.
- **Rollout** via servertaak 031 (`deploy/apps01/pve/servertaken.sh`): puts the servertaken of hub-prod on the fixed
  commit (new compose file with `ssr`) and restarts the stack with the same images.

## Consequences
- Two renderers of the product page exist while this test runs; a change to the old `productPage()` must also go into
  the Vue page (the equality test fails otherwise).
- One extra hop per view (nginx → Laravel → storefront JSON → SSR). Measured locally (PHP with opcache and cached
  config): server time 3.9 ms old vs 10.2 ms new (median of 40). Lighthouse scores and byte weight are equal (details
  in the PR). Whether the page replaces `/product/` is a later decision on these numbers.
- The GA4 item of the product page passes `subItem` where the analytics helper expects `subartikel`; kept identical
  to the old page on purpose (both lose the subartikel name). Fix in both at the same time later.
- `bootstrap/app.php` loads `routes/shop.php` (core file).

## Addendum 2026-12-17: stepwise rollout (Melding: TAK-0154)
The owner approved the test page and asked for a stepwise rollout.
- **One switch per page in Beheer** (Beheer > Instellingen > "Webshop: nieuwe techniek"; setting per page, e.g.
  `shopVueProduct`, default off). Rolling back is switching off: no servertaak, no release.
- **Plumbing:** nginx sends the page's real address to Laravel (`location /product/`). With the switch off, on any
  other method or address under it, or when drawing fails, Laravel answers `X-Accel-Redirect: @old_shop` and nginx
  serves the same request (address, query, method, body, headers) from the old storefront. Nothing reaches the
  visitor from that answer; the old page is unchanged. Cost on the switched-off path: PHP plus one settings query. Only GET/HEAD go to Laravel (other methods go straight to the old storefront), and when PHP-FPM is unreachable or slow (502/503/504) nginx serves the old page too, so the shop never depends on PHP for this address.
- **Indexing:** shop locations include `laravel-fastcgi.conf` (no nginx `X-Robots-Tag`), so the storefront alone decides
  noindex, also after go-live; `laravel.conf` keeps the app's noindex.
- **Order of pages**, each one its own melding and PR, merged before the next starts: product page, category and
  group listing (browsePage), search, CMS pages and kennisbank, home, then cart and checkout last (forms, money,
  captcha). Each page first gets a `/test/<page>/` preview.
- **Hard gates per page** before its switch is offered: 0 differing pixels at 1440 and 375 px, identical DOM and SEO
  head (title, meta, canonical, JSON-LD, robots), Lighthouse no regression (performance, accessibility, best
  practices, SEO), byte weight equal, server time measured and stated.
- When every page is on and has run for a while, the switch and the old renderer go in a later cleanup (own melding).

## Addendum 2026-12-17: category pages and the inventory (Melding: TAK-0155)
- **Step 3 of the rollout**: the main category and category pages (`browsePage`) follow the product page pattern with their own switch `shopVueBrowse` (test addresses `/test/groep/` and `/test/categorie/`; nginx `location ~ ^/(groep|categorie)/`; Laravel `LiveBrowsePageController`; shared `ShopPageRenderer`; Vue page `Shop/BrowsePage`). Filters, sorting, paging, links, side tree, analytics list events and the packagings of cards are resolved in `browsePageModel`; no calculation in the frontend.
- **Zero loss of function (owner, 2026-12-17)**: before a page is switched on, an inventory of the old storefront derived from the code (`scripts/shop-ssr/inventaris.mjs`: routes, middleware, query parameters, headers, statuses, redirects, cookies, tracking calls, client script behaviour, analytics events) must have a proof per row for that page. The test `inventory.test.ts` fails when the old storefront gains a behaviour the inventory does not know. Because the Vue pages only draw a view model built by the same Express handler (same middleware, same cookies, same client key), routing, headers, cookies, tracking and funnel counts are the old code itself; the DOM equality tests prove the markup (all customer types, VAT view, stock, filters, paging, preview marker, analytics on and off).
- **Found while taking the inventory**: the product switch drew a page for an address without trailing slash, which breaks its relative links (the old storefront redirects it). Both live controllers now hand such an address to the old storefront.

## Addendum 2026-12-17: search page and live timing (Melding: TAK-0158)
- **Step 4 of the rollout**: the search page (`searchPage`) follows the same pattern with its own switch `shopVueSearch` (test address `/test/zoeken/`; nginx `location = /zoeken/` so `/zoeken/suggesties/` stays with the old storefront; Laravel `LiveSearchPageController`; Vue page `Shop/SearchPage`). Query handling, ranking, the widened round and the 60-result cut stay in the old handler (`searchRoute`) and its rate limit; `searchPageModel` only describes the page.
- **Search misses**: a visit to `/test/zoeken/` sends `X-Shop-Test: 1` and is not recorded as a search without result in Beheer; the real address records as before.
- **Live timing**: `ShopPageRenderer` answers `Server-Timing: model;dur=…, ssr;dur=…`; a live old/new comparison in the app (Bewaking) follows with the next page.

## Addendum 2026-12-17: CMS and knowledge base pages and live comparison (Melding: TAK-0161)
- **Step 5 of the rollout**: Over ons (default and own), fixed pages (`/pagina/<slug>/`), the knowledge base (`/kennisbank/`, rubriek, article) and advice (`/advies/`, landing) share one switch `shopVueCms` and one Vue page `Shop/CmsPage` (test addresses `/test/over-ons/`, `/test/pagina/…`, `/test/kennisbank/…`, `/test/advies/…`). nginx sends only addresses with a trailing slash to Laravel; everything else (other methods, deeper paths, no slash) stays with the old storefront.
- **View models**: `storefront-vue-cms-model.js` describes what `contentPage`, `aboutPage` and the knowledge renderers decide. Which page exists (published, type, rubriek, publication date), 404s and the redirect stay in the old route (`cmsRoute`); paths of images and links are root-less, so one model serves the real and the /test/ address. The 404 page of a missing article is the old HTML, passed through.
- **Equality**: `cms-page.test.ts` compares old and new DOM for 22 variants; the text blocks stay sanitized HTML (`v-html`, sanitized at save by `ContentSanitizer`/`sanitizeHtml`, unchanged).
- **Live comparison**: Beheer > Systeem > Bewaking has a check `shop-ssr-snelheid` that times the old and the new path of one page on the server itself (see feature `webshop-ssr-snelheid`).

## Addendum 2026-12-17: home page (Melding: TAK-0163)
- **Step 6 of the rollout**: the home page follows the same pattern with its own switch `shopVueHome` (test address `/test/`; nginx exact matches `= /` and `= /test/`; Laravel `LiveHomePageController`; Vue page `Shop/HomePage`). The old `/` route became `cmsRoute('/')`; `homePageModel` describes what `homePage` decides (blocks, catalog cards, business form state). The business form POST stays with the old storefront.
- **Logged-in part (owner, 2026-12-17)**: the account area does not need SSR (not relevant for SEO); it may become a plain Vue SPA with the same functions and design, kept noindex.

## Addendum 2026-12-17: cart page (Melding: TAK-0164)
- **Step 7 of the rollout**: the cart page follows the same pattern with its own switch `shopVueCart` (test address `/test/winkelwagen/`; nginx exact matches `= /winkelwagen/` and `= /test/winkelwagen/`; Laravel `LiveCartPageController`; Vue page `Shop/CartPage`). Only the GET goes through Laravel; every POST and deeper path (quote, project list, planner, re-order) stays with the old storefront, so cart state and cookies keep one owner. The `/test/` page posts its forms to the real cart. The cart needs the visitor's cookie, so the `shop-ssr-snelheid` check has no cart sample.

## Addendum 2026-12-17: contact page and wholesale window (Melding: TAK-0171)
- **Step 8 of the rollout**: contact (`/contact/`, switch `shopVueContact`, test `/test/contact/`, Vue `Shop/ContactPage`) and the wholesale window (`/groothandel/`, switch `shopVueWholesale`, test `/test/groothandel/`, Vue `Shop/WholesalePage`) follow the same pattern: exact nginx matches, `Live*PageController`, view models `storefront-vue-contact-model.js` and `storefront-vue-wholesale-model.js`. Both POSTs (contact form, quick order and paste list) stay with the old storefront. The wholesale model route keeps the old login redirect and 404 for non-wholesale accounts, so the access rule has one owner.
- **`/btw/` is not a page**: `/btw/` is a VIES JSON endpoint and `/btw/:keuze/` a 303 redirect; both stay old.
- **Measuring**: the first render of an origin in a fresh browser context paints select text 1 px differently; `pixel.js` now visits each address once before the screenshot so this cannot show as a false diff.

## Addendum 2026-12-17: rights in view models (Melding: TAK-0171)
- The old storefront decides per visitor from the session; Laravel and Vue only draw. The layout model has a `can` map computed there (`beheer`, `stock`, `businessPrices`, `wholesale`) and pages hide by `layout.can.*`. Restricted data is never put in the model (business prices only for business customers); SSR means hidden elements never reach the HTML. Personal answers (business, staff) are `private, no-store`, the internal `/__shop-vm/` address is not reachable from outside. Test: `hub/backend/test/shop-vm-rechten.test.js`.

## Addendum 2026-12-17: login and Mijn account (Melding: TAK-0168)
- **Step 8 of the rollout**: log in, register, password forgotten/reset, e-mail confirmation, Mijn account (project lists, quotes) and Mijn bestellingen follow the same pattern with their own switch `shopVueAccount` (test addresses `/test/inloggen/` etc.; nginx regex locations for the seven prefixes; Laravel `LiveAccountPageController`; one Vue page `Shop/AccountPage` with a part per kind).
- **SSR instead of a client SPA, on purpose**: the owner allowed a plain SPA for the logged-in part, but a SPA needs JSON endpoints of its own, which would duplicate the access checks (session, customer and tenant ownership, login wall, captcha, rate limits, no account enumeration). Server rendering from the old handler's view model keeps every check in the one existing place and adds no new endpoint; the pages stay noindex, without canonical and with `Cache-Control: no-store`. All forms (POST), `offerte.pdf` and deeper paths stay with the old storefront.
- **Customers have no app buttons** (Melding: TAK-0170): Mijn account shows Naar de planner and Mijn profiel only to staff; Mijn portaal is gone; the login page no longer says the account works in the planner and the portal.

## Addendum 2026-12-17: checkout, order page and planner sign-up (Melding: TAK-0179)
- **Last pages of the rollout**: `/afrekenen/` and `/bestelling/<id>/` (switch `shopVueCheckout`, default on as an emergency off only; test addresses `/test/afrekenen/`, `/test/bestelling/<id>/`; Vue page `Shop/OrderPage`; model `storefront-vue-order-model.js`) and the planner sign-up `/planner/` (an account page: `Shop/AccountPage`, switch `shopVueAccount`). One Laravel controller (`LiveOrderPageController`) serves both; the planner routes pass component and switch as route defaults.
- **Forms through Laravel**: unlike the earlier pages, the forms of these pages go to Laravel too, so the page shown after an error is the Vue page and the old page is not needed for it. Laravel hands the body byte for byte (with Content-Type, cookies, Sec-Fetch-Site, Origin, Referer) to the same old handler at `/__shop-vm/<address>`; the handler answers a re-render as view model (header `X-Shop-View-Model: 1`) or, with the switch off, as its old HTML (`html`); every other answer (redirect to the order or payment page, refusal, rate limit) passes through. All checks (crossSite, limits, captcha, shown total, VIES, address, guest access) stay in that one handler.
- **Never twice**: a form POST must not be repeated by a fallback. nginx sends POST of these addresses through `@shop_form`, which has no `fastcgi_intercept_errors`, and Laravel never hands a form back to nginx; when the storefront or SSR fails it answers a short 502 page that tells the customer to check Mijn bestellingen before ordering again.
- **Still old**: paying (`betalen/` redirects to Mollie), `factuur.pdf`, returns and withdraw, the packing slip upload and `POST /winkelwagen/planner`.


## Addendum 2026-12-17: page data built in Laravel (Melding: TAK-0183)

- **Decision**: the view models move from the old storefront (`/__shop-vm/`) into Laravel page by page (`backend/app/Domains/Webshop/Storefront/Models`), so the old storefront app can be removed. The model has the same shape (`frontend/shop/model.ts`), so the Vue pages do not change. First page: contact.
- **Proof per page**: a generator in `scripts/omzetting/pariteit/winkelmodellen.mjs` runs the storefront's own model code on generated feeds, menus, content and visitor flags; `Pariteit/WinkelmodellenTest` requires the PHP model to be equal value for value. Feature tests cover the flags per role (business customer, staff, guest) and the page headers.
- **Settings**: read from this app's Beheer, no longer from the old storefront's own copy.
- **Emergency off**: setting `shopPhpModels` (default on); off = fetch the storefront's model as before. A preview (`?voorbeeld=1`) keeps the storefront path.
- **Catalogue**: the menu groups are built from `CatalogueFeed::build` and kept 30 seconds in the file cache, as the storefront kept its catalogue.

## Addendum 2026-12-17: no shop request reaches the old storefront any more (Melding: TAK-0183, part 6)
- **Decision**: checkout, the order page, the planner sign-up page and the default legal pages get their view models from Laravel too. Every other shop address (unknown addresses, addresses without slash, other methods on page addresses, old app addresses, `/sw.js`, `/manifest.json`) goes to the nginx named location `@shop_fallback` (Laravel `/__shop-fallback`, original address in the FastCGI parameter `SHOP_ORIGINAL_URI`), which answers as the old app did. `/api/health` is Laravel's.
- **No 5xx fallback**: the shop locations no longer intercept Laravel errors to the old storefront (the owner's rule: the Vue pages must work on their own). A page that cannot be drawn gives a short 503.
- **What still uses the old storefront**: only the emergency switches and the staff preview (`X-Accel-Redirect: @old_shop`). nginx mirrors those requests to Laravel; the Bewaking check `oude-winkel-verkeer` counts them. It replaces `shop-ssr-snelheid` (no old page left to compare with).
