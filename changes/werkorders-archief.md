---
titel: Werkorders: archief verbergen, tonen en archiveren
---

## Nieuws
- [werkorders] In het overzicht Werkorders kunnen beheerders gereed of geannuleerde werkorders archiveren en terughalen, en kiezen of het archief verborgen, ook getoond of alleen getoond wordt.

## Changelog
- Nieuw: `POST /api/workorders/archive` (recht beheer, hoogstens 500 id's, alleen Gereed of Geannuleerd) en het filter `archief` (verberg, toon, alleen) op `GET /api/workorders`; de lijst verbergt het archief standaard (agenda en offertekoppeling zien alles).
- Werkorder-JSON geeft `archived`.
