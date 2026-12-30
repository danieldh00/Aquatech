# WordPress shop: second round of lighter pages, measuring after consent (TAK-0600)

- Built: `toestemming.php` (Google, Clarity, Leadinfo wait for the cookie banner), backgrounds of Elementor in `snelheid.php`, product card and WhatsApp button in `bezoek.php`, more extensions in `$visitor_cookie`. Runbook: `docs/vps-wordpress-shop.md`.
- Tested on the live pages with the change only in the test browser: no request before the choice or after refusing; after accepting and on the next page the first visit goes out as granted. Card clicks, cart button and refuse button on a phone. Home page on phone and desktop looks the same.
- Not tested: a real order with a purchase conversion after accepting.
- Open: one command with servertaak 0024 after the release, then a check on the live shop.
