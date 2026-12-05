---
name: servertaak-toevoegen
description: Een wijziging heeft iets op de server nodig (script, unit). Voeg een genummerde servertaak toe; nooit een los commando in de chat.
---

# Servertaak toevoegen

Daniël krijgt nooit een los servercommando. Hij voert het ene vaste commando uit op de PVE-host; de taak staat als afvinklijst in Beheer > Systeem > Updates.

1. Zoek in `hub/backend/src/platform/host-tasks.js` (`HOST_TASKS`) het hoogste volgnummer en neem het volgende (`NNN-korte-naam`). Een bestaande id verandert nooit.
2. Voeg toe aan `HOST_TASKS`: `id`, `title`, `description` (zelfde veldnamen als de bestaande regels), `addedAt` (vandaag).
3. In `deploy/apps01/pve/servertaken.sh`: dezelfde id in `HOST_TASK_IDS` en een functie `hosttask_NNN_korte_naam`. Idempotent; bestanden ophalen via `fetch_task_file` op `$TASKS_REF` (vaste commit-SHA, nooit een branch). apps01 heeft `PermitRootLogin no`: gebruik `APPS01_SSH=daniel@apps01` + sudo.
4. `cd hub/backend && node --test test/host-tasks.test.js` (bewaakt dat app-lijst en script gelijk zijn).
5. Voeg `changes/<naam>.md` toe en noem de taak in de PR-beschrijving.
