---
titel: Omgezette artikelcodes blijven werken in lopende werkorders en offertes
---

## Nieuws
- [voorraad, werkorders] Na het omzetten naar sprekende codes blijven open werkorders en offertes met de oude code gewoon werken: reserveren, afboeken, factureren en nacalculatie vinden het artikel via het oude nummer.

## Changelog
Audit 1.47.8 FU-01: `stock.currentCodesOf` (oude nummers uit `item_aliases`) wordt gebruikt door `syncWorkOrder`/`forWorkOrder`/`resyncOpen`, handmatig afboeken (`issue`), `saleInfo` (ook onder het oude nummer, met `code` = huidige code; geeft prijzen, nacalculatie, offertemarge en planner-assortiment) en `resolveQuoteLines` (Omzetten naar bestelling). `InvoiceCore.fromWorkOrder` vergelijkt offerteregels en verbruik op de huidige code (geen dubbele regel meer). Na het omzetten werkt `resyncOpen` de reserveringen van open werkorders bij. Tests: `code-conversion-references.test.js`.
