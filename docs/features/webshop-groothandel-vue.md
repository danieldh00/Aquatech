# Wholesale window via the new technique

Switch `shopVueWholesale` (default off). On: `/groothandel/` is drawn by Laravel + Vue SSR (`Shop/WholesalePage`, model `storefront-vue-wholesale-model.js`). Access rules (login redirect, 404 for accounts without wholesale) stay in the old storefront model route; page is `noindex`, `private, no-store`. Quick order list and paste list post to the real `groothandel/` (old storefront). Preview at `/test/groothandel/`. Prices come from `Wholesale.wholesalePrice` (highest of tier, customer and category discount). Melding: TAK-0171. See ADR 0154.
