---
titel: Zien wat eerder speelde bij een aanvraag
bump: minor
---

## Nieuws
- [klanten.inzien] Bij een aanvraag staat "Eerder gehad": eerdere aanvragen van dezelfde klant, over hetzelfde artikel of met dezelfde vraag, en wat jullie ervan leerden.
- [klanten.bewerken] Handel je een aanvraag af, dan kun je in één zin bewaren wat jullie ervan leerden. Bij een volgende vraag zet je die zin met één klik in het antwoord.
- [klanten.inzien] Alle lessen staan bij Aanvragen > Geleerd. Er staan geen klantgegevens in en ze blijven bewaard.

## Changelog
"Eerder gehad" and "Geleerd" (Melding: TAK-0627, ADR 0194): migration 0688 (`inquiry_lessons`, `inquiries.lesson_id`, generated column `inquiries.words`), `GET /api/inquiries/{id}/earlier`, `PUT`/`DELETE /api/inquiries/{id}/lesson`, `PUT /api/inquiries/{id}/lesson/{lesson}`, `GET`/`PUT`/`DELETE /api/inquiry-lessons`.
