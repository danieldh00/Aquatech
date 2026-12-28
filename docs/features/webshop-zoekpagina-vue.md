# Webshop zoekpagina in Vue
The search page (`/zoeken/?q=<term>`) of the shop built from Vue components and rendered on the server (Inertia SSR), pixel-identical to the old page.
Where: the real address; preview (noindex) on `/test/zoeken/?q=<term>` (not counted as a real search). backend/routes/shop.php, backend/app/Domains/Webshop/Storefront/ (SearchPageController, LiveSearchPageController, ShopPageRenderer shared with the other pages), frontend/src/shop/ (pages/SearchPage.vue, StockFilter and SearchNoResults, ProductCard).js (searchPageModel on /__shop-vm/zoeken/), ops/docker/web/nginx.conf (location = /zoeken/).
ADR: 0154 (rollout addendum, step 4)
Page data, access rules, notices and redirects are built in Laravel (`Storefront/Models/`, Melding: TAK-0183) and every form POST is handled by Laravel (`Storefront/Forms/`, TAK-0181/0184); the old Node storefront and the fallback to it are gone (TAK-0201). frontend/src/shop/__tests__/search-page.test.ts compares the Vue page with golden answers recorded once from the old storefront (`frontend/src/shop/__tests__/golden/`).
All matches count for the filters and the number of results; 60 per page with page links (TAK-0533).
Speed (TAK-0546): the words of all articles are prepared once and cached with the catalogue (`ShopSearch::index()`, part `search` of `ShopModelSource`), for the page and for the suggestions.
