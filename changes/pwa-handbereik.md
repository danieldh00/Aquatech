---
titel: Mobiele app: knoppen binnen handbereik
---

## Nieuws
- [voorraad, orderpick] In de mobiele app staan de terugknop en de belangrijkste knoppen nu onderin, net boven het menu, binnen bereik van je duim.
- [voorraad, orderpick] Op het startscherm staan de knoppen en het zoekveld onderin. Bovenin zie je wat aandacht nodig heeft.
- [voorraad, orderpick] Je naam bovenin is een rondje met je initialen. Tik erop voor je naam en Uitloggen.
- [voorraad, orderpick] Picken, Ontvangen en Tellen verversen vanzelf. De knop Vernieuwen is weg en Ontvangen zonder inkooporder is een gewone knop onderin.

## Changelog
- PWA (Melding: TAK-0036): `PwaActionBar.vue` (terugpijl + `#pwa-action-slot` boven de tabbalk, niet op Start); schermen teleporteren hun hoofdacties (`ACTION_SLOT`, `inPwa()` in `src/pwa/in-pwa.ts`). Bovenste terugpijl en de links "← …" in de schermen vervallen.
- Startscherm: lezen bovenin, tegels (met icoon) en zoeken onderin, sticky boven de tabbalk.
- Avatar met initialen in de bovenbalk; popup met naam en Uitloggen.
- Orderpick-schermen in de app: geen Vernieuwen, verversen elke minuut en bij terugkeer naar de voorgrond; op de pc ongewijzigd.
- Tabbalk max. 5 plekken; meer schermen = "Meer" met een lijst boven de balk.
