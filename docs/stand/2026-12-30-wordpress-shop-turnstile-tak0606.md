# WordPress shop: forms without bots (TAK-0606)

- Built: `ops/wpshop/wordpress/formulieren.php` around the Turnstile module of Contact Form 7: loads at the first touch of a form, only for that form, and lets a form through when Cloudflare itself fails. Runbook: `docs/vps-wordpress-shop.md`.
- Tested in a real WordPress 7.2 with Contact Form 7 6.2.7, Flamingo 2.7.0 and the test keys of Cloudflare: sent, sent twice, two forms on a page, a form with empty fields first, a visitor who has to click, refused, no answer, script blocked, script failing twice, Cloudflare down, wrong secret key, a bot that skips the page, no keys.
- Not tested: the real keys (they only work on the address of the shop) and real mail.
- Second part: registration (WooCommerce 11.4.2, Storefront) and reviews: accepted, script blocked, refused, back to the page and again, a bot that posts straight to WordPress, no keys.
- Limit: login and checkout have no check.
