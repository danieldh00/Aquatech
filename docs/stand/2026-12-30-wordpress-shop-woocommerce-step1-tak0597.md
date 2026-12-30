# WordPress shop: WooCommerce 10.3.9 and WP File Manager off (TAK-0597, step 1)

- Built: servertaak 0028 (`--klein`, `--terug`, `--status`) with its checks in `ops/wpshop/update/`. Runbook: `docs/vps-wordpress-shop.md`.
- Tested in the sandbox with real containers: update, second run, way back, two failed updates, a run killed halfway (in time and too late).
- Not tested: theme, paid plugins, real payment. The checks of the task itself cover those pages on the live shop, behind the maintenance page.
- Open: one command after the release. Step 2: the other free updates, tried on a closed copy first.
