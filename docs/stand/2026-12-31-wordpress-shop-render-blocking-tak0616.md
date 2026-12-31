# WordPress shop: fewer stylesheets before the first view (Melding: TAK-0616)

- Seven more stylesheets wait (`LATER` in `ops/wpshop/wordpress/eerstebeeld.php`): about 41 KB that the first view does not need.
- Real pages in a test browser with a slow connection: first view about half a second earlier, layout shift the same. Lighthouse replay of a product page on a phone: first view 2.4 to 2.1 s.
- Seven pages, phone and computer, old next to new: position, size, colour and font of every element are the same.
- Tried and left out: the stylesheet of the carousel (layout shift 0.42 on the home page) and of the quote button (small jump on a computer).
- Left as it is, no measurable gain: minified theme css (10 KB), `font-display` of the icon fonts (would show wrong characters), longer cache time, smaller thumbnails (28 KB), size of the logo.
- What still holds back the first view is the theme stylesheet (62 KB) and jQuery (37 KB). Changing that means taking the theme apart; not for a shop that is replaced soon.
