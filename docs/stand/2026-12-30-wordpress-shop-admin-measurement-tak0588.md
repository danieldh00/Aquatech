# WordPress shop: where the time of an admin page goes (TAK-0588)

- Why: after TAK-0587 every admin page still takes 2 seconds or more, also the empty profile page. The cause is not known.
- Built, temporary: `ops/wpshop/wordpress/meting.php`, mounted by `compose.yaml`. How to use and remove it: `docs/vps-wordpress-shop.md`.
- Tested in the sandbox: WordPress with WooCommerce and two other plugins, 12 admin pages without a warning; nothing for an editor, a visitor, ajax or a page without the parameter.
- Not tested: the paid plugins and the theme of the real shop.
- Result (live shop, 2026-12-30): Google for WooCommerce 0.9 to 1.1 s and WooCommerce Tax 0.3 s on every admin page, database 0.1 to 0.3 s. The script is removed again; follow-up in the status file of the next change.
