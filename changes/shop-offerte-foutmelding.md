---
titel: Duidelijke melding bij een mislukte offerteaanvraag
---

## Nieuws
- Lukt een offerteaanvraag vanuit de winkelwagen niet, dan ziet de klant nu een duidelijke melding op de winkelwagen (komt niet in aanmerking, daglimiet bereikt of tijdelijke fout) in plaats van een stille terugkeer.

## Changelog
- Webshop (API-stand): `POST /winkelwagen/offerte` stuurt bij een fout door naar `?offerte=niet|limiet|fout` met een vaste melding op de winkelwagen (`QUOTE_ERRORS` in storefront-order-pages.js); `api-quote-requests.js` geeft 409 en 429 van de API door (daglimiet, ADR 0121). Test in `shop-api-mode.test.js`.
- Webshop (API-stand): verzendmethodes, tarieven, levertijden en de vrijgave voor zoekmachines komen uit Beheer van de nieuwe stack (veld `shipping` en `seo` in `GET /api/shop/catalogue`, ADR 0123); `shippingSetting`/`seoSetting` in api-storefront-data.js zetten ze om naar de oude vorm, zonder die velden geldt de eigen instelling. Test in `shop-api-mode.test.js`.
