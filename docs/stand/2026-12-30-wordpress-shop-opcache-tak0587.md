# WordPress shop: slow admin, larger OPcache (TAK-0587)

- Cause: OPcache on the VPS was full (192 of 192 MB, strings 16 of 16 MB, seen in Site Health), so PHP compiled part of the plugins again at every click in the admin.
- Built: 320 MB and 48 MB for strings in `ops/wpshop/wordpress/php.ini`. Not 384 MB: it counts for the 1400 MB of the container, and the measurement did not ask for more.
- Also built: 4 Apache workers instead of 6 on 4 GB (8 instead of 12 from 8 GB). All workers at the PHP limit of 256 MB plus a full OPcache now fit in the container, whatever the theme and the paid plugins use; before, that could end in a 502.
- Tested in the sandbox with 35 of the 42 active plugins; numbers in `docs/vps-wordpress-shop.md`, "Slow admin". Not tested: the paid plugins, the theme and the data of the real shop.
- Before, on the live shop (server time): products 4.9 to 5.3 s, orders 3.3 to 3.7, dashboard 2.7 to 2.9, profile 2.1 to 2.2, admin-ajax 0.5.
- Open: run `taak 0024 --installeren` on the VPS after the release, together with TAK-0586. Then read Site Health and measure the same pages again.
