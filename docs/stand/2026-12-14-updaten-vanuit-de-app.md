# Updaten vanuit de nieuwe app (2026-12-14)

## Wat
- Beheer > Systeem > Updates (`/app/beheer/systeem/updates`): draaiende en beschikbare build, laatst gecontroleerd, *Nu controleren op updates*, *Nu updaten* (eigen wachtwoord), aanvraag intrekken, automatisch bijwerken aan/uit, uitrolvenster, foutmelding van een mislukte controle.
- Domein `backend/app/Domains/SystemUpdate` (ADR 0147, geen migratie), recht `beheer`.
- Servertaak `ops/servertaken/0006-updaten-vanuit-de-app.sh` (met test), `0002 --controleren`, mounts in `compose.proef.yaml` en `compose.naast-oud.yaml`; servertaak 028 in de oude lijst.

## Volgt
- Releasenotes per build en een onderhoudsmodus tijdens het wisselen bestaan niet in de nieuwe stack.

## Handwerk voor de eigenaar
- Het vaste servertaken-commando draaien (taak 028). Daarna toont het scherm de stand en werkt de proef elk kwartier bij volgens het schakelaartje.
