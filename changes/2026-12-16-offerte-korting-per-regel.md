---
titel: Korting per offerteregel
---

## Nieuws
- [offertes] Elke offerteregel heeft nu een veld Korting: typ 10% of een bedrag per stuk (2,50). De bruto prijs blijft staan, het totaal van de regel en van de offerte rekent mee. De korting op de hele offerte komt daar nog overheen.
- [offertes] Op de PDF en in de offerte die de klant ziet staan Prijs, Korting, Netto en Totaal, zodra minstens één regel korting heeft.

## Changelog
TAK-0079: `quote_lines.discount_type|discount_bp|discount_cents` (migratie 0322), `Quotes/LineDiscount`, netto prijs per stuk in totalen, marge, PDF, openbare offerte en in de factuur/bestelling/werkorder uit de offerte.
