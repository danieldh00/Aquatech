---
titel: Webshop in nieuwe techniek: offerte aanvragen
---

## Nieuws
- Webshop (nieuwe techniek): het formulier *Offerte aanvragen* onder de winkelwagen (zakelijke klanten) is nu ook in de nieuwe techniek gebouwd en gaat mee met de schakelaar voor inloggen en Mijn account.

## Changelog
- Shop quote request form `/winkelwagen/offerte/` in Vue (Melding: TAK-0176): `accountRoute` with view model `quoteFormModel` (storefront-vue-account-model.js), Vue component `AccountQuoteForm.vue`, Laravel route under switch `shopVueAccount`, test address `/test/winkelwagen/offerte/`, nginx exact locations (GET/HEAD to Laravel, the form POST stays with the old storefront). DOM equality in `account-page.test.ts`, routing in `ShopAccountPageTest`, inventory rows proven.
