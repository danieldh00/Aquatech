# ADR 0081: Planning, afspraaklink, foto's en Vandaag bij werkorders

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0080 (werkorders)

## Besluit
- **Afspraaklink** (migratie 0351, kolommen op `work_orders`): `share_hash` (SHA-256 hex, uniek waar gevuld), `share_token` (versleuteld met `Crypt`, alleen om de link opnieuw te tonen), `shared_at`, `viewed_at`, `sent_at`, `sent_to` en `appointment` (jsonb-logboek van reacties). Zelfde tokenvorm als de oude app, zodat overgenomen links blijven werken. Het token staat in het fragment (`#t=`) en gaat alleen als kop `X-Afspraak-Token` naar de server. Een link verloopt op het laatste van `shared_at` + 180 dagen en geplande datum + 90 dagen (404 `link_unavailable`).
- **Stand van de afspraak** wordt berekend (`Appointments::stateOf`): `geen`, `niet_gedeeld`, `wacht`, `bevestigd`, `ander_moment`. Een reactie telt alleen voor hetzelfde moment (datum, begin, eind, dagen); verzetten zet de stand terug op *wacht*.
- **Openbare pagina** `/app/afspraak` in de SPA (route `public` + `anyone`), API `GET /api/public/appointment` (30/min) en `POST …/respond` (10/min, 2000 tekens). `?voorbeeld=1` toont de pagina aan een medewerker zonder `viewed_at` te zetten. Reageren kan niet bij een geannuleerde of gereede werkorder of een moment in het verleden. Na een reactie krijgt het bedrijfsadres een mail.
- **Delen en mailen** alleen met recht `planning`: `POST /api/workorders/{id}/share|unshare`, `GET …/appointment-mail` (concept) en `POST …/send` (30 per uur). Mail via de Graph-mailbox van de app; zonder mailinstellingen 409 `mail_not_configured`, zonder `appPublicUrl` 409 `public_url_missing`.
- **Foto's** (migratie 0352, `work_order_photos`): JPEG, PNG of WebP, gecontroleerd op inhoud; de browser verkleint (2048 px, miniatuur 400 px), de server bewaart beeld en miniatuur versleuteld (`Crypt`) in de database. Soort `voor|tijdens|na|overig`, `customer_visible` voor het latere klantportaal, hoogstens 60 per werkorder, uploaden 30 per minuut.
- **Planning** (`/app/planning`, recht `planning`): week, dag (uitvoerders als kolommen) en maand, lijst *In te plannen* (`GET /api/workorders?unplanned=1`), slepen naar een dag of uitvoerder roept het bestaande `schedule` aan. Geen eigen tabel.
- **Vandaag** (`GET /api/workorders/my-day`, recht `werkorders`): blok op de startpagina met de werkorders van vandaag (elke werkdag van een meerdaagse klus) en de volgende, als losse chunk (`defineAsyncComponent`) zodat de hoofdbundel niet groeit.
- **Overname**: `werkorders:import-oud` neemt ook afspraaklinks (hash gecontroleerd, token opnieuw versleuteld) en foto's over met de hoofdsleutel van de oude app (`LEGACY_MASTER_KEY_FILE`). Zonder sleutel wacht de stap met `--auto` (`photos_waiting`) in plaats van zich klaar te melden. Geen nieuwe stap in de eerste-start-keten.

## Niet in deze stap
Offline wachtrij voor uren en materiaal, nacalculatie, klantportaal (foto's met `customer_visible`, afspraak bevestigen via account), uitbesteden. De SPA-paden komen pas bij de overstap in `spa-routes.conf` (zie `docs/omzetting/cutover.md`).
