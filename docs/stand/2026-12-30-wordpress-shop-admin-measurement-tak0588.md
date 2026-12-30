# WordPress shop: where the time of an admin page goes (TAK-0588)

- Why: after TAK-0587 every admin page still takes 2 seconds or more, also the empty profile page. The cause is not known.
- Built, temporary: `ops/wpshop/wordpress/meting.php`, mounted by `compose.yaml`. How to use and remove it: `docs/vps-wordpress-shop.md`.
- Tested in the sandbox: WordPress with WooCommerce and two other plugins, 12 admin pages without a warning; nothing for an editor, a visitor, ajax or a page without the parameter.
- Not tested: the paid plugins and the theme of the real shop.
- Open: `taak 0024 --installeren` after the release, measure, advise, then remove the script. No object cache (Redis) before the measurement points at the database.
