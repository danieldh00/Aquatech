# WordPress shop: status monitor with a mail check (TAK-0604)

- Built: `/health` and `/health/logs` of the old shop (`ops/wpshop/wordpress/status/`), the must-use plugin `mailcontrole.php`, the token and the moment of the last backup in servertaak 0024. Runbook: `docs/features/wordpress-shop-status.md`.
- Tested in a sandbox with real WordPress, WooCommerce and WP Mail SMTP behind our nginx, and a stand-in for SMTP2GO.
- Not tested: the real SMTP2GO account, and whether the key of the shop may read returned mails.
- Open: one command with servertaak 0024, the monitor in the dashboard, then a check on the live shop.
