---
titel: Magazijn alleen in de mobiele app
---

## Nieuws
- [orderpick] Het menu Magazijn (Orderpick: picken, ontvangen, tellen) staat niet meer in het menu op de pc: die schermen zijn voor de telefoon. In de mobiele app (/pwa) staat Magazijn gewoon in het ☰-menu. Een link of bladwijzer naar /app/orderpick blijft werken.

## Changelog
Melding: TAK-0132. `NavItem.device: 'phone'`; `visibleNavigation(…, place)` laat zulke items weg op de pc (`pc`, standaard) en toont ze in het menu van de mobiele app (`phone`). Groep Magazijn gemarkeerd. Routes en rechten ongewijzigd.
