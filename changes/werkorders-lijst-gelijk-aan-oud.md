---
titel: Werkorders-overzicht weer zoals voorheen
---

## Nieuws
- [werkorders] Het overzicht Werkorders heeft weer de tegels bovenaan (nieuw, gepland, komende 7 dagen, in uitvoering, gereed), de filters, de kolommen Uitvoerder, Uren en Laatst gewijzigd, Exporteer naar Excel, de Prullenbak en Koppel op naam.

## Changelog
- `GET /api/workorders` geeft `counts` (per status, komende 7 dagen, zonder klantrecord) en kent het filter `unlinked`.
- Nieuw: `GET /api/workorders.xlsx` (zelfde filters, hoogstens 5000 regels) en `POST /api/workorders/link-customers` (koppelt op exacte naam aan precies één klant, rechten werkorders en klanten, audit `werkorders_klanten_gekoppeld`).
- Werkorders-scherm (SPA) volgt de oude indeling; statuskleuren zoals in de oude app.
