---
titel: Mobiele app: tabbalk, terugpijl en netter ontwerp
---

## Nieuws
- De mobiele app heeft onderin een zwevende, doorschijnende tabbalk (Start, Inkoop, Picken, Ontvangen, Tellen) in plaats van het zijmenu.
- Elk scherm opent bovenaan en begint onder de balk; in de balk staat een terugpijl en tik je op je naam om uit te loggen.
- Picken, Ontvangen en Tellen zijn aparte schermen zonder schakelaar bovenin; de titel van Goederen ontvangen loopt niet meer over de knoppen.
- Het app-icoon is het AquaTech-schildlogo van de webshop.

## Changelog
Melding: TAK-0036. `frontend/src/pwa/PwaTabBar.vue` vervangt `PwaMenu.vue`; `PwaApp.vue`: terugpijl, gecentreerd logo, accountpopup met uitloggen, balkhoogte via `--pwa-bar-h`; router `scrollBehavior` naar boven; `OrderpickModes.vue` verbergt de schakelaar in de app; `orderpick.css` kop wrapt; icons en favicon uit `hub/frontend/shared/icons`.
