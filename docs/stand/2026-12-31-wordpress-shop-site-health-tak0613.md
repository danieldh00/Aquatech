# WordPress shop: Site Health without false alarms (Melding: TAK-0613)

- New must-use plugin `ops/wpshop/wordpress/sitediagnose.php`; what it does is in `docs/vps-wordpress-shop.md`, "Site Health without two false alarms".
- Test shop (WordPress 7.2, WooCommerce 11.4.2, our nginx): both false alarms before, none after, the number in the menu one lower. All other items stay. With a broken connection, or without the cache, the item is back.
- Live on 2026-12-31: the shop was registered at WordPress.com again, without a user. Cause not found: opening the admin pages of WooCommerce in the test shop does not do it. Hence the block on a new registration.
- Before consent on the live shop: nothing from Google Analytics, Clarity or Leadinfo. On a product page Stripe, Google Pay and hCaptcha do place cookies, so the item "Consent API" stays.
- Live after servertaak 0024 with `--installeren`; an existing registration is disconnected by hand after that.
