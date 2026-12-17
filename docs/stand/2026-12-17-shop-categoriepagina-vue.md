# Stand 2026-12-17: shop category pages in Vue (switch)
Melding: TAK-0155 · ADR 0154 (addendum)

Done: `/groep/` and `/categorie/` as Vue pages behind `shopVueBrowse` (default off) and on `/test/groep/`, `/test/categorie/`; DOM equality test (16 variants: customer types, VAT view, filters, sorting, paging, preview, analytics, packagings, planner promotion); inventory of the old shop with a guard test; product switch hands addresses without trailing slash to the old storefront.

Open: check the test pages on production after the release; measure (Lighthouse, TTFB) before the switch is turned on; next page: search.
