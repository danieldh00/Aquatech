# WordPress shop: contrast on all page types and a description for Google (Melding: TAK-0619)

- PageSpeed after TAK-0615 and TAK-0616: product and home page 100 for accessibility and SEO, a category page 97 and 92. All page types checked for the same two points.
- Contrast: tile names of categories, "in backorder", names and dates on the blog, about us, order tracking and "not found". A rule of TAK-0615 for the dark blue home page also made titles on the white about us page lighter; it now names `.home`.
- 56 of 97 categories, 7 of 40 sampled products and most pages had no meta description. New must-use plugin `ops/wpshop/wordpress/omschrijving.php`; what it takes is in `docs/vps-wordpress-shop.md`, "Description for Google".
- Tested in an own WordPress with WooCommerce and Yoast SEO (free version), and the colours on the live pages in a test browser, phone and computer.
- Left alone: demo parts of the theme (footer blocks, mega menus, a portfolio item) that are in the sitemap.
- Live after servertaak 0024 with `--installeren`; then measure PageSpeed again.
