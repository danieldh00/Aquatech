# Stand 2026-12-17: shop search page in Vue (switch)
Melding: TAK-0158 · ADR 0154 (addendum)

Done: `/zoeken/` as Vue page behind `shopVueSearch` (default off) and on `/test/zoeken/`; DOM equality test (13 variants: no query, results, more than 60, widened, no results, only in stock, preview, special characters, customer types, packagings, analytics); inventory rows for the search handler; Server-Timing header and ttfb.sh for live comparison.

Open: check `/test/zoeken/?q=...` on production after the release; compare TTFB with ttfb.sh before and after switching; pixel and Lighthouse were not re-run in the sandbox (identical normalized DOM and head, same CSS); next page: CMS/kennisbank.
