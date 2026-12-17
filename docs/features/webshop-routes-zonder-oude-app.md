# Shop routes served without the old storefront

What: the shop's non-page routes are served by nginx and Laravel instead of the old Node storefront, so the old app can be switched off. Melding: TAK-0184.

Where:
- Static files (`/assets/*`, shared CSS/JS, fonts): nginx from the web image; `ops/docker/web/shop-assets.mjs` copies them at build time, `shop-headers.conf` sets the storefront's Cache-Control.
- Laravel `backend/app/Domains/Webshop/Storefront/Routes/`: `ShopFileController` (artikelfoto, media, artikel-pdf), `ShopUtilityController` (robots.txt, uitloggen), `ShopSeoController` (sitemap.xml, llms.txt, productfeed.xml, zoeken/suggesties), `ShopLookupController` (adres, btw), `ShopGate` (shop on/off, 405, limiter per visitor with the storefront's limits and messages, the storefront's headers, weak ETag + 304 like Express).
- `backend/app/Domains/Webshop/Storefront/Catalogue/`: `ShopSearch` (port of the storefront search: normalising, stems, typo distance, tiers; also used by the search page model) and `ShopSeoFiles` (sitemap entries, llms.txt, Merchant Center feed).
- Routes in `backend/routes/shop.php`; nginx regex location for the exact paths.

Rules: same status codes, bodies and limits as the storefront; sitemap/llms/feed only once indexing is released (otherwise 404); suggestions 120/min, adres 30/min, btw 10/min (account required).

Proof: `tests/Unit/Pariteit/ZoekenEnSeoTest` compares search, sitemap, llms.txt and feed byte for byte with the old storefront on generated catalogues (fixture from `node scripts/omzetting/pariteit/zoekenenseo.mjs`, `--check` for staleness). `ShopFileRoutesTest` covers each route, limits, 405, shop off and ETag/304. `ops/smoke-test.sh` asserts these paths never reach the old app.
