# Eerste-start-overname: volgorde en voortgang (2026-12-12)

## Wat
- `--auto` op `klanten:import-oud` en `artikelen:import-oud`; hele keten in `entrypoint.sh`: mail, klanten, artikelen, voorraad, inkoop.
- Elke stap is idempotent en onthoudt zijn uitkomst; een mislukte stap blijft open en wordt bij de volgende start opnieuw geprobeerd; een start stopt nooit.
- `GET /api/admin/overname`: voortgang per stap (alleen aantallen), met een leesscherm Beheer > Systeem > *Overname oude app* (`OvernameView`, tabel met status, moment en aantallen).

## Open
- Bestellingen (`webshop:import-oud`, PR 682) en facturen: hun `--auto` komt na de klanten- en artikelstap in `entrypoint.sh` en in `Takeover::STEPS`. Facturen staat nog niet op master.
