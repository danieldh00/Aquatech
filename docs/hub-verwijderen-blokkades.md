# hub/ verwijderen: blokkades

Stand 2026-12-18 (Melding: TAK-0191). De nieuwe stack (`backend/`, `frontend/`, `ops/`) draait sinds 2026-12-14 live; `hub/` staat bevroren als referentie en blijft staan tot de eigenaar zegt dat het weg mag. Dit document lijst wat er nog van `hub/` afhangt, zodat het weghalen een afvinklijst wordt en geen verrassing. Er wordt hier niets verwijderd.

## Wat nog van hub/ afhangt

| # | Wat | Waar | Weghalen vraagt |
|---|---|---|---|
| 1 | Web-image kopieert oude shop-code en gedeelde frontend | `ops/docker/web/Dockerfile:18-19` (`hub/backend/src/webshop/`, `hub/frontend/shared/`) | Eerst de Vue/SSR-shop zonder die bestanden laten bouwen (de assets en teksten die de nginx-laag nog leest verplaatsen naar `frontend/`). |
| 2 | App-image kopieert de release-notities van de oude app | `ops/docker/app/Dockerfile:52` (`hub/frontend/nieuws/releases.js`) | De releasepijplijn laten schrijven naar een bestand buiten `hub/` (zie 3). |
| 3 | Releaseworkflow werkt versie, changelog en releasenotes in `hub/` bij | `.github/workflows/release.yml` (`hub/backend/tools/release-notes.js`, `hub/backend/package.json`, `hub/CHANGELOG.md`) | Workflow-wijziging in een eigen PR, door de eigenaar te mergen. Versienummer en nieuwsbestand verhuizen. |
| 4 | Workflows met paden of testsuites van `hub/` | `ci.yml`, `release.yml`, `version.yml`, `claude-review.yml`, `codeql.yml`, `security.yml`, `semgrep.yml`, `guards.yml`, `layout.yml`, `rooktests.yml` | Per workflow de `hub/`-stappen schrappen; ook de vereiste checks in de branchregels aanpassen. |
| 5 | Oude app als terugval en oude shop als noodschakelaar | `ops/docker/web/nginx.conf` (`@old_shop`, `/__old_shop_seen`, `OLD_APP_UPSTREAM=aquatech:3300`) | Pas weg als de teller `/__old_shop_seen` weken op 0 staat en de terugval niet meer nodig is. |
| 6 | PostgreSQL, tunnel, pg-back-up en hoofdsleutel staan nog in de oude compose | `ops/compose.naast-oud.yaml`, `deploy/apps01/` (`compose.localdb.yml`, `pve/db-local.sh`, `wal/`, systemd-timers) | Eigen database, back-upschema en sleutelbeheer in de nieuwe stack onderbrengen (`ops/compose.db.yaml` bestaat al) en één keer een volledig herstel laten slagen. |
| 7 | Oude hoofdsleutel voor het overnemen van versleutelde gegevens | `ops/compose.naast-oud.yaml` (`legacy_master_key`), `LEGACY_MASTER_KEY_FILE` | Pas weg als alle `*:import-oud`-commando's zijn afgerond en de oude sleutel veilig is gearchiveerd (zonder sleutel zijn oude back-ups niet meer te lezen). |
| 8 | ~22 `*:import-oud --auto`-commando's bij elke migratiestart | `ops/docker/app/entrypoint.sh`, `backend/app/Domains/*/Legacy*Import*.php` | Schakelaar `LEGACY_IMPORT` uit, daarna de commando's, de `app_migrate`-rechten (BYPASSRLS) en de leesrechten op het oude schema verwijderen. |
| 9 | Backend leest oude shopdata en -bestanden | `backend/app/Domains/Webshop/Storefront/Models/*` (`ShopImages`, `ShopPrices`, `ProductPageModel`, ...), `Forms/ShopContactFormController.php`, `Orderpick/Dpd/DpdClient.php`, `Team/LegacyTeamImport.php` | Per bestand het verwijzen naar `hub/` vervangen door een kopie of een bron in `backend/`. |
| 10 | Servertaken en scripts die `hub/` of het oude pad noemen | `deploy/apps01/pve/servertaken.sh`, `hub/backend/src/platform/host-tasks.js` (+ test), `ops/servertaken/*` met `/opt/aquatech-hub/hub-prod/...` | De lijst van servertaken verhuist naar `ops/`; het vaste commando blijft werken. |
| 11 | Documentatie en werkregels | `CLAUDE.md` (de oude geheugenmap), `AGENTS.md`, `docs/features/` van de oude app, `hub/DOCS.md` | Samenvoegen of archiveren; de korte regels staan nu bovenaan `CLAUDE.md`. |

## Aanbevolen volgorde
1. Punt 9 en 1: de nieuwe app en shop zonder bestanden uit `hub/` laten bouwen (geen gedrag wijzigen, bestanden verplaatsen).
2. Punt 3, 4 en 2: workflows en versienummer losmaken van `hub/` (eigen PR voor de eigenaar).
3. Punt 8 en 7: oude gegevens definitief overnemen, dan de import en de oude sleutel afsluiten.
4. Punt 6 en 10: database, back-ups en servertaken volledig onder `ops/`.
5. Punt 5: terugval en oude shop weghalen.
6. Punt 11 en daarna `hub/` zelf.

## Wat wel kan zonder risico
Niets uit `hub/` mag nu worden verwijderd. Aan `hub/` wordt ook niets nieuws gebouwd (uitzonderingen: servertaken-lijst en de shop-storefront, zie `CLAUDE.md`).
