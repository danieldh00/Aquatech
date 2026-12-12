# Stand 2026-12-12: planning, afspraaklink, foto's en Vandaag (ADR 0081)

## Wat
- Backend `WorkOrders`: migraties 0351 (afspraaklink op `work_orders`) en 0352 (`work_order_photos`), `Appointments`, `AppointmentMailer`, `WorkOrderPhotos`, routes voor delen/mailen, openbare afspraak, foto's en `my-day`.
- Overname afspraaklinks en foto's in `werkorders:import-oud` (hoofdsleutel oude app; zonder sleutel wacht `--auto`).
- SPA: `/app/planning` (week/dag/maand, slepen), `/app/afspraak` (openbare pagina), blokken *Afspraak* en *Foto's* op de werkorder, *Vandaag* op de startpagina (lazy).
- Statuslijst van werkorders in de SPA gelijkgetrokken met de backend (`open`, `gepland`, `bezig`, `gereed`, `geannuleerd`).

## Volgt
- Offline wachtrij voor uren en materiaal, nacalculatie, klantportaal (offertes, werkorders, facturen, plannen, dossier).

## Handwerk voor de eigenaar
Geen.
