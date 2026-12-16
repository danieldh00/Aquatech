---
titel: App op de telefoon zoomt niet meer uit
---

## Nieuws
- De app in de browser van je telefoon past altijd op de schermbreedte: de pagina zoomt niet meer uit en schuift niet meer opzij, net als de mobiele app. Inzoomen met twee vingers kan nog. Brede tabellen scrollen in hun eigen vak.

## Changelog
Melding: TAK-0133. `frontend/index.html` en `frontend/pwa/index.html`: viewport met `minimum-scale=1.0`. `frontend/public/app-shell.css`: `overflow-x: clip` op html/body, en onder 900 px krijgen datum- en tijdvelden `min-width: 0; max-width: 100%; appearance: none` (iOS Safari maakte ze breder dan het scherm). Commentaar in app-shell.css naar het Engels vertaald.
