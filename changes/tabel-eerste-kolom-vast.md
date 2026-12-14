---
titel: Eerste kolom van tabellen blijft staan op de telefoon
---

## Nieuws
- Op een smal scherm blijft de eerste kolom van een tabel (meestal nummer of naam) staan als je de tabel opzij schuift, zoals in de vorige versie van de app.

## Changelog
- `UiTable` (nieuwe app): onder 700 px is de eerste kolom `position: sticky` met schaduwrand; staat er een selectievakje in de eerste kolom, dan blijft de tweede kolom staan. Zelfde regel als `.tablewrap` in `hub/frontend/shared/brand.css`.
