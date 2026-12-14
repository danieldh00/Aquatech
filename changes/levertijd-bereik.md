---
titel: Levertijd van een leverancier als bereik
---

## Nieuws
- [voorraad] Bij de leveranciers van een artikel kun je de levertijd nu als bereik invullen, bijvoorbeeld 50-60 dagen. Een enkel getal werkt nog zoals voorheen.

## Changelog
Melding: TAK-0038. Migratie 126: `item_suppliers.lead_days_min` (ondergrens; leeg = gelijk aan `lead_days`). `lead_days` blijft de bovengrens, dus alle berekeningen (levertijd in de webshop) gebruiken het maximum. `sanitizeItemSuppliers` leest een getal of een bereik (`parseLeadRange`); het veld in het leveranciersblok is een tekstveld dat "50-60" toont. Prijslijst-import zet min en max gelijk.
