# WordPress shop: contrast and a crawlable link to the top (Melding: TAK-0615)

- PageSpeed after TAK-0610: accessibility 97, SEO 92. Left were the contrast of small texts and the link "Back to top" to `javascript:void(0)`.
- The owner first wanted no change of the green, later the same day he did for small texts. Logo and large headings stay.
- `ops/wpshop/wordpress/toegankelijk.php`: nearest colours with a contrast of 4.5, real links, "Uitverkocht" and "Naar boven" in Dutch.
- The live pages with this change in a test browser, phone and computer: accessibility 100 on nine pages; SEO 100 on the six that Google may index.
- Compared per element with and without the style: only the intended texts and buttons get another colour.
- Live after servertaak 0024 with `--installeren`; then measure PageSpeed again.
