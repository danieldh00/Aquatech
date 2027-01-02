---
titel: Transportkosten invullen in het Excel-bestand van Voorraad boeken
---

## Nieuws
- [gegevens.inkoopprijzen] Vul je bij een ontvangst in het Excel-bestand van Voorraad boeken "Transportkosten per eenheid" in, dan tellen die nu mee in de kostprijs en de voorraadwaarde.
- [gegevens.inkoopprijzen] Staat de voorraad er al in? Kies bij Soort "Transportkosten aanvullen" en lees hetzelfde bestand nog een keer in. De aantallen blijven gelijk en er wordt niets dubbel geboekt.

## Changelog
Voorraad boeken leest "Transportkosten per eenheid" uit het Excel-bestand en zet die op de ontvangst. Nieuwe soort "Transportkosten aanvullen" doet dat voor ontvangsten die al geboekt zijn, zonder mutatie. Een vrachtfactuur gaat voor. Kolommen die niet worden ingelezen heten "(alleen info)". Melding: TAK-0679.
