---
titel: Reistijd en tijd in de werkplaats per klus
---

## Nieuws
- [offertes.inzien] Een installatie-offerte laat bij Uren en arbeid ook de reistijd en het totaal voor de planning zien. De prijs verandert daar niet door.
- [offertes.inzien] Vul bij Uren en arbeid in hoeveel uur in de werkplaats gebeurt. Je ziet dan meteen hoeveel uur er op locatie overblijft. Met het vinkje Prefab geef je per artikel aan wat in de werkplaats wordt voorbereid.
- [werkorders.inzien] De werkorder toont de tijd in de werkplaats, op locatie en onderweg, en een lijst met wat in de werkplaats wordt voorbereid. Dat staat ook op de werkbon in de mobiele app.
- [planning.inzien] Een werkorder zonder eindtijd is in de planning elke dag zo lang als het werk op locatie plus de reistijd van die dag.
- [werkorders.bewerken] Een lege werkorder zonder titel wordt nu gewoon opgeslagen, met de titel "Werkorder".

## Changelog
Melding: TAK-0411, TAK-0417, TAK-0433. `result.planning` on an Installatie quote (time on site, travel, total, days, installers), `installation.workshop_minutes_hundredths` and `prefab` on material lines and parts; `data.workshop_hours`, `data.materials.*.prefab` and `data.travel.installers` on a work order, `day_hours` (one working day, travel included) in its list. Stored in the existing jsonb columns, no migration. A work order from a quote without a crew takes the days of the quote; its nacalculatie then counts the travel of all installers in the price. An empty title of a work order is accepted and becomes "Werkorder" (TAK-0433).
