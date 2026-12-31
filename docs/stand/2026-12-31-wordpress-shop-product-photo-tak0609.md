# WordPress shop: product photo right away (Melding: TAK-0609)

- Measured live on 2026-12-31 with PageSpeed: product page 64 on a phone, 91 on a computer. The replay of TAK-0601 (96) missed two things: the photo only counts when it is visible, and the photo slider makes the page jump
  when scripts arrive slowly.
- `ops/wpshop/wordpress/eerstebeeld.php` now adds a few style rules on a product page. The first photo is visible at once and the room for the small photos is kept.
- Real page in a test browser, slow phone connection: photo after 2.5 s (was 7.9 s), layout shift 0.000 (was 0.194). Computer: 2.4 s (was 7.6 s) and 0.000 (was 0.097).
- Choosing a small photo and opening the photo viewer work the same as before, on phone and computer.
- Live after servertaak 0024 with `--installeren`; then measure PageSpeed again.
