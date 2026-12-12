---
titel: Eerste-start-overname uit de oude app compleet
---

## Nieuws
- [beheer] Klanten en artikelen komen bij de overstap ook vanzelf mee uit de oude app, in vaste volgorde, en de voortgang per stap staat in Beheer > Systeem > Overname oude app.

## Changelog
Nieuwe stack: `klanten:import-oud --auto` en `artikelen:import-oud --auto` (uit het oude schema in dezelfde database, één keer, nooit een fout die de start stopt; instellingen `customersImport` en `articlesImport`); volgorde in `ops/docker/app/entrypoint.sh`: mail, klanten, artikelen, voorraad, inkoop. `GET /api/admin/overname` (recht `beheer`) toont per stap `done`/`waiting`, moment en aantallen (`Status\Takeover`); scherm `OvernameView` onder Beheer > Systeem. Geen migratie, geen nieuwe dependencies.
