---
titel: Webshop in nieuwe techniek: offerte aanvragen en accountformulieren
---

## Nieuws
- Webshop (nieuwe techniek): het formulier *Offerte aanvragen* onder de winkelwagen (zakelijke klanten) is nu ook in de nieuwe techniek gebouwd en gaat mee met de schakelaar voor inloggen en Mijn account.

- Webshop (nieuwe techniek): projectlijst in de winkelwagen zetten of verwijderen, offerte als PDF downloaden en akkoord geven, een bestelling opnieuw in de winkelwagen zetten, een bestelling wijzigen en de eigen pakbon bekijken werken nu in de nieuwe techniek. Ze werken meteen, zonder schakelaar.

## Changelog
- Shop quote request form `/winkelwagen/offerte/` in Vue (Melding: TAK-0176): `accountRoute` with view model `quoteFormModel` (storefront-vue-account-model.js), Vue component `AccountQuoteForm.vue`, Laravel route under switch `shopVueAccount`, test address `/test/winkelwagen/offerte/`, nginx exact locations (GET/HEAD to Laravel, the form POST stays with the old storefront). DOM equality in `account-page.test.ts`, routing in `ShopAccountPageTest`, inventory rows proven.
- Shop account forms in Laravel, live without switch (Melding: TAK-0176): `backend/app/Domains/Webshop/Storefront/Forms/` handles POST `/account/projectlijsten/<id>/winkelwagen|verwijderen/`, GET `/account/offertes/<id>/offerte.pdf`, POST `/account/offertes/<id>/akkoord/`, POST `/bestelling/<id>/opnieuw|wijzigen/`, GET `/bestelling/<id>/pakbon.pdf` (account forms also under `/test/`) with the redirects, notices and cart cookie of the old storefront; ownership, cross-site check and per-account limits on the server. `CustomerOrderChanges` shared with the shop API. nginx sends these paths to Laravel for every method. Tests `ShopFormsTest`.
