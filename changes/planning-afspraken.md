---
titel: Planning, afspraaklink en foto's in de nieuwe app
---

## Nieuws
- [planning] Nieuw scherm Planning: werkorders per week, dag of maand, inplannen door te slepen.
- [planning] Afspraaklink: stuur de klant een link om de afspraak te bevestigen of een ander moment te vragen.
- [werkorders] Foto's bij een werkorder (voor, tijdens, na) en een blok Vandaag op de startpagina.

## Changelog
- Laravel `WorkOrders`: migraties 0351 (afspraaklink-kolommen) en 0352 (`work_order_photos`, versleuteld), routes `share|unshare|appointment-mail|send`, `GET|POST /api/public/appointment[/respond]`, foto-routes, `GET /api/workorders/my-day`, `?unplanned=1` op de lijst.
- `werkorders:import-oud` neemt afspraaklinks en foto's over (`LEGACY_MASTER_KEY_FILE`); `--auto` wacht zonder sleutel.
- SPA: `/app/planning`, `/app/afspraak`, blokken Afspraak en Foto's, Vandaag (lazy); statuslijst werkorders gelijk aan de backend. ADR 0081.
