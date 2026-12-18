# Shop without the old storefront (TAK-0183, part 6)

## Wat er staat
- Checkout (`/afrekenen/`), the order page (`/bestelling/<id>/`), the planner sign-up page and the default legal pages are built in Laravel, proven equal to the old storefront (440 + 120 generated cases).
- Every other shop address is answered by Laravel (`ShopFallback`, nginx `@shop_fallback`): 404 page, slash redirects, old app addresses, `/sw.js`, `/manifest.json`, `/api/health`.
- nginx no longer hands Laravel errors (5xx) to the old storefront.
- Bewaking check `oude-winkel-verkeer` counts requests that still reach the old storefront (nginx mirror).
- `POST /api/shop/prices` with a shop session prices only for that session's customer.

## Wat nog niet
- The emergency switches (`shopVue*`, `shopPhpModels` off) and the staff preview (`?voorbeeld=1`) still use the old storefront; the Bewaking check shows when they do. Removing those paths and the old storefront itself is the owner's call.
- `/app/…` addresses that are not a SPA screen still go to the old app (the old admin app, not the shop).
- `/api/shop/orders` and `/api/shop/prices` without a session header still accept a `customer_id` from the shop server (the old storefront sends no session there; trusted through the shop client token). Require the session once the old storefront is removed.

## Keuzes van de bouwer
- A page that cannot be drawn answers a short 503 instead of the old page (owner's rule 2026-12-17: Vue pages work on their own). ADR 0154 addendum.
- `/api/health` reports the version from the releases file and Laravel's maintenance mode.
- `shop-ssr-snelheid` removed: there is no old page left to compare with.

## Handwerk voor de eigenaar
- None.
