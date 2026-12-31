# WordPress shop: no Stripe on product pages (Melding: TAK-0614)

- The owner had the buttons of Apple Pay and Google Pay taken off the product pages on 2026-12-31 (setting of the Stripe plugin): no order was ever labelled with them. Cart and checkout keep them.
- Google Pay and hCaptcha were gone at once, but Stripe still loaded its base script there and set cookies before consent. `snelheid.php` stops that, only while the button is off.
- Nothing left that sets cookies on a product page before consent, so `sitediagnose.php` also leaves out "Consent API" while CookieYes and `toestemming.php` are both on. This replaces what the file of TAK-0613 says about that item.
- Test shop (WooCommerce 11.4.2, Stripe 11.3.0): Stripe on the product page before, not after; the same scripts on cart and checkout; with the button on again, Stripe is back.
- Live after servertaak 0024 with `--installeren`. Then check the cookies of a product page on the live shop.
