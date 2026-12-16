---
titel: Klantkaart toont offertes, werkorders en facturen van de klant
---

## Nieuws
- [klanten] Op de klantkaart staan weer de offertes, werkorders en facturen van de klant. Elke regel opent het document; je ziet alleen de blokken waar je het recht voor hebt.

## Changelog
`GET /api/customers/{customer}` geeft `quotes`, `work_orders` en `invoices` per recht (`CustomerCard::documents`); blok `CustomerDocumentsCard.vue` (Melding: TAK-0104).
