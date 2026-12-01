---
titel: Zware lijsten sneller en in porties
---

## Nieuws
- [orderpick] Het overzicht van backorders, de lijst Te picken en de orderpick-app laden sneller bij veel bestellingen.
- [beheer, voorraad] Beheer > Gebruikers en het mutatielogboek van Artikelen laden in porties met *Meer laden*; de Excel-export van mutaties bevat nog steeds alles.

## Changelog
- Backorders, Te picken, orderpick-lijst en historie lopen via de databasepool (`fulfilment.planAsync`, `listHistoryAsync`).
- `/api/admin/users` (zoeken, groep, rol, limit/offset, total) en `/api/stock/movements` (offset, total) pagineren op de server; Beheer en Artikelen laden met Meer laden.
