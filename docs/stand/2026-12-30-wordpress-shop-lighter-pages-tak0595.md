# WordPress shop: lighter home page and product pages (TAK-0595)

- Built: `ops/wpshop/wordpress/snelheid.php` (WebP copies, no slider, no mouse zoom on phones, no Stripe on a sold-out product), the store notice in its
  place from the start (`bezoek.php`), and how long browsers keep files (`ops/wpshop/edge/nginx.conf`). Runbook: `docs/vps-wordpress-shop.md`.
- Measured before (PageSpeed, phone): product page 5.9 MB and score 36, home page 2.4 MB and score 50, Over ons 2.0 MB and score 82. The store notice was 0.124 of the layout shift on all three.
- Tested in the sandbox: a real WordPress with WooCommerce and Stripe (phone and desktop, in stock and sold out), the real nginx, and the live product page with
  the notice, zoom, slider and Stripe changes applied in the test browser only.
- Not tested: the WebP copies next to the real theme and plugins on the server. The score after it is not known; check with a new report, twice, because the first
  one from another country can come before the page is in the cache.
- Open: run `taak 0024 --installeren` on the VPS after the release. Left out on purpose: the background photo of the home page (set in Elementor) and the Google scripts.
