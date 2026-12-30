# WordPress shop: the status monitor checks ordering (TAK-0607)

- Built: `ops/wpshop/wordpress/bestelcontrole.php` (cart, checkout page, payment methods, PHP errors), two checks in `status/status.php`, and an outage after two missed backups. How it works: `docs/features/wordpress-shop-status.md`.
- Tested in a sandbox with real WordPress and WooCommerce, and with stand-ins in `0024-status.test.sh`.
- Open: one command with servertaak 0024 (it empties the page cache), then a look at the monitor.
