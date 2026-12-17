# 2026-12-17 Shop routes without the old app (TAK-0184)

Moved to nginx/Laravel: static shop files, artikelfoto, media, artikel-pdf, robots.txt, sitemap.xml, llms.txt, productfeed.xml, zoeken/suggesties, adres, btw, uitloggen.

Form POSTs moved to Laravel (nginx `return 419` -> `@shop_form`, never re-sent, with and without trailing slash, also under /test/):
inloggen, registreren, wachtwoord-vergeten, wachtwoord-herstellen, e-mail-bevestigen, account/bevestigen, account/zakelijk
(ShopAccountFormController); winkelwagen actions, winkelwagen/samen, voorraadmelding, winkelwagen/offerte, winkelwagen/projectlijst
(ShopCartFormController); contact (ShopContactFormController); groothandel bestellen/plakken/opnieuw (ShopWholesaleFormController).
They call the same API controllers the storefront called in API mode, in-process (ShopAccountApi), with the same buckets.

Deliberate deviations from the old storefront (old behaviour was not wrong, but these follow from the new stack):
- Laravel's weak ETag hashes with SHA-256 (Express: SHA-1, flagged by Semgrep); same shape and 304 rules, tags differ from the old app once.
- nginx static files carry ETag/Last-Modified/Accept-Ranges; shared CSS/JS are not minified in the web image; static files are served also when the shop is off and without the per-visitor limit.
- Non-HTML answers use the base CSP of the new app.
- Laravel route paths are case-sensitive (Express was not): `/BTW/` gives the new 404 page.
- Set-Cookie attribute order differs (same cookie); redirects have an empty body and `Cache-Control: no-store`.
- Settings (web address, indexing) come from the new Beheer.
- zakelijk-aanvraag was not registered in the storefront's API mode (old app answered 405).
- Search and llms.txt slice text by code points, not UTF-16 units (only differs for emoji).
- /btw/ does not clear a dead shop session cookie; the must-change-password redirect is not applied on /zoeken/suggesties/.
- Refused forms are drawn by the Vue page instead of the old HTML page (same design, the Vue pages are proven DOM-equal): the quote form (422), the contact page (422/429/503) and the wholesale window with its outcome. The wholesale outcome block and the kept pasted list are new in the Vue page, proven DOM-equal to noticeBlock (wholesale-page.test.ts).
- account/zakelijk error re-render keeps the other blocks of the GET model (project lists, quotes, verification); the old page left them out.
- The funnel step cart_add skips signed-in staff as "signed in and not a customer" (the old check was the staff flag of the viewer).
- The wholesale window resolves codes through the API pricer (ShopPricer, as checkout does) instead of the storefront catalogue list; a code the pricer knows but the old quick order list hid would now be accepted.
- Contact messages are audited by the API (webshop.contact_sent); the old storefront's own audit row went to the old database.

Still on the old app after this PR:
- Page view models (/__shop-vm/) for the pages TAK-0183 has not built in Laravel yet (product, groep/categorie, zoeken, winkelwagen, afrekenen, bestelling, account pages, groothandel, planner) and the re-render of refused forms that draws from them.
- Fallbacks: a page with its switch off, an address without trailing slash (the old storefront redirects it), deeper unknown paths below a page prefix, a Laravel 5xx on a page (fastcgi_intercept_errors).
- The catch-all `location /`: unknown paths (old 404 page), legacy redirects of the old app, /sw.js and /manifest.json of the old app.
- /api/health (update script and monitoring of the old app).
