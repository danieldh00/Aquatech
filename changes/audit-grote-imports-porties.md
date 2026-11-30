---
titel: Grote imports in porties, back-ups alleen door hoofdbeheerder, extra indexen
---

## Nieuws

- Een grote Excel-import van artikelen of een leveranciersprijslijst verwerkt de regels in porties, zodat de webshop, de orderpick-app en betalingen tijdens de import gewoon blijven werken. [voorraad]
- De bewaartermijn van de back-ups kan alleen nog een hoofdbeheerder wijzigen, en een bewaartermijn van 0 (back-ups uit) geeft nu een waarschuwing in Bewaking. [beheer]

## Changelog

- `applyItemImport` en `applyPriceList` zijn asynchroon en geven na elke 25 regels de eventloop vrij; de artikelimport werkt de open werkorders één keer bij voor alle nieuwe codes (`create` met `resync: false`, daarna één `resyncOpen`) in plaats van na elk artikel (audit 1.47.8, TE-06).
- Instelling `backupKeepDays` (wijzigen en terugzetten) vraagt een hoofdbeheerder (403 `forbidden`); de bewakingscontrole `back-up` meldt een waarschuwing bij bewaartermijn 0 in plaats van de controle over te slaan (BV-07).
- Migratie 107: `stock_reservations` krijgt een eigen `id` als primaire sleutel (DB-05) en indexen met `tenant_id` vooraan op `invoices.quote_id`, `stock_items.main_group_id` en `item_together.other_id` (DB-07).
