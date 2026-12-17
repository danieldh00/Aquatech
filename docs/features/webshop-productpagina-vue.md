# Webshop productpagina in Vue (test)
Test copy of the shop product page, built from Vue components and rendered on the server (Inertia SSR), pixel-identical to the old page.
Where: /test/product/<slug>/[<verpakking>/]; backend/routes/shop.php, backend/app/Domains/Webshop/Storefront/ProductPageController.php, frontend/src/shop/ (components, SSR server ssr.ts), hub/backend/src/webshop/storefront-vue-model.js (view model on /__shop-vm/, internal :8082 only)
ADR: 0154
Noindex, canonical points to the old /product/ address. Fallback: storefront or SSR down = 302 to the old page. Revert = remove the route and the nginx location /test/product/. The equality test frontend/src/shop/__tests__/product-page.test.ts compares the old and new DOM; a change to the old productPage() must also go into the Vue page.
