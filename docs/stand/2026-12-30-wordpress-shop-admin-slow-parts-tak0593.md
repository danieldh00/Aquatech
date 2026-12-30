# WordPress shop: two slow parts of the admin skipped (TAK-0593)

- Built: `ops/wpshop/wordpress/beheer.php`, mounted by `compose.yaml`. The measuring script is gone, and 0024 removes the empty file that Docker leaves behind for it.
- Tested in the sandbox with the real plugins (latest versions of WooCommerce, Google for WooCommerce and WooCommerce Tax): both functions are off the hook, admin pages answer 200.
  WooCommerce Tax does not start its tracking part in an unconnected test shop, so its real function was put on the hook by hand.
- Not tested: the versions of the live shop (older), the VAT rates at checkout (that code is not touched).
- Before, on the live shop (total per page): profile 2.1 to 2.4 s, products 3.6 to 4.9, orders 2.6 to 2.8, dashboard 2.6 to 3.8.
- Open: `taak 0024 --installeren` after the release, then measure the same pages again.
