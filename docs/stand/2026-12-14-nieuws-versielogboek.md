# Nieuws en versielogboek (2026-12-14)

## Wat
- Pagina Nieuws: berichten (links) en "Wat is nieuw in de app" als tijdlijn (rechts, onder elkaar op 375 px), met "Nieuw"-labels.
- Bron van de versies: `hub/frontend/nieuws/releases.js` in het image; `nieuws:versies-bijwerken` elk uur en bij de start.
- Berichten en `seenRelease` van de oude app komen bij de eerste start mee (`import:nieuws --auto`).
- Versienummer in Mijn profiel (recht `beheer`).
- ADR 0148, migratie 0072 + 0073.

## Volgt
- Bij het verwijderen van `hub/`: bronbestand verhuizen (zie ADR 0148).
- Het scherm Updates toont nog de build (commit), niet het versienummer.

## Handwerk voor de eigenaar
- Geen.
