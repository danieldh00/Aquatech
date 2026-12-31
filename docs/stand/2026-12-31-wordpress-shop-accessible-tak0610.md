# WordPress shop: accessible (Melding: TAK-0610)

- PageSpeed gave the home page 86 for accessibility on 2026-12-31. The same check on six kinds of pages: 83 to 89, the same on a phone and a computer.
- `ops/wpshop/wordpress/toegankelijk.php` solves it: zooming, main part, double links without a name, quantity field and heading levels. The look stays the same.
- The live pages with this change in a test browser: 97 on all six, phone and computer.
- The last 3 points are the contrast of small green text. The green belongs to the logo and stays (owner, 2026-12-31).
- Not tested: a real iPhone (fields of 16 px, so it does not zoom in by itself at a tap).
- Live after servertaak 0024 with `--installeren`; then measure PageSpeed again.
