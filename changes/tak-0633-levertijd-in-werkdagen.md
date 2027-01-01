---
titel: Levertijd in werkdagen, ook als bereik
bump: minor
---

## Nieuws
- [artikelen.volledig] Bij een artikel met "In nalevering" vul je de levertijd nu in werkdagen in, als één getal of als bereik zoals 5-10. Dat kan ook bij "Bulk bewerken".
- [beheer] De webshop toont elke levertijd nu in werkdagen: "Leverbaar in 5-10 werkdagen". Ook de levertijden bij Beheer > Webshop > Verzenden tellen nu als werkdagen; controleer daar je getallen.
- [beheer] Achter elke levertijd in de webshop staat een "?" met uitleg. De tekst pas je één keer aan bij Beheer > Webshop > Verzenden.

## Changelog
- Melding: TAK-0633. Nieuwe kolom `articles.stock_display_days_min` (migratie 0692), `stock_display_days` blijft de bovengrens. Eén zin voor elke levertijd (`ShippingQuote::leadSentence`), overal werkdagen; de keuze "Soort dagen" is weg. De levertijd bij "In nalevering" telt nu ook mee in de winkelwagen en bij het afrekenen, en staat bij nog te leveren artikelen zonder verwachte datum. Uitleg achter de "?" in `shipping.lead_help`.
