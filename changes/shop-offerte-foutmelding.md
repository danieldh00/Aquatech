---
titel: Duidelijke melding bij een mislukte offerteaanvraag
---

## Nieuws
- Lukt een offerteaanvraag vanuit de winkelwagen niet, dan ziet de klant nu een duidelijke melding op de winkelwagen (komt niet in aanmerking, daglimiet bereikt of tijdelijke fout) in plaats van een stille terugkeer.

## Changelog
- Webshop (API-stand): `POST /winkelwagen/offerte` stuurt bij een fout door naar `?offerte=niet|limiet|fout` met een vaste melding op de winkelwagen (`QUOTE_ERRORS` in storefront-order-pages.js); `api-quote-requests.js` geeft 409 en 429 van de API door (daglimiet, ADR 0121). Test in `shop-api-mode.test.js`.
