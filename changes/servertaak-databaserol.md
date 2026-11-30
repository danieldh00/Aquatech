---
titel: Servertaak voor de aparte databaserol
---

## Nieuws
- [beheer] Nieuwe servertaak *Aparte databaserol voor de draaiende app*: de app verbindt daarna met een databaserol die alleen gegevens mag lezen en schrijven. Voer de openstaande servertaken uit om hem te activeren.

## Changelog
- Aanvalsanalyse 1.50.4, AV-11 deel 2: servertaak `021-aparte-databaserol` (`deploy/apps01/runtime-role.sh` + `compose.runtime-role.yml`). Maakt `aquatech_runtime` (LOGIN, NOSUPERUSER, NOCREATEROLE, NOBYPASSRLS, lid van `aquatech_app`, CONNECT en CREATE op de database) met een nieuw wachtwoord in `secrets/database-url-runtime`, zet `compose.runtime-role.yml` in `COMPOSE_FILE` (de eigenaar alleen als `DATABASE_MIGRATE_URL_FILE`), start de app opnieuw en controleert dat hij healthy is en als `aquatech_runtime` verbindt; anders terug. Pas daarna verliest `aquatech` `CREATEROLE` (ook in `local-db.sh` bij het inrichten).
- Test: `test/runtime-role-script.test.js` (nagebootste docker).
