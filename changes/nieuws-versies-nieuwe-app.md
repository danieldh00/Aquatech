---
titel: Nieuws en versielogboek in de nieuwe app
---

## Nieuws
- Op de pagina Nieuws in de nieuwe app staan nu ook de berichten van je organisatie en het versielogboek "Wat is nieuw in de app", met een melding bij nieuwe versies. In Mijn profiel zie je het versienummer.

## Changelog
Nieuwe stack: tabel `release_notes` (migratie 0072) gevuld uit `hub/frontend/nieuws/releases.js` via `nieuws:versies-bijwerken` (elk uur door de scheduler), `news_reads.seen_release` (migratie 0073), `GET /api/news` geeft `releases` en `seen_release`, het aantal ongelezen in `/api/me` telt nieuwe versies mee. `import:nieuws --auto` neemt berichten en bezoeken (ook `seenRelease`) bij de eerste start over. Mijn profiel toont het versienummer uit het logboek met de build erachter.
