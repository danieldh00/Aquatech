# 2026-12-17 Shop routes without the old app (TAK-0184)

Moved to nginx/Laravel: static shop files, artikelfoto, media, artikel-pdf, robots.txt, sitemap.xml, llms.txt, productfeed.xml, zoeken/suggesties, adres, btw, uitloggen.

Deliberate deviations from the old storefront (old behaviour was not wrong, but these follow from the new stack):
- nginx static files carry ETag/Last-Modified/Accept-Ranges; shared CSS/JS are not minified in the web image; static files are served also when the shop is off and without the per-visitor limit.
- Non-HTML answers use the base CSP of the new app.
- Laravel route paths are case-sensitive (Express was not): `/BTW/` gives the new 404 page.
- Set-Cookie attribute order differs (same cookie); redirects have an empty body and `Cache-Control: no-store`.
- Settings (web address, indexing) come from the new Beheer.
- zakelijk-aanvraag was not registered in the storefront's API mode (old app answered 405).
- Search and llms.txt slice text by code points, not UTF-16 units (only differs for emoji).
- /btw/ does not clear a dead shop session cookie; the must-change-password redirect is not applied on /zoeken/suggesties/.

Still on the old app: see the PR description (form POSTs, legacy redirects, /sw.js, unknown-path 404, Mollie webhook, view models of TAK-0183).
