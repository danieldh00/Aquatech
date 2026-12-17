# ADR 0154: Shop product page rendered by Vue with Inertia SSR

**Status:** accepted · **Date:** 2026-12-17 · **Extends:** ADR 0010 (Laravel + Vue), ADR 0060 (shop on the new API) · Melding: TAK-0151

## Context
The webshop storefront still runs in the old Node app (`hub/backend/src/webshop/storefront*.js`), which builds every page
as HTML strings. Daniël asked (2026-12-17, "als test") to convert ONE shop page fully to Vue with Inertia and server-side
rendering in the new stack, pixel for pixel identical ("er mag absoluut niets veranderen"), built from reusable
components. The product page (`/product/<slug>/`, `/product/<slug>/<verpakking>/`) was chosen: it is the most
representative page (prices per customer type, subartikelen, packagings, stock, delivery time, related items, SEO).

## Decision
- **Rendering in Vue, data from the existing shop data layer (step 1).** The storefront gets one internal route
  `GET /__shop-vm/product/:slug[/:pack]` (`storefront-vue-model.js`) that collects exactly the inputs the old
  `productPage()` uses (catalog product, menu tree, details, packagings, delivery times, related items, Beheer content,
  shop flags of this visitor) as JSON, the *view model*. Every non-standard outcome (404, redirect, preview) is answered
  with the normal old response, which Laravel passes on unchanged. Step 2 (later) lets Laravel build the same view model
  in PHP; the Vue side and the contract (`frontend/shop/model.ts`) do not change for that.
- **Laravel answers the page with Inertia** (`inertiajs/inertia-laravel`): route `/product/...` in `routes/shop.php`,
  loaded without the `web` middleware group (no session, no cookie encryption: the shop's own cookies pass unchanged
  and no new cookie is set). The controller forwards the visitor's cookies and address headers to the storefront,
  renders `Shop/ProductPage` and copies the storefront's response headers (CSP, Cache-Control, X-Robots-Tag, Set-Cookie).
- **SSR in its own container** `ssr` (same app image, Node is already in it; `node bootstrap/ssr/ssr.mjs`, port 13714,
  only on the internal network `web`, `mem_limit 128m`). The SSR bundle is built with `vite build --ssr` into the app
  image (`ssr.noExternal`, so no `node_modules` at runtime). apps01 has room: the stack uses ~640 MiB.
- **No hydration, no new script.** The old page is static HTML plus the shop's own scripts (menu, subartikelen, search
  suggestions, analytics, captcha); these stay exactly as they are. The SSR answer therefore drops Inertia's
  `<script data-page>` (it would also publish view-model fields the page never shows, such as stock counts). Hydration
  comes when a page gets real Vue interactivity, with a trimmed view model.
- **Full document from the SSR server:** head (in the old order) and the `<body …>` attributes come from Vue/TS
  (`frontend/shop/head.ts`), so Inertia adds no `inertia` attributes. The only DOM difference is the wrapper
  `<div data-server-rendered="true" id="app">` around notice, header, main and footer; no shop CSS selects on `body >`.
- **Reusable components** in `frontend/shop/components/` (header, menu, footer, notice, price, stock, order form, trust
  strip, product card, crumbs, description, specs, stock alert, related) with the presentation logic of the old page in
  `frontend/shop/lib/` (TypeScript port of formatPrice, Seo JSON-LD, GA4 items, knowledge links). Templates compile with
  Vue's `condense` whitespace; spaces that matter inline are written explicitly.
- **Proof of equality:** a Vitest test renders the old `productPage()` and the Vue page from the same fixtures and
  compares the DOM (tags, attributes, text) for every variant (plain, subartikel, packaging page, business excl. btw,
  not in stock with stock alert, related items, indexing on with JSON-LD). A pixel diff at 1440 and 375 px was run on the
  real pages before the merge (zero differing pixels).
- **Switch and fallback:** nginx sends `/product/` to Laravel only when `SHOP_PRODUCT_PAGE=nieuw` (env of `web`,
  default `oud`); servertaak 0009 sets it. If the storefront, Laravel or the SSR server fails, nginx/Laravel serve the
  old page (`error_page` to the old app; the controller passes the old HTML through when SSR gives nothing).
- **No throttle on the route:** it does no work of its own beyond what the old page did (Cloudflare in front, the old
  route had none); a Laravel limiter would add a database write per page view.

## Consequences
- Two renderers of the product page exist until the storefront moves; a change to the old `productPage()` must also go
  into the Vue page (the equality test fails otherwise).
- One extra hop per product view (nginx → Laravel → storefront JSON → SSR); measured locally well under the old page time
  plus 30 ms. The SSR process is small (Vue only).
- `bootstrap/app.php` loads `routes/shop.php` (core file, change made in this PR on its own).
