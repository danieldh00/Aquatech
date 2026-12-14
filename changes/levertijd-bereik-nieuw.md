---
titel: Levertijd van een leverancier als bereik (nieuwe app)
---

## Nieuws
- [voorraad] Bij de leveranciers van een artikel kun je de levertijd nu als bereik invullen, bijvoorbeeld 50-60 dagen. Een enkel getal werkt nog zoals voorheen.

## Changelog
Melding: TAK-0038, nieuwe stack. Migratie 0171: `article_suppliers.lead_days_min` (ondergrens; leeg = gelijk aan `lead_days`, dat de bovengrens blijft, dus berekeningen gebruiken het maximum). De API geeft en neemt `lead_days_min` en `lead_days`; een bereik met een ondergrens boven de bovengrens of zonder bovengrens geeft 422. Het veld in het leveranciersblok is een tekstveld ("50-60" of "50"). De import uit de oude database neemt `lead_days_min` mee als de kolom bestaat.
