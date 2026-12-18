# Wholesale window in Vue

`/groothandel/` is drawn by Laravel + Vue SSR (`Shop/WholesalePage`). Access rules (login redirect, 404 for accounts without wholesale) and the page data are built in Laravel (Melding: TAK-0183); the page is `noindex`, `private, no-store`. Quick order list and paste list post to `groothandel/`, handled by `ShopWholesaleFormController` (TAK-0184). Preview at `/test/groothandel/`. Prices: highest of tier, customer and category discount. Melding: TAK-0171. See ADR 0154. The old storefront is gone (TAK-0201).
