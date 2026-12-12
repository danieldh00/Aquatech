# ops/CLAUDE.md

Docker-inrichting en serverwerk voor de nieuwe stack (Laravel + Vue achter nginx), naast de oude app.
Werkinstructie voor de beheerder: `ops/README.md`. De oude app staat in `deploy/apps01/`; die map hoort
niet bij dit werk.

## Regels

- **Geen hostnamen, IP-adressen, tokens of geheimen** in deze map: de repo is openbaar. Gebruik plaatshouders
  (`<host>`). Alles wat per server verschilt staat in `<stackmap>/.env` en `<stackmap>/secrets/` op de server.
- Claude voert nooit commando's uit op de server. Serverwerk = een genummerde, idempotente servertaak
  `servertaken/NNNN-naam.sh` (vier cijfers, kop met Doel/Gebruik/Vereist/Idempotent/Terugdraaien), die de
  beheerder draait vanaf een vaste commit-SHA, plus een regel in de afvinklijst van `README.md` en een test
  in `servertaken/tests/` (nagebootste `docker`).
- Fase 0: niets wordt in productie geïnstalleerd. Back-ups, timers en de tunnel staan onder *Nog niet*.
- **Uitzonderingen bij de overstap** (besluit Daniël 2026-12-12, ADR 0095): `0003-proef-verversen.sh` leest productie
  (alleen `pg_dump`) en `0004-overstap.sh` doet de overstap op dezelfde server: alleen die taak geeft `app_migrate`
  leesrecht op schema `aquatech` (+ `BYPASSRLS`, voor de overname), installeert `pg-backup.sh` en
  `compose.shop-api.yml` in de map van de oude app en herstart de container `aquatech`. Verder niets aan de oude app.
- De oude app nooit aanraken: geen wijziging in `deploy/`, geen container, netwerk of volume van project
  `aquatech` starten, stoppen of opruimen (ook geen `docker image prune`). Stacknamen zijn `hub-test` en
  `hub-prod`; een service of alias heet nooit `aquatech` of `postgres`.
- nginx (`docker/web/`): antwoorden van de oude app krijgen geen koppen en worden niet gewijzigd. Een scherm
  naar de SPA = één regel in `spa-routes.conf`. `add_header` in een `location` vervangt de geërfde koppen:
  gebruik `spa-headers.conf`.
- Alleen PostgreSQL. Laravel gebruikt het eigen schema `hub` met rol `app` (alleen DML); alleen `migrate`
  gebruikt `app_migrate` (DDL). Nooit rechten op schema `aquatech`.
- Migraties zijn achterwaarts compatibel met het vorige image (eerst toevoegen, later verwijderen), zodat
  terugrollen van images altijd kan.
- Base images vastgezet op digest. Containers draaien als non-root, `read_only`, `cap_drop: [ALL]`,
  `no-new-privileges` (uitzondering: `db`, zie `compose.db.yaml`). Geen poorten op de host.
- Scriptcommentaar in het Engels, docs in het Nederlands. Geen modelnamen.
- Na een wijziging: `bash -n` op elk script, `bash ops/servertaken/tests/*.test.sh`, en bij compose,
  Dockerfiles of nginx ook `ops/smoke-test.sh <app-image> <web-image>`.
