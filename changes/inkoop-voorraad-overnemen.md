---
titel: Inkoop en voorraad overnemen uit de oude app
---

## Nieuws
- [beheer] Bij de overstap naar de nieuwe app komen de voorraadstanden, minimumvoorraad, locaties, inkooporders en prijslijsten vanzelf mee uit de oude app.

## Changelog
Nieuwe stack (ADR 0036, 0037): `php artisan inkoop:import-oud` (inkooporders met regels, afgewezen voorstellen, prijslijstgeschiedenis, lijstprijzen) en `voorraad:import-oud` (standen, minimum, locatie, open lagen, mutaties, reserveringen), beide met `--dry-run`, idempotent en in hele centen. `--auto` staat in de eerste-start-stap (`ops/docker/app/entrypoint.sh`) en wacht tot de artikelen er zijn. Geen migratie, geen nieuwe dependencies.
