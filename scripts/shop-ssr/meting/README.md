# Shop SSR measuring (sandbox only, never production)

Pixel diff and Lighthouse of an old shop page against its Vue + SSR version (ADR 0154). Recipe used for the category page (TAK-0155):

1. Old app on :3300 (`scripts/omzetting/flowrun/setup.sh` steps 1-2; run it with `RUN_AS_ROOT=1`), then `SEED_PASSWORD=<admin password of that install> node seed-shop.mjs` (60 products in one category; the category rows must exist for the main tenant).
2. New side: `npx vite build --config vite.shop.config.ts` in `frontend/`, `node dist-shop-ssr/ssr.mjs` (port 13714); in `backend/` a fresh database, `php artisan migrate`, `.env` with `SHOP_STOREFRONT_URL=http://localhost:3300` and `INERTIA_SSR_ENSURE_BUNDLE_EXISTS=false`, switch on with tinker (`Settings::set('shopVueXxx', true)`), `php -d opcache.enable_cli=1 -S 127.0.0.1:8000 index.php` from `backend/public` (after `config:cache` and `route:cache`).
3. `node proxy.js` (port 8080: test addresses go to :8000, the rest to :3300; copy it with another route pattern and port 8081 for the real path).
4. `PW=$(npm root -g)/playwright node pixel.js` and compare old/new PNGs (PIL `ImageChops.difference`); `npx lighthouse` per URL with `CHROME_PATH=/opt/pw-browsers/chromium`.

Search page (TAK-0158): `PIXEL_ONLY=search` measures only the search pages; `PIXEL_REAL=1` compares the old page with the real address through a second proxy (`PROXY_PORT=8081 NEW_PATTERN='^/zoeken/' node proxy.js`, switch `shopVueSearch` on). `NEW_PATTERN` is the regular expression of the addresses the proxy sends to Laravel (default: the /test/ addresses). Result: 0 differing pixels on 12 pairs (1440/375), Lighthouse equal, TTFB sandbox old 4.6 ms vs new 19.9 ms with 60 results. Mind the search rate limit (40 per minute per visitor) when measuring: a 429 is not a page.

