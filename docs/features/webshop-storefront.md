# Webshop (winkelpagina's)
The public shop at the main address with catalogue, search, cart, checkout, accounts, wholesale window and order pages: Vue pages rendered on the server by Laravel (Inertia SSR, ADR 0154), page data and forms in Laravel (TAK-0183, TAK-0184). The old Node storefront is gone (TAK-0201).
Where: backend/routes/shop.php, backend/app/Domains/Webshop/Storefront/ (pages, Models/, Forms/), backend/app/Domains/Webshop/webshop-routes.php (shop API), backend/app/Domains/Webshop/ShopPricer.php, backend/app/Domains/Webshop/Http/CatalogueController.php, frontend/src/shop/
ADR: 0015, 0045, 0060, 0061
The catalogue feed carries `payments.online` (switched on in Beheer, Mollie key and shop web address): the shop on the API offers online payment and ordering as a guest only when it is true (TAK-0120).
Keyboard and phone (TAK-0533): a skip link "Naar de inhoud", menu groups that open with Enter or space and close with Escape (`shop-assets/menu.js`), and tables that repeat the column name in every cell on a phone (`data-label`).
Phone width (TAK-0657): no page scrolls sideways at 360 px, whatever people fill in. `frontend/e2e/shop-width.spec.ts` checks every page type, also with very long words. A new flex or grid block with text needs `min-width: 0` on its items.
