# WordPress shop: calm menu in the admin (TAK-0605)

- Built: `ops/wpshop/wordpress/zijmenu.php`, mounted by `compose.yaml`. Only CSS and a button; no menu entry is removed, so rights and addresses do not change.
- Choice: one list for everyone, because everyone who works in the shop is an administrator. The full menu is one click away, per user.
- Tested in the sandbox: WordPress 7.2 with WooCommerce and 12 other plugins of the shop, at 1440 and 375 px and with the menu collapsed: the button, the space bar, the choice after a reload, a hidden page by its address.
- Not tested: the menu of the live shop itself (its ids are in the test), Elementor and the paid plugins.
- Open: `taak 0024 --installeren` after the release.
