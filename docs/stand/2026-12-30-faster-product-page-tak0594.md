# Faster product page (TAK-0594)

- Built: medium picture (1100 px) next to the small one, used on the product page; priority for the main photo; `width` and `height` on product pictures; three fonts preloaded, all fonts cached for a year. How it works: `docs/features/article-media.md`.
- Measured with Lighthouse in the sandbox, same page and same 1 MB PNG, median of 3 runs. Mobile: score 76 to 99, LCP 7.1 s to 2.0 s, page 1161 kB to 144 kB. Desktop: score 97 to 100, LCP 1.3 s to 0.5 s.
- Compared with the old shop code at 1440 and 375 px on home, search and eight product pages: every product picture has the same place and size (at most 1 px difference), for wide, tall, square and tiny pictures.
- Left out: splitting `winkel.css` into a part for the first view (about 0.3 s on a slow phone). That needs a rebuild of the stylesheet.
- Migration 0683 adds one empty column; until a medium picture exists, the shop gives the original.
- Existing pictures: made by the browser of whoever has the app open with `artikelen.volledig`, behind the screens, so no button. Chosen over a job on the server, because that needs an image library in the server image (ADR 0041 leaves it out on purpose, and the melding asks for no new dependency).
- Owner: nothing to do.
