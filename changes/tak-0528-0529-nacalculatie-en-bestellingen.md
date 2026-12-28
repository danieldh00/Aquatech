---
titel: Nacalculatie en bestellingen betrouwbaarder
---

## Nieuws
- [werkorders.inzien] De nacalculatie van een werkorder telt meerwerk en uren niet meer dubbel en laat zien wat er nog ontbreekt.
- [verkooporders.inzien] Een bestelling waarvoor te weinig voorraad is, staat direct in Backorders en telt mee in het Bestelvoorstel.
- [verkooporders.volledig] Wordt de rest van een bestelling niet meer geleverd, dan sluit je hem af met "Rest laten vervallen". Wat al betaald was, wordt gecrediteerd en terugbetaald.
- [verkooporders.volledig] Een bestelling die helemaal is terugbetaald, kun je nu annuleren.
- [verkooporders.inzien] Wijzig je een webshopbestelling, dan volgen staffelprijs en verzendkosten dezelfde regels als bij het afrekenen. Een aantal als "1.250" wordt gelezen als 1250.
- [verkooporders.bewerken] Een nieuwe bestelling verlaten vraagt eerst of je hem als concept wilt opslaan. Een concept opent weer met alles wat was ingevuld; voorheen kon het leeg openen.
- [facturen.inzien] Ontbreekt de factuur van een levering, dan zie je dat op de bestelling en maak je hem met één klik. Terugbetalingen die mislukken of nog niet gecrediteerd zijn, staan bij de openstaande punten.

## Changelog
Melding: TAK-0528 en TAK-0529 (auditbevindingen).
- Werkorders: nacalculatie, archiveren en facturatie volgens ADR 0170, zie `docs/features/work-orders.md` en `docs/features/archive.md`.
- Bestellingen: tekort bij plaatsen telt mee in Backorders en Bestelvoorstel; wijzigen volgt de regels van de kassa (`OrderChangeTerms`).
- `POST /api/webshop/orders/{order}/drop-rest`: rest laten vervallen met creditnota en terugbetaling.
- Terugbetalingen: `uncounted_reason` (migratie 0673), annuleren na volledige terugbetaling, openstaande punten voor mislukte en niet-gecrediteerde terugbetalingen.
- Idempotency-Key op terugbetalen en op bevestigen van een handmatige bestelling; een concept wordt één keer bevestigd.
- Schermen: getallen via `inputToInt`, getypte aantallen en volgcodes blijven staan, vraag bij verlaten op Nieuwe bestelling, Verzenden en Zending.
