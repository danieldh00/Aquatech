# Stand 2026-12-17: shop search page in Vue (switch)
Melding: TAK-0158 · ADR 0154 (addendum)

Done: `/zoeken/` as Vue page behind `shopVueSearch` (default off) and on `/test/zoeken/`; DOM equality test (13 variants: no query, results, more than 60, widened, no results, only in stock, preview, special characters, customer types, packagings, analytics); inventory rows for the search handler; Server-Timing header. Measured: 0 px on 12 pairs, Lighthouse equal, TTFB +15 ms at 60 results.

Open: check `/test/zoeken/?q=...` on production after the release; a live TTFB comparison old/new in the app (Bewaking) comes with the next page; next page: CMS/kennisbank.
