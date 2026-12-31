# WordPress shop: easier ordering (Melding: TAK-0611)

- Seen as a visitor on 2026-12-31: a product of 83,50 stayed 83,50 in the cart and became 107,09 at the checkout. Cause: a new visitor has no country, so WooCommerce counts 0% VAT.
- New must-use plugin `ops/wpshop/wordpress/verkoop.php`; what it does is in `docs/vps-wordpress-shop.md`, "Easier ordering".
- Test shop (WordPress, WooCommerce, Tax Switch): cart of a new visitor 83,50 before, 107,09 after. An order of three pieces with and without the plugin: 309,16 both times.
- Live pages in a test browser with the changes added there only: product, search, home, both cart pages and checkout, at 1440 and 390 px.
- Not tested: Apple Pay and Google Pay, a real iDEAL payment.
- Not done, by the owner's choice: the text about free delivery at the order button.
- Live after servertaak 0024 with `--installeren`.
