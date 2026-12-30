# WordPress shop: product page sooner in view (TAK-0601)

- Built: `eerstebeeld.php` (cookie banner at the start, own fonts, later stylesheets), service `voorverwarmen`, page cache without the country, tunnel only replaced when it changed. Runbook: `docs/vps-wordpress-shop.md`.
- Measured by replaying the live product page (Lighthouse, phone): 76 to 78 before, 95 to 96 after; computer 98 to 100. Google measures from further away, so its figures stay lower.
- Tested in a real WordPress behind the real containers with servertaak 0024: orders after accepting, refusing and without a choice; a changed price empties the cache and it is filled again within about a minute (small shop); no failed request while the containers are replaced.
- Not tested: the real tunnel, a real phone, a real payment.
- Limit: products in stock still load Stripe for the quick payment buttons (about 0.5 MB); that is a choice for the owner.
