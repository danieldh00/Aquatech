# ADR 0100: Meldingen van klanten met foto's

Datum: 2026-12-12 · Status: aangenomen

## Context
In de oude app meldt een klant in het portaal een storing, vraagt onderhoud aan of stelt een vraag, met foto's (`uitvoering/service-requests.js`, tabellen `service_requests` en `service_request_photos`, oude migratie 25). Medewerkers met het recht `werkorders` behandelen de melding in de module Meldingen en kunnen er een werkorder van maken. Het klantportaal staat in de nieuwe stack sinds ADR 0083; foto's bij werkorders in ADR 0081.

## Besluit
- **Domein `ServiceRequests`** met tabellen `service_requests` (migratie 0390, nummer `M-<jaar>-0001` per organisatie) en `service_request_photos` (0391, beeld en miniatuur versleuteld met `Crypt`, zoals de werkorderfoto's). Soort `storing|onderhoud|overig`, spoed alleen bij storing en onderhoud, status `nieuw|in_behandeling|ingepland|afgehandeld|afgewezen|ingetrokken`.
- **Klant** (recht en module `portaal`, module `meldingen`): `GET|POST /api/portal/requests`, `GET …/{id}`, foto's toevoegen (hoogstens 6, inhoud gecontroleerd en metadata gestript via `ImageCleaner`, miniatuur uit de browser), foto weghalen en intrekken zolang de melding open is. Alleen eigen meldingen (klantkaart van het account); van een ander = 404. De interne notitie gaat nooit naar de klant. Limieten: 10 nieuwe meldingen per uur, 60 foto's per uur.
- **Medewerkers** (recht `werkorders`, module `meldingen`): `GET /api/service-requests[?open=1]`, `GET|PUT …/{id}` (status, antwoord aan de klant, interne notitie), `POST …/{id}/workorder` maakt een werkorder zonder offerte met de klant en het adres van de melding en kopieert de foto's als *voor*-foto's (module `werkorders` nodig; één keer).
- **Mail** via de queue: een nieuwe melding naar het bedrijfsadres (onderwerp met `SPOED:` bij spoed), een antwoord of statuswijziging naar de klant.
- **Overname**: stap `meldingen` (`meldingen:import-oud --auto`) na de werkorders in de eerste-start-keten; foto's alleen met `LEGACY_MASTER_KEY_FILE`, anders bij de volgende start.
- **SPA**: Mijn portaal toont de meldingen met *Nieuwe melding*; schermen `/portaal/meldingen/nieuw`, `/portaal/meldingen/:id`; voor medewerkers Werk > Meldingen (`/meldingen`, `/meldingen/:id`).

## Gevolgen
- De klant ziet een werkorder uit een melding in het portaal, omdat de werkorder de klant krijgt (`work_orders.customer_id`).
- Bij de overstap `/app/meldingen` in `spa-routes.conf` (zie `docs/omzetting/cutover.md`).
