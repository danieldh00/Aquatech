# WordPress shop: clicks that did nothing (TAK-0586)

- Built: `ops/wpshop/wordpress/bezoek.php` (loading screen off, store notice above the header), more cookie names in the page cache list of
  `ops/wpshop/edge/nginx.conf`, and 0024 empties the page cache once new settings are accepted.
- Tested in the sandbox: the plugin in a real WordPress, the page cache with the real nginx, and the live pages with the change applied
  in the test browser only (phone and desktop). First possible click on a slow phone: from 9.5 to 2.6 seconds.
- Not tested: the plugin next to the real theme and plugins on the server. After the run: check the header on a phone and `X-Shop-Cache: HIT` with a `_clck` cookie.
- Open: run `taak 0024 --installeren` on the VPS after the release. Left out on purpose: product cards, choice of size, phone menu.
