# Webshop productpagina in Vue
The shop product page built from Vue components and rendered on the server (Inertia SSR), pixel-identical to the old page.
Where: /product/<slug>/[<verpakking>/]; preview (noindex) on the test address /test/product/<slug>/[<verpakking>/]. backend/routes/shop.php, backend/app/Domains/Webshop/Storefront/ (ProductPageController for the test address), frontend/src/shop/ (components, SSR server ssr.ts).js (view model on /__shop-vm/, internal :8082 only), ops/docker/web/nginx.conf (location /product/).
ADR: 0154 (with the rollout addendum)
Page data, access rules, notices and redirects are built in Laravel (`Storefront/Models/`, Melding: TAK-0183) and every form POST is handled by Laravel (`Storefront/Forms/`, TAK-0181/0184); the old Node storefront and the fallback to it are gone (TAK-0201). frontend/src/shop/__tests__/product-page.test.ts compares the Vue page with golden answers recorded once from the old storefront (`frontend/src/shop/__tests__/golden/`).
