---
titel: Btw-nummer controleren via VIES
---

## Nieuws
- [klanten, voorraad] Bij een klant of leverancier controleer je het btw-nummer met één knop bij VIES. Is het geldig, dan vult het systeem een lege naam en een leeg adres in en zie je wat VIES anders noemt, voordat je opslaat. De uitslag en de datum staan bij de relatie.
- In de webshop kunnen ingelogde klanten bij het afrekenen een btw-nummer invullen. Het nummer wordt gecontroleerd en vult de bedrijfsnaam en het adres vooraf in; de bestelling blijft met 21% btw. Lukt de controle niet, dan markeert het beheer de bestelling met "btw-nummer nog controleren".

## Changelog
Melding: TAK-0024. Migratie 123 (positie in `PG_MIGRATIONS`): `vat_status` en `vat_checked_at` op `users` en `suppliers`.
- `verkoop/vat-checks.js`: `lookup` (VIES vragen, niets schrijven; geeft naam, adres en het adres in delen) en `record` (uitslag bij klant of leverancier bewaren). `webshop/vies.js` geeft nu ook het adres.
- Routes: `GET /api/customers/vat-lookup` (nu met adres), `POST /api/customers/:id/vat-check`, `GET /api/suppliers/vat-lookup`, `POST /api/suppliers/:id/vat-check`, `POST /api/admin/web-orders/:id/vat-check`. Klant en leverancier bewaren de uitslag bij aanmaken en bij een gewijzigd btw-nummer; een VIES-storing houdt het opslaan niet tegen (status `onbereikbaar` = nog controleren).
- Webshop: `GET /btw/` (ingelogd, 10 per minuut per bezoeker) en een optioneel veld Btw-nummer bij afrekenen voor niet-zakelijke accounts; de uitslag staat in `data.vatCheck` van de bestelling. De btw wordt nooit verlegd door dit veld.
- Frontend: `shared/vat-check.js` (klantkaart, nieuwe klant, leveranciersformulier), `storefront-checkout.js`, orderdetail in Beheer.
