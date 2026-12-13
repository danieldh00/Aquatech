---
titel: Factuur in verpakkingen omrekenen naar stukprijs
---

## Nieuws
- [voorraad] Bij *Factuur inlezen* op een inkooporder: telt de factuur een verpakking per doos of zak, dan rekent de app aantal en prijs om naar stuks. Onder het aantal zie je wat er op de factuur stond.

## Changelog
- Nieuwe stack, Melding: TAK-0030 (aanvulling ADR 0131, geen migratie): `InvoiceComparison` rekent een factuurregel in verpakkingen (eenheid = naam van de verpakking, of aantal × stuks per verpakking = geboekt) om naar stuks en stukprijs; `document_pack` in het antwoord en onder het aantal in `OrderInvoiceCard`. Koppelen op aantal houdt ook rekening met verpakkingen.
