# Webshop (winkelpagina's)
The public shop at the main address with catalogue, search, cart, checkout, accounts, wholesale window and order pages, rendered by the old Node storefront on the new API (catalogue, cart pricing, stock, delivery terms).
Where: hub/backend/src/webshop/storefront.js, backend/app/Domains/Webshop/webshop-routes.php, hub/backend/src/webshop/storefront-pages.js, backend/app/Domains/Webshop/ShopPricer.php, backend/app/Domains/Webshop/Http/CatalogueController.php
ADR: 0015, 0045, 0060, 0061
The catalogue feed carries `payments.online` (switched on in Beheer, Mollie key and shop web address): the shop on the API offers online payment and ordering as a guest only when it is true (TAK-0120).
