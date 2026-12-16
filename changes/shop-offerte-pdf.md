---
titel: Offerte als PDF downloaden in de webshop
---

## Nieuws
- Zakelijke klanten kunnen hun offerte in Mijn account > Offertes downloaden als PDF.

## Changelog
Melding: TAK-0044. `GET /api/shop/account/quotes/{quote}/pdf` (eigen offerte, JSON met base64) en shoproute `/account/offertes/:id/offerte.pdf` met knop "Download als PDF" op de offertepagina. Tests: `ShopQuotesTest`, `storefront-shop-quotes.test.js`.
