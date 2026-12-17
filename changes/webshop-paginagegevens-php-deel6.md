---
titel: De webshop draait volledig in de nieuwe app
---

## Nieuws
- Afrekenen, de bestelpagina, de aanmeldpagina van de planner en de standaard juridische pagina's (algemene voorwaarden, privacy, herroeping, cookies) halen hun gegevens nu uit de nieuwe app. Ook onbekende adressen, oude adressen en adressen zonder slash beantwoordt de nieuwe app. Voor klanten verandert er niets.
- [beheer] Nieuwe controle in Beheer > Systeem > Bewaking: "Verkeer naar de oude winkel-app" telt verzoeken die nog bij de oude webshop komen (alleen bij een noodschakelaar of voorbeeldweergave). De controle "Snelheid webshop: oude en nieuwe pagina" is vervallen.

## Changelog
- Melding: TAK-0183 (part 6). Laravel builds the view models of /afrekenen/ and /bestelling/<id>/ (OrderPageModel), the planner sign-up page (AccountPageModel::planner) and the default legal pages (ShopLegalPages, ShopCookieNotice), proven equal to the old storefront on 440 checkout/order and 120 legal page cases.
- ShopFallback answers every other shop address like the old app: 404 page, no-slash redirects, old app addresses, /sw.js; /api/health from Laravel. nginx: @shop_fallback for location / and every 418, no more 5xx fallback to the old storefront.
- Bewaking check oude-winkel-verkeer (nginx mirror of @old_shop and :8082 view models to /__old_shop_seen) replaces shop-ssr-snelheid.
- Security: POST /api/shop/prices with a shop session (X-Shop-Session) prices only for that session's customer; without the header (the old storefront's server call) unchanged until that storefront is removed.
- The product funnel counts a visit only after the page was drawn.
