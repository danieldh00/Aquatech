# AquaTech Hub — werkgeheugen

> Korte ingang voor agents: zie `AGENTS.md` (kaart, commando's, kernregels). Dit bestand is het volledige werkgeheugen; bij tegenspraak geldt dit bestand. Vaste werkwijze om verbruik te besparen (gerichte opdrachten, draft-PR tot het werk klaar is, lokaal eerst geraakte tests, kleine PR's, na de merge stoppen): sectie *Zuinig werken* in `AGENTS.md`.

> **Besluiten en draaiboeken:** korte beslissingsdossiers in `docs/adr/`; sleutelbeleid, incidentdraaiboek, schaalgrens, PostgreSQL-versiewissel en afhankelijkheden in `docs/`. Een nieuw besluit krijgt een ADR.

> **Werkwijze en context:** de algemene werkwijze (projectonafhankelijk, meeneembaar naar andere projecten) staat in `docs/WERKWIJZE.md`; de AquaTech-specifieke context (product, prijsregels, omgeving) in `docs/AQUATECH-CONTEXT.md`. Bij tegenspraak geldt dit bestand.

**Productnaam AquaTech Hub** (map `hub/`; GHCR-image blijft `ghcr.io/danieldh00/aquatech`; webshopklanten zien "AquaTech Shop"; bedrijfsnaam in documenten blijft AquaTech Service). De planner is de module *Beregeningsplanner* (`frontend/beregening/`, opslagsleutel `aquatech-beregeningsplanner-v1` blijft, anders raakt lokaal werk kwijt). PWA-schilcache heet `aquatech-hub-shell-<versie>` (oude `aquatech-shell-*` wordt opgeruimd; IndexedDB-wachtrij en datacache zijn niet hernoemd, zodat niets onverzonden verloren gaat).
Webapp om tuinberegening te ontwerpen (in de lijn van de DVS Beregnungsplaner).
Groeit uit tot een modulair ERP-achtig pakket: startpagina = **dashboard**
(`frontend/index.html`, moduleregister `frontend/dashboard/modules.js`), de
planner is module `frontend/beregening/` (URL `beregening/`). Gepland:
planning, voorraadbeheer. Beheerders/hoofdbeheerders (`usesSidebar` in
modules.js) krijgen op elke pagina een zijbalk (`shared/sidebar.js|.css`,
0.35.0) i.p.v. de tegels; een nieuwe modulepagina laadt `dashboard/modules.js`
en daarna `shared/sidebar.js` (test bewaakt dat). Een module = map onder `frontend/` met eigen
`index.html`; de server serveert die generiek (relatieve redirect
`<id>` → `<id>/`, express.static met `redirect: false` i.v.m. een padprefix achter een proxy).
Huisstijl AquaTech Service (aquatechservice.nl) in `frontend/shared/brand.css`:
navy `#172f5e`, groen `#19924f` (knoppen), teal `#2cb0c0`, Montserrat (lokaal),
wit logo `shared/logo-white.png` op navy. Inlogpagina heeft het logo inline
(data-URI), want die wordt zonder toegang tot bestanden geserveerd.
Draait als gewone webserver in Docker (`docker-compose.yml` in de root,
poort 3300). **Niets in de app mag van Home Assistant afhangen** (besluit
Daniël 2026-10-18): geen ingress, geen HA-opties, geen Supervisor-detectie.

**Adresindeling**: de webshop is de hoofdmap `/`; de hele app (dashboard, modules, `/app/api`,
inloggen, openbare offerte-/afspraaklinks, `sw.js`/`manifest.json`) staat onder `/app/`. `server.js` haalt het
voorvoegsel eraf (`req.inApp`), dus binnen de app blijven alle paden en relatieve URL's zoals ze waren; de shop-router
(`webshop/storefront.js`) staat op `/`. Oude adressen worden doorgestuurd (`legacyAppRedirect`: modules, `/login`,
`/openbaar/…`, `/admin`, `/winkel/…`); `/api/health` werkt op beide plekken, andere `/api/…` buiten `/app` is 404.
Webshop uit (standaard) → `/` stuurt naar `app/`. Tests: app-paden met `/app/…`, shop-paden zonder `/winkel`.

Zusterprojecten: `danieldh00/Hardlooptool` (poort 3200), `danieldh00/Lijstjes`
(3100), `danieldh00/Russianlanguageapp` (3000). Deze app gebruikt **poort 3300**.

## Branchmodel

- **`master`** is de productie- en GitHub-default branch; `release.yml` bouwt
  daaruit het image. `feature/beregeningsplanner` is de oude startbranch en
  wordt niet meer gebruikt (mag weg).
- **Nooit rechtstreeks op `master` werken.** Elke taak in een eigen branch
  `feature/<naam>` of `claude/<naam>` (de door de sessie toegewezen
  `claude/...`-branch telt als zodanig), altijd vers vanaf `master`:
  ```sh
  git fetch origin master
  git checkout -B claude/<naam> origin/master
  ```
- Werkwijze per taak: wijzigen → `npm test` → releasenotes-bestand `changes/<naam>.md` (als
  `hub/` is gewijzigd; **geen** versie-bump, geen CHANGELOG/releases.js) → README.md bijwerken (bij features/setup) → `git push -u origin <branch>` → PR naar
  `master` → CI groen (`ci.yml` + `version.yml`) → **Claude-review**
  (`claude-review.yml`: jobs *Claude code review* en *Claude security review*, de
  verplichte controles; opmerkingen oplossen of met reden beantwoorden). **CodeRabbit wordt niet gebruikt** (besluit Daniël 2026-11-11). **Vóór go-live** laat Daniël de code één keer handmatig een deep scan geven met CodeRabbit; bevindingen daarvan lossen we dan op. De Claude-reviews draaien op het Claude-abonnement van Daniël (secret `CLAUDE_CODE_OAUTH_TOKEN`, aan te maken met `claude setup-token`), niet op API-tegoed; de securityreview draait via dezelfde `claude-code-action`. **Kosten van de Claude-review** zijn begrensd: elke PR krijgt een echte code- en securityreview (geen skip meer, besluit Daniël 2026-11-19: nooit mergen zonder de Claude code review; een check zonder oordeel van claude[bot] is rood) en een volgende push wordt alleen beoordeeld op wat nieuw is; het model komt uit de repository-variabelen `CLAUDE_REVIEW_MODEL` (eerste volledige review) en `CLAUDE_REVIEW_MODEL_PUSH` (lichtere review per push). Na het mergen de branch verwijderen. Een volgende taak begint opnieuw vanaf
  `origin/master`, niet vanaf een oude featurebranch.
- Loopt `master` voor op je branch (andere sessie heeft gemerged): eerst
  `git merge origin/master` in je branch, conflicten oplossen, en de versie
  zo nodig opnieuw verhogen (moet hoger zijn dan die op `master`).
- **Versie en releasenotes zijn automatisch** : een PR verandert `version` in
  `hub/backend/package.json`, `CHANGELOG.md` en `frontend/nieuws/releases.js` **niet**. Elke PR die
  `hub/` wijzigt voegt één bestand `changes/<korte-naam>.md` toe (formaat en voorbeeld: `changes/README.md`:
  `titel:`, `## Nieuws` met punten en optioneel `[rechten]`, `## Changelog`). Na de merge geeft `release.yml` (job *prepare*,
  `backend/tools/release-notes.js`) elk bestand het volgende versienummer (patch + 1, na x.y.9 de volgende minor, `bump: minor`
  in de kop kan; major alleen op Daniëls woord), werkt de drie bestanden bij, verwijdert het fragment en commit naar master
  met `[skip ci]`. De PR-check `version-must-increase` (`version.yml`) faalt bij een eigen versie-/releases.js-/CHANGELOG-wijziging
  of een ontbrekend fragment; alleen docs/CI zonder effect: label `geen-releasenotes`. Enige uitzondering: een vergeten doelgroep (`for: [...]`) toevoegen aan een bestaand punt in `releases.js` mag in een PR (`audienceOnlyChange`); bestaande doelgroepen, tekst, versies en nieuwe punten blijven geweigerd. Het versienummer in een PR staat dus
  altijd op het oude; tests die de versie nodig hebben lezen `package.json`. Voor de push naar de beschermde master is
  het secret `RELEASE_PUSH_TOKEN` nodig (fijnmazige token met Contents: lezen en schrijven op deze repo; de eigenaar staat als bypass in de ruleset).
  Wijzigingen buiten `hub/` (zoals deze `CLAUDE.md`) hebben
  geen bump nodig.

## Server, inloggen en opslag

- Publieke URL **https://aquatech.den-hollander.com** via Cloudflare-tunnel
  `apps01` naar de Docker-server (Proxmox-VM `apps01`, `/opt/apps/aquatech`,
  zie `deploy/apps01/README.md`).
- **CI/CD**: `release.yml` bouwt bij een nieuwe versie op `master` (automatisch na een merge met fragment) na tests en
  smoketest het image `ghcr.io/danieldh00/aquatech:<versie>` + `:latest`; de
  server rolt dat binnen 15 min uit (`deploy/apps01/update.sh`, met rollback).
  Zonder fragment geen nieuwe versie, geen nieuw image en dus geen uitrol.
- **Uitrolvenster en proefrun van migraties** (structurele hiaten H-02/H-03, geen migratie, servertaak `023`): `policy.json` in `update/request/` heeft naast `auto` de velden `windowEnabled`, `windowStart`, `windowEnd` (HH:MM, Europe/Amsterdam; standaard uit; begin gelijk aan eind = altijd open; over middernacht kan). `update.sh` (`window_open`) installeert een *automatische* uitrol alleen binnen het venster (de beschikbare versie wordt wel gemeld); een aanvraag *Nu updaten* gaat altijd meteen. De app leest/schrijft het via `systemUpdate.rolloutWindow()/setWindow()` (`PUT /api/admin/system-update/window`, audit `update_uitrolvenster`, `inWindow` is dezelfde regel als in het script) en toont het in Beheer > Systeem > Updates. Vóór de onderhoudsmodus draait `update.sh` `migration-dry-run.sh <image>`: nieuwste dump → wegwerp-postgres op een intern netwerk → het nieuwe image migreert één keer op die kopie (`openDatabase` als eigenaar). Exit 0 = geslaagd, 1 = migratie faalde of duurde langer dan `MIGRATION_DRYRUN_MAX_SECONDS` (600): update stopt, versie in `.failed-version`, huidige versie blijft draaien; 2 = niet uitvoerbaar (geen dump, docker-fout): waarschuwing en doorgaan. `MIGRATION_DRYRUN=off` in `.env` zet het uit. Tests: `update-script.test.js`, `migration-dry-run-script.test.js`. **Migratiebeleid**: een nieuwe migratie moet door de vorige app-versie te lezen zijn (eerst toevoegen, later pas verwijderen); `DROP TABLE|COLUMN`, `RENAME` of `SET NOT NULL`/`TYPE` na migratie 96 vraagt een regel `-- contract: <reden>` (`test/migration-policy.test.js`); migraties draaien met `lock_timeout` 300 s en `statement_timeout` 0.
- **WAL-archivering en herstel tot op een moment** (structurele hiaten H-04, geen migratie, servertaak `024`, `deploy/apps01/wal/`, `compose.wal.yml`, `platform/wal-archive.js`): PostgreSQL archiveert elk WAL-segment gecomprimeerd naar `wal-archive/` (`archive_timeout=300`, dus herstelpunt ~5 min; instellingen via `ALTER SYSTEM`, niet in de compose-command), `wal-backup.sh base` (03:15) maakt een versleutelde basisback-up (`backups/basebackup`, `.hmac` + `.startwal`, 7 dagen) en ruimt WAL op, `wal-backup.sh status` (10 min) schrijft `update/status/wal-archive.json`; `pitr-restore.sh test` (zondag 05:00) herstelt in een wegwerpdatabase zonder netwerk (`pitr-test.json`), `pitr-restore.sh apply --yes [--target]` (via `pve/db-local.sh restore-pitr`) vervangt `pgdata` en bewaart de oude als `pgdata.voor-pitr-<tijd>`. De app leest alleen (`createWalArchive().view()`), bewaking `wal-archivering` (fout bij falend archiveren of mislukte proef, waarschuwing bij oude basisback-up/status). Het archief staat op dezelfde schijf (geen bescherming tegen verlies van de server; kopie buiten de server hoort bij de VPS-verhuizing). **Een nieuwe databasetaak die de pgdata raakt houdt rekening met `archive_mode` en `compose.wal.yml`.** Tests: `wal-archive`, `wal-backup-script`, `wal-setup-script`, `pitr-restore-script`.
- **Servertaken / hosttaken** (geen migratie, `platform/host-tasks.js` + `host-tasks-routes.js`, afvinklijst in Beheer > Systeem > Updates (`beheer/updates.js`) en in het dashboardblok Openstaande taken, `/api/admin/host-tasks`, alleen `canUpdate`): `HOST_TASKS` (id `NNN-naam`, titel, uitleg, `addedAt`) is de lijst; `deploy/apps01/pve/servertaken.sh openstaand` voert de openstaande taken uit (`HOST_TASK_IDS` + functie `hosttask_NNN_naam`, bestanden op `TASKS_REF`) en schrijft `update/status/host-tasks.json` (de app saneert dat); met de hand afvinken staat in instelling `hostTasks` (`internal`, `liveOnly`). Het ene vaste commando (`HOST_COMMAND`, PVE-host als root, `APPS01_SSH=daniel@apps01`) vraagt de nieuwste master-commit op via de GitHub-API en pint de run daarop (`TASKS_REF`): de lijst hoeft dus nooit te veranderen en het root-script loopt toch niet mee met een branch. **Een PR die een hosttaak vereist voegt een taak toe (zie AGENTS.md), nooit een los commando in de chat.** Test: `test/host-tasks.test.js`.
- **Stagingomgeving verwijderd** (besluit Daniël 2026-11-25, geen migratie): de tweede opstelling op apps01 (`aquatech-staging`, `deploy/staging/`, `docs/STAGING.md`, servertaken 012/014/015) is weggehaald met servertaak `016-staging-verwijderen` (`deploy/apps01/remove-staging.sh`: timer, units, containers, netwerk, images en `/opt/apps/aquatech-staging`; de testomgeving blijft ongemoeid). De taken 012/014/015 blijven als vervallen id's staan. Leidende les uit de storing: in een gedeeld Docker-netwerk is elke servicenaam ook een netwerkalias; een nieuwe service in het tunnelnetwerk krijgt dus nooit de naam `aquatech` of `postgres`. De stagingbalk/noindex-code (`AQUATECH_STAGING`), het Dockerfile-argument `VUE_MODULES`, de branch `develop` en `develop-sync.yml` zijn ook weg (besluit Daniël 2026-11-25).
- **Updaten vanuit de app** (`platform/system-update.js` + `system-update-routes.js`, Beheer > Systeem > Updates
  `beheer/updates.js`, geen migratie): de app rolt niets zelf uit (geen Docker-socket/root). Hostscript
  `deploy/apps01/update.sh` schrijft `update/status/` (in de container `:ro`, env `UPDATE_STATUS_DIR`: `status.json`,
  `run.json`, `releases.json` uit het nieuwe image via `tools/release-info.js`, `maintenance.json`); de app schrijft
  alleen `update/request/` (`UPDATE_REQUEST_DIR`: `request.json` = Nu updaten, `policy.json` = automatisch aan/uit,
  `audited.json`). `aquatech-update.path` start het script meteen. Het script vertrouwt de aanvraag niet (geen symlinks,
  versie moet gelijk zijn aan `:latest`), de app saneert de statusbestanden. Wie: `canUpdate` in server.js (eigen
  account in de live hoofdtenant met `beheer`, bij multitenancy alleen `platform_admin`), wachtwoord opnieuw, 5 per
  kwartier, audit `update_*`. **Handtekening** (audit B-03, geen migratie): `release.yml` tekent het gepushte image met cosign (keyless, op digest, `id-token: write` alleen in de job `publish`); `update.sh` (`verify_signature`) controleert na het ophalen de digest tegen de identiteit van `release.yml@refs/heads/master` (alleen als cosign op de server staat, servertaak 011; `.env` `IMAGE_SIGNATURE=auto|required|off`); een mislukte controle stopt vóór de onderhoudsmodus en slaat die versie over. Basisimage en cloudflared staan op digest vast (Renovate werkt die bij). **Onderhoudsmodus**: zolang `maintenance.json` bestaat (max. 30 min) geeft
  `maintenanceGuard` 503 `maintenance` op schrijfverzoeken (behalve in- en uitloggen en de Mollie-webhook), kop
  `X-Aquatech-Maintenance` (balk via `shared/common.js`), achtergrondtaken in `main` slaan over, `/api/health` meldt
  `maintenance`. Tests: `system-update.test.js`, `update-script.test.js` (nep-docker). Inrichten op de server:
  `deploy/apps01/setup-app-update.sh`.
- **Eerste start**: zolang er geen actieve beheerder met een eigen account is
  (`store.countAdmins`), krijgt elke niet-ingelogde bezoeker
  `backend/src/paginas/setup.html` (POST `/api/setup`; met een toegangscode is die
  code nodig). De laatste actieve beheerder kan niet worden uitgeschakeld of
  gedegradeerd. Daarna is inloggen verplicht (`login.html`), tenzij de
  instelling `guestAccess` aan staat en er geen toegangscode is.
- **Nooit secrets in de repo of in chat**: toegangscode en API-sleutel alleen
  in **Beheer → Instellingen** (tabel `settings` in de database,
  `backend/src/platform/settings.js`). Volgorde: database → env → standaard; env is
  alleen een startwaarde. Geheimen gaan nooit volledig naar de
  frontend (`view()` geeft `set` + laatste 4 tekens van de sleutel).
- **Beveiliging opslag** (ASVS L2 + AVG; overzicht in DOCS.md >
  *Beveiliging en privacy*): geheimen (`type: 'secret'` in settings.js)
  versleuteld met `vault.js` (AES-256-GCM, AAD `<tenant>:<veld>`, hoofdsleutel
  `AQUATECH_MASTER_KEY_FILE` → `AQUATECH_MASTER_KEY` → `/data/master-key`).
  Sessies in tabel `sessions` (alleen SHA-256 van het token, vingerafdruk van
  wachtwoord-hash/toegangscode, `sessionIdleDays`/`sessionMaxDays`).
  Wachtwoorden: async scrypt N=2^17 + `passwordProblem` (min. 12),
  rehash bij inloggen. Eerste beheerder vereist installatiecode (log,
  `SETUP_CODE`) of toegangscode. Tabel `audit` (`store.audit`, nooit geheimen
  in `detail`), bewaartermijnen via `app.locals.maintenance` (elk uur).
  Back-ups (`backup.js`, 0.19.0; sinds SQLite weg is formaatversie 2): alle rijen uit één leestransactie als gzip-regels JSON (`database/table-rows.js` `exportLines`) + AES-GCM (`vault.derive('back-ups')`; bestandsnaam blijft `.db.enc`; versie 1 = SQLite wordt geweigerd),
  ook via `node src/backup.js create` (update.sh doet dat vóór elke update),
  `/data/backups` of `BACKUP_DIR`, dagelijks via `app.locals.backupIfDue`,
  `backupKeepDays`; `store.purgePlan` wist plan + historie-inhoud (AVG). **Vingerafdruk hoofdsleutel** (geen migratie): `vault.fingerprint()` (SHA-256 over een eigen HKDF-sleutel, 96 bit) staat als `keyFingerprint` in `GET /api/admin/backups` en in Beheer > Back-ups, om een kopie in de wachtwoordkluis mee te vergelijken; de sleutel zelf gaat nooit naar de frontend.
  **Back-ups naar Google Drive** (geen migratie, `platform/drive-backup.js`, Beheer > Systeem > *Back-ups naar Google Drive* in
  `beheer/drive-backup.js`; wens Daniël 2026-11-13: instelbaar en inzichtelijk in de app, geen hostscripts): OAuth2 (`drive.file`,
  offline, `prompt=consent`) met een eigen Google-app per installatie (`backupDrive` + geheimen `backupDriveClientSecret`/
  `backupDriveRefreshToken`, status in `backupDriveState`; allemaal `internal` + `liveOnly`, alleen via `/api/admin/backups/drive*`,
  hoofdbeheerders). `runBackup` en het uurlijkse onderhoud (`app.locals.driveBackupSync`) roepen `sync()` aan: alleen de nieuwste
  `keepCount` lokale back-ups, resumable upload als stroom, opruimen op bestandsnaam (niet uploadtijd), één ronde tegelijk, na een fout
  15 min wachten (handmatig *Nu uploaden* meteen), 401 = één keer vers token, daarna `needsReconnect`. Google-app-gegevens wijzigen kan
  pas na verbreken. Tests: `createApp({ googleFetch })` + `test/helpers/google-fake.js` (echte HTTP-server). **Een nieuwe externe opslag
  voor back-ups volgt dit patroon (instelling in de app, status + logboek, nooit tokens in de uitvoer).**
  **Wekelijkse hersteltest** (geen migratie, `platform/restore-test.js` + `restore-test-routes.js`, hostscript `deploy/apps01/restore-test.sh` + systemd `aquatech-restore-test.{service,timer,path}`, servertaak `002-hersteltest-back-up-inrichten`, Beheer > Systeem > *Hersteltest van de back-up* in `beheer/hersteltest.js`): het script zet de nieuwste `pg_dump`-back-up (`backups/postgres`) terug in een wegwerp-postgres-container (zelfde image als productie, `--memory 768m`, `--network none`, anonieme opslag die met de container verdwijnt, altijd opgeruimd), controleert tabellen, schemaversie (back-up mag niet nieuwer zijn dan productie), rijtellingen per tabel tegen productie (marge 25% of 20 rijen) en sanity-queries (organisaties, actieve beheerder, schemaversie) en schrijft `update/status/restore-test.json` (lopende run + 12 runs historie). De app leest dat alleen-lezen en saneert (`sanitizeRun`); instelling (aan/uit, dag, tijd; standaard zondag 03:30) en *Nu testen* gaan via `update/request/restore-test.json` en `restore-test-now.json` (alleen `canUpdate`, audit `hersteltest_*`; het script vertrouwt de aanvraagmap niet, geen symlinks). De timer loopt elk half uur en het script beslist zelf (een gemiste week wordt ingehaald, de eerste keer direct). Uitslag `geslaagd`/`waarschuwing` (oudere schemaversie, afwijkende tellingen, ontbrekende tabellen)/`mislukt`; bewakingscontrole `hersteltest` (fout bij mislukt, waarschuwing bij opmerkingen of meer dan 9 dagen geleden). Getest met een nagebootste docker: `test/restore-test-script.test.js`. **Een controle op `pg_restore -l` (pg-backup.sh, restore-test.sh, db-local restore) vangt de uitvoer eerst in een variabele op en ontsleutelt het bestand apart: `pg_restore -l` stopt na de inhoudsopgave, openssl krijgt een gesloten pijp en `pipefail` keurde daardoor elke back-up groter dan de pijpbuffer af (servertaak 004).** **App-controle op de teruggezette gegevens** (servertaak `005-hersteltest-app-controle`): na de database-controles start het script een wegwerp-app (`docker run`, zelfde image als de draaiende `aquatech`-container, 512 MB, `--read-only`, tmpfs-datamap, alleen het interne netwerk `aquatech-restorenet-<pid>` (`--internal`, geen uitgang: dus geen mail, koppelingen of syncs), hoofdsleutel alleen-lezen, `CAPTCHA_DISABLED=1`, `RUN_AS_ROOT=1`) tegen de wegwerpdatabase en draait er een node-script in (heredoc in restore-test.sh): `/app/api/auth/status` (geen eerste start), een wegwerpwachtwoord op een actieve beheerder zetten **in de wegwerpdatabase**, echt inloggen, `api/me`, `api/plans`, `api/quotes`, `api/admin/users`. De uitkomsten staan als extra regels in `sanity` (zelfde lijst in het scherm); één mislukte regel = `mislukt`. Container en netwerk worden altijd opgeruimd. Een nieuwe controle op de teruggezette app = een regel `say(…)` in dat script. De Drive-test draait in de app (geen docker) en start geen app. De Drive-kopie heeft een eigen, aparte test (hieronder).
  **Hersteltest van de Google Drive-back-up** (geen migratie, `platform/drive-restore-test.js` + `drive-restore-test-routes.js`, Beheer > Systeem > *Hersteltest Google Drive*; `beheer/hersteltest.js` is één fabriek (`createPanel`) voor beide schermen, ids `rt-` en `rtd-`): de Drive-kopieën zijn app-back-ups (`backup.js`) die alleen de app kan ophalen (OAuth `drive.file`), dus deze test draait in de app: `driveBackup.download` (stroom naar een tijdelijke map in `backupDir`, `.drive-restore-test-*`, altijd opgeruimd) → `openBackup` (tijdelijk schema, binnen `asSystem`) → vergelijking met de actieve database (tabellen, schemaversie, rijtellingen met marge max(20, 25%), sanity: organisaties/accounts/schemaversie > 0; back-up nieuwer dan de server = mislukt; Drive-back-up ouder dan 36 uur = waarschuwing). Instelling `driveRestoreTest` {enabled, day, time (standaard zondag 04:30), runs (12)} (`internal`, `liveOnly`, alleen via `/api/admin/restore-test-drive`, `canUpdate`, audit `hersteltest_drive_*`); `tick()` in de uurlijkse `runMaintenance` draait hem als hij aan de beurt is (de eerste keer meteen, gemiste week wordt ingehaald), *Nu testen* = `POST …/run` (202, één tegelijk). Bewakingscontrole `hersteltest-drive`. Tests: `test/drive-restore-test.test.js` (`google-fake.js` kent `alt=media`, `createdNow`, `failDownloads`). **Een volgende bron voor terugzetten (zoals Drive) volgt dit patroon: ophalen naar een tijdelijke map, `openBackup`, altijd opruimen.** **App-controle op de Drive-back-up** (servertaak `007-hersteltest-drive-app-controle`, geen migratie): de app kan geen docker starten, dus na de vergelijking zet `platform/drive-restore-app-check.js` de gedownloade back-up klaar in `UPDATE_REQUEST_DIR/drive-restore/` (`backup.db.enc`, daarna `request.json` {id, name}) en wacht ze op `UPDATE_STATUS_DIR/drive-restore-app.json` (zelfde id; 90 s om opgepakt te worden, 25 min totaal; zonder reactie = waarschuwing met verwijzing naar taak 007, geen mislukking). `aquatech-restore-test-drive.path` start `deploy/apps01/restore-test-drive.sh` (vertrouwt de map niet: geen symlinks, id in uuid-vorm, hoogstens 4 GB): wegwerp-postgres op een intern netwerk, daarna een eenmalige container van het app-image met `node src/backup.js restore-into` (`platform/backup-restore-all.js`: migreert, leegt alle tabellen, `importLines(…, { deferForeignKeys: true })`; weigert zonder `AQUATECH_RESTORE_TEST=1`, dus nooit tegen een echte database) en dan dezelfde `run_app_check` als de lokale hersteltest. **Die app-controle staat in `restore-app-check.sh`, dat `restore-test.sh` en `restore-test-drive.sh` met `source` laden (taak 002 installeert alle drie): een nieuwe controle op de teruggezette app = één regel in het node-script daar.** `mergeAppCheck` (drive-restore-test.js) voegt de uitslag toe: mislukte app = `mislukt`. Tests: `restore-test-drive-script.test.js` (nagebootste docker), `drive-restore-app-check.test.js`, `backup-restore-all.test.js`. **Noodherstel na verlies van apps01** (audit 1.33.0 T-01, geen migratie): `node src/backup.js noodherstel <back-up.db.enc>` = `restoreAll({ emergency: true })` (schakelaar `AQUATECH_EMERGENCY_RESTORE=1`, weigert als in een tabel buiten de hoofdtenant-rij al rijen staan, dus nooit over echte gegevens heen; zelfde import, alles of niets). `db-local.sh restore-app <bestand>` (host-wrapper kopieert het bestand uit Google Drive naar `backups/noodherstel/`; `local-db.sh cmd_restore_app`) richt de eigen PostgreSQL in (`provision_local_db`, gedeeld met migrate), zet COMPOSE_FILE, draait het terugzetten in een eenmalige app-container en start de app pas na succes. Draaiboek: `deploy/apps01/README.md` (*Noodherstel na verlies van apps01*); hoofdsleutel uit de wachtwoordkluis, de Drive-koppeling zelf is niet beschikbaar (staat in de verloren database). Tests: `backup-restore-all.test.js`, `deploy-localdb.test.js`.
  **Terugzetten uit back-up** (1.14.x, geen migratie, `platform/backup-restore.js` + `backup-restore-routes.js`, Beheer > Systeem > *Terugzetten uit back-up* in `beheer/backup-restore.js`): back-up alleen-lezen openen (`openBackup`), per record of per veld (`column` of `column.key`) terugzetten binnen `req.tenantId`; register `ENTITIES` bepaalt tabel, kinderen, overschrijfbeleid (`columns`|`never`, `lockedWhen`) en wat nooit terugkomt. Voorbeeld → wachtwoord → veiligheidsback-up (`runBackup`) → één transactie, audit `backup_teruggezet`. **Bron Google Drive** (geen migratie, `platform/drive-restore-source.js`): de back-up-keuze `drive:<bestandsnaam>` (in alle restore-routes het veld `backup`) haalt de back-up via `driveBackup.download` op naar `.drive-restore-cache-*` in de back-upmap, bewaart hem 15 minuten (`use` met teller, `sweep` elke minuut, resten bij de start gewist) en opent hem daarna met dezelfde `openBackup`; `DriveError` wordt een leesbare melding. Het scherm toont Drive-back-ups als aparte groep in de keuzelijst; audit noemt de bron. Test: `test/drive-restore-source.test.js`. **Een nieuwe bron voor terugzetten gebruikt `driveRestoreSource`-patroon (ophalen, `openBackup`, opruimen), nooit een eigen leesroute.** **Een nieuw soort record = één regel in `ENTITIES`; nooit rechtstreeks SQL buiten dat register. Volledig terugzetten blijft `pve/db-local.sh restore`.** **Regels afzonderlijk** (`platform/backup-restore-lines.js`, routes `…/restore/lines/preview|apply`, geen migratie): offerteregels op `id` (totalen `QuoteCore.totals`), bestelregels op `code` (totalen `totalsOf` + verzendregel, reservering via `stock.releaseOrder`/`reserveOrder`); alleen een nieuwe, niet-geleverde, niet-online bestelling met totalen die bij de regels passen en genoeg voorraad. Een nieuwe soort met regels = één regel in `LINE_KINDS`.
  CSP in server.js: inline scripts alleen in login/setup.html (op hash);
  nieuwe inline scripts elders werken niet. Proces zakt van root naar uid 1000
  (`dropPrivileges`, `RUN_AS_ROOT=1` slaat over). Test-wachtwoorden moeten
  aan het beleid voldoen (bijv. `Tuin-Plan-2026!`).
- **Plan herkennen** (`backend/src/beregening/plan-analyzer.js`): één Claude API-aanroep
  (vision, gestructureerde JSON-uitvoer, fallback "default") die schaal
  (referentiemaat in pixels + lengte in m), vlakken en elementen teruggeeft. De
  frontend (`js/concept.js`) rekent om naar meters en bouwt het concept. Kosten
  begrensd met de instellingen `aiDailyLimit` en `aiHourlyPerIp`; de route valt
  achter de login (behalve met gasten aan). Tests bootsen de API na (geen echte aanroepen).
- **Beregeningsmethode** per vlak: `Hydraulics.methodOf(state, area)` =
  `area.method` → `settings.methods[type]` → `areaTypes[type].defaultMethod`
  (`dripline` | `drippers` | `sprinklers` | `none`). Sproeiers in beplanting
  hebben `areaId` en eigen zonegroepen (`bed-spray`, `bed-rotator`); druppelslang
  en druppelaars zijn de groepen `drip` en `drippers`. `App._syncBedSprinklers`
  plaatst/verwijdert ze bij een wijziging van de methode.
- **Lokale herkenning** (`js/localrecog.js`, standaard): papiermodel
  (`paperModel`: lichtste neutrale pixels per cel, 3e-graads veelterm, iteratief
  zonder donkere cellen; niet bij egaal wit/digitaal of als >4% lichter dan het
  papier wordt) → delen door papier → middelen zonder inktpixels
  (`inkFreeBlur`) → kleurclassificatie (HSV + chroma in `classify`, werkt op
  bleek potlood) → meerderheidsfilter → sluiten → componenten (beeldrand bij
  foto's, titelblok/los grijs zonder contact met de tuin eruit) → contour met
  sleutelgatsnede voor grote gaten. Pixelpijplijn `areasFromPixels` is zonder
  canvas testbaar. Schaal via Tesseract.js 5.1.1 (lokaal in `vendor/tesseract/`,
  `nld+eng`, absolute URL's) + `measureLine` (maatlijn moet aan beide
  kanten voorbij het tekenkader `textBox` lopen); lezingen sterk/zwak
  (`lengthReadings`), keuze in `pickScale`. Geen maat → `Concept.build` geeft
  `gardenWidthPx` en de app vraagt de tuinbreedte; PDF: `paper` {widthM, ratio
  "1:N"} uit `planimport.js`. Labels (`VOCAB` + `matchLabel`, Levenshtein-speling)
  uit 6 OCR-rondes (`readText`: cijfers recht/gedraaid, tekst normaal/zwart-wit
  recht/gedraaid, taal `nld+eng`) typeren gekleurde vlakken of halen omsloten
  lijnvlakken uit (`enclosedRegions`). Referentie: potloodfoto "De Groenblijver" (geen
  maatlijn, schaal 1:50). Zelfde uitvoerformaat als de AI; bij een AI-fout valt
  `makeConcept` terug op lokaal. Unittests in `backend/test/localrecog.test.js`
  laden de frontendcode in een vm-sandbox.
- **Database** (`backend/src/database/db.js`): PostgreSQL is de enige database; zonder `DATABASE_URL`/`DATABASE_URL_FILE` start de app niet
  (`openDatabase` geeft een duidelijke fout; SQLite is volledig verwijderd, besluit Daniël 2026-11-19). Migraties alleen in `PG_MIGRATIONS`
  (pgschema.js, `schema_version`). Tenant-klaar: elke tabel heeft `tenant_id`, id's zijn UUID's.
  `store.js`: users (rol `beheerder`|`installateur`|`klant`, soort `account`|`gast`|
  `systeem`), plans (alleen eigenaar of beheerder) en `history` (append-only
  historie van aanvragen, snapshot zonder achtergrond, wijzigingen binnen 30
  min samengevoegd). Identiteit in `server.js` `identify()`: toegangscode =
  systeembeheerder, sessie-cookie met user-id = account, met gasten aan
  anders gast per browser (`aquatech_guest`). Module **Beheer**
  (`frontend/beheer/`, `role: 'beheerder'` in modules.js) toont historie,
  plannen en gebruikers. De API is ook onder `<module>/api/...` bereikbaar
  (modules gebruiken relatieve `api/...`).
- **Productie draait op een eigen PostgreSQL-container naast de app** (Supabase was eerst in gebruik; de overstap kwam door de egress-limiet
  van het gratis plan; `deploy/apps01/compose.localdb.yml`, `localdb/local-db.sh`, bediening vanaf de Proxmox-host met `pve/db-local.sh`:
  `migrate`, `rollback`, `status`, `backup`, `restore`; dagelijkse versleutelde `pg_dump` via `aquatech-pg-backup.timer`; **elk script dat
  Daniël draait, draait vanaf de Proxmox-host**; Supabase-gegevens: schema `aquatech`,
  Session pooler, secret `secrets/database-url` op apps01, blijft als terugvaloptie staan). Opslag in de database
  telt mee voor de Supabase-limiet (gratis: 500 MB), denk aan grote blobs.
- **PostgreSQL** (0.34.0; SQLite eruit 2026-11-19): `DATABASE_URL`/`DATABASE_URL_FILE` →
  `pgdb.js` (synchrone interface `prepare().get/all/run` en `exec` via werkthread +
  `Atomics.wait`, `?` → `$n`), schema in `pgschema.js` (eigen schema
  `aquatech`, RLS aan, `COLLATE "C"`, BIGINT, DEFERRABLE FK's). SQL schrijf je voor PostgreSQL; kleine verschillen via helpers in db.js
  (`jsonField`, `jsonWithout`, `listTables`, `tableColumns`, `foreignKeys`,
  `deferForeignKeys`, `schemaVersion`). **Nieuwe migratie: alleen in `PG_MIGRATIONS` (pgschema.js)**; `test/postgres.test.js`
  controleert schemaversie en RLS. Testsuite: `TEST_DATABASE_URL` is verplicht (`openDb()` zonder gooit een duidelijke fout; elke
  `openDb()` een eigen schema `aqt_test_*`; een nieuw testschema is een kopie van één gemigreerd sjabloonschema `aqt_sjabloon_<hash van de migraties>` (`database/test-template.js`, ruim zes keer sneller dan alle migraties draaien; `test/test-template.test.js` eist dat de kopie exact gelijk is aan een gemigreerd schema; `TEST_DB_TEMPLATE=0` migreert weer echt; de app zelf migreert altijd echt); CI-job `test-postgres`; de job `test` doet alleen `npm audit` en blijft bestaan als verplichte controle).
  **Terugzetten uit back-up** leest het bestand in een tijdelijk schema `aqt_scratch_*` op dezelfde verbinding (`openScratch`/`dropScratch` in pgdb.js,
  `importLines` in table-rows.js) en ruimt dat altijd op. Lokaal: `/usr/lib/postgresql/16/bin` staat in de sandbox (`pg_ctlcluster 16 main start`,
  wachtwoord van `postgres` zetten, poort 5432). Smoketests in CI starten een `postgres:17`-container op een eigen netwerk (`?sslmode=disable`).
- **Multitenant**: tenants in `tenants` (`environment` `live`|`test`,
  `parent_id`, `disabled`); een testomgeving is een eigen tenant onder een
  live-tenant (eigen plannen/historie/instellingen, gebruikers van de
  live-tenant). Gebruikersnamen zijn uniek per organisatie (live-tenant +
  testomgevingen, `familyIds` in store.js), niet globaal; inloggen
  met organisatiecode = tenant-slug (`store.loginTenant`, leeg = hoofdtenant,
  testcode → live-tenant), onthouden in localStorage `aquatech_org`,
  `login?org=` vult hem in. `users.platform_admin` = hoofdbeheerder (alleen in de
  hoofdtenant, aan/uit via `platformAdmin` op `/api/platform/tenants/:id/users`,
  alleen door een hoofdbeheerder te wijzigen; module
  `frontend/hoofdbeheer/`, API `/api/platform/*`); de hoofdtenant kan niet uit.
  In `server.js` zet `identify()` `req.user` (met `tenant_id` = actieve
  omgeving, `home_tenant_id` = eigen tenant) en `req.tenantId`: gegevens via
  `req.tenantId`, gebruikersbeheer via `homeOf()`. Instellingen per tenant via
  `settingsFor()`. Wisselen: `POST /api/environment` zet de ondertekende
  cookie `aquatech_env` (`<user>:<tenant>`, elke keer opnieuw gecontroleerd)
  en de leesbare `aquatech_env_hint` voor `shared/env.js` (testlabel,
  localStorage-achtervoegsel). Wisselaar in `dashboard/account.js`.
- **Testomgeving zonder koppelingen**: bij het aanmaken van een testomgeving gaan geheimen en instellingen met
  `liveOnly` in settings.js (webshop, Mollie, mail, Visma, seizoensherinneringen) niet mee; `invoicing` wel, met `autoSend` en
  `shopOrders.enabled` uit (`valueForTest`). **Een nieuwe instelling die een extern systeem aanstuurt krijgt `liveOnly: true`.**
- **Audit 1.7.3 opgelost** (Excel in de projectbestanden `audit-fable/`):
  - *Wachtwoord vergeten / e-mail bevestigen* (migratie 48, `platform/account-tokens.js`, `shop-accounts.js`): eenmalige links,
    alleen SHA-256 in `account_tokens`, token in `#t=`; `users.email_verified_at`. Bestelmail naar het accountadres. **Bevestigen verplicht** (aanvalsanalyse 1.50.4, AV-02, geen migratie): `register` start geen sessie (`pendingVerification`, `checkMailPage`), zonder mailserver of `shopPayment.publicUrl` werkt registreren als voorheen (meteen ingelogd; besluit Daniël 2026-11-30, shop nog niet live: bij go-live controleren dat mail en webadres staan); `needsVerification` weigert inloggen in winkel én app (403 `email_unverified`, `refuseUnverified` stuurt een nieuwe link). Noodschakelaar `SHOP_EMAIL_VERIFICATION=0` (testhulp zet hem uit, `test/shop-email-verification.test.js` aan). **Een nieuwe plek die een klant inlogt of een sessie geeft controleert `shopAccounts.needsVerification`.**
  - *VIES* (`webshop/vies.js`, tests `createApp({ viesFetch })` + `test/helpers/vies-fake.js`): btw verleggen alleen met het
    goedgekeurde nummer van het account en niet als VIES het ongeldig noemt; bewijs in `data.vat.vies`.
  - *Terugbetalen* (`webPayments.refund`, `POST /api/admin/web-orders/:id/refund`, `mollie.createRefund`): sleutel per retour of
    annulering; webhook legt `refundedTotal`/`chargedBack` vast. Volledige consumentenretour crediteert ook de verzendkosten.
  - *Eenheden planner → wagen* (migratie 49, `stock_items.unit_content`, `convertPlannedQty` in storefront-cart.js).
  - *Adres zonder PDOK*: vinkje `addressManual` bij afrekenen → `address.unverified`. Bestellimiet per account (`orders.countSince`).
  - *Webadres*: canonical, sitemap, feeds en links in mails alleen uit `shopPayment.publicUrl` (`publicBaseUrl`), nooit de Host-kop.
  - *Sessiecookie* via https `__Host-aquatech_session` (`sessionCookieName`). Klantlinks verlopen (`platform/public-links.js`).
  - *Tenantfilter*: `tools/tenant-filter.js` (`npm run tenant-filter`) + `test/tenant-filter.test.js`; uitzonderingen in
    `tools/tenant-filter-baseline.json` (alleen korter). PostgreSQL `statement_timeout` 30 s (`PG_STATEMENT_TIMEOUT_MS`).
  - Bewust zo gelaten: op rekening voor iedereen (W-02, testfase), limieten in het geheugen (één container), WooCommerce-voorraadsync
    (wordt uitgefaseerd), klantweergave met live-klanten van de eigen organisatie.
- **Functioneel beter uit de audit**: reservering per bestelling (`data.reservedUntil`, `shopPayment.accountHoldDays`,
  `webOrders.releaseExpired` elk uur: op rekening alleen de reservering vrij, bestelling blijft); omschrijving + specificaties per
  artikel (migratie 50, `artikelen/item-details.js`, terugval op `shop_products.description` en zichtbare niet-variatiekenmerken,
  `data.detailsOf` in storefront-data.js met cache); oplopende loginvertraging `loginGuard.wait` (tests: `createApp({ loginDelayMs: 0 })`
  bij veel mislukte pogingen). Een warme shop-pagina kost 0 queries (`queries.test.js`), houd dat zo.
- **Tweestapsverificatie** (migratie 51, `beveiliging/totp.js` + `two-factor.js`, `shared/qr-code.js`): geheim versleuteld
  in `users.totp_secret`, herstelcodes alleen als SHA-256, `totp_last_step` = elke code één keer. Login geeft 401
  `totp_required`/`totp_wrong` (veld `totp`), telling `totp:<user>` in `loginGuard`; winkelinlog weigert zo'n account. Reset door
  beheerder: `DELETE /api/admin/users/:id/totp`. **Verplicht voor beheerders en hoofdbeheerders** (aanvalsanalyse 1.50.4, AV-01, geen migratie): middleware na de wachtwoordpoort in server.js (`needsTotpSetup`, `totp_enabled_at` in `USER_COLUMNS`): API 403 `totp_setup_required` behalve `TOTP_OPEN`, pagina's naar `profiel/?tweestaps=verplicht`, ook `userForGrant` weigert. Noodschakelaar `ADMIN_TOTP_REQUIRED=0` (testhulp zet hem uit, `test/admin-totp-required.test.js` aan; wegwerp-app van de hersteltest gebruikt hem, servertaak 020). **Een nieuwe API die Mijn profiel nodig heeft om 2FA aan te zetten komt in `TOTP_OPEN`.**
- **Echte RLS in PostgreSQL** (`database/tenant-scope.js`, `tenantPolicies` in pgdb.js): rol `aquatech_app` + policy
  `aquatech_tenant` per tabel op `current_setting('aquatech.tenants')`; `identify()` zet de scope (`limitTo(familyIds)`), de
  werkthread doet `SET ROLE` per query. **Nieuwe code die bewust over organisaties heen werkt** (achtergrondtaak, audit,
  uitbesteden) gebruikt `asSystem(fn)` of `pinSystem()`; luisteraars op de request-stream via `bindStream`. Noodschakelaar
  `PG_TENANT_RLS=0`; zonder CREATEROLE alleen een waarschuwing. `test/tenant-rls.test.js`. **Aparte runtimerol** (aanvalsanalyse 1.50.4, AV-11, geen migratie): met `DATABASE_MIGRATE_URL(_FILE)` migreert de eigenaar bij de start op een eigen verbinding (`openPgAsRuntime` in pgdb.js: migreren, `tenantPolicies`, `grantRuntime`, verbinding dicht) en draait de app daarna als de rol uit `DATABASE_URL`: alleen DML op alle tabellen, policy `aquatech_runtime` (alles, voor systeemwerk), geen DDL, geen rollen; lidmaatschap van `aquatech_app` en CONNECT/CREATE op de database regelt de servertaak. Zonder migratie-URL is `DATABASE_URL` de eigenaar (zoals voorheen). Eenmalige opdrachten die alles terugzetten (`restore-into`, `noodherstel`) gebruiken `openDatabase(env, { owner: true })`. Op apps01 ingericht met servertaak `021-aparte-databaserol` (`deploy/apps01/runtime-role.sh`, `compose.runtime-role.yml` in `COMPOSE_FILE`, secret `database-url-runtime`; terugdraaien = dat bestand uit `COMPOSE_FILE` halen). **Nieuwe code die DDL of TRUNCATE nodig heeft hoort in een migratie of een eigenaaropdracht, nooit in de draaiende app.** `test/runtime-role.test.js`.
- **Id's zijn uuid** (migratie 97, `UUID_COLUMNS` in pgschema.js): elke sleutel en verwijzing naar een id is het type `uuid`; bewust tekst gebleven zijn id's van buiten (WooCommerce `shop_products.*`/`stock_items.shop_product_id`, Mollie, Visma, `debtors.shop_customer_id`, `invoices.shop_order_id` = `web:<bestelling>`), `client_id`, `request_id`, `step_id`, `material_id`. De migratie zet een niet-uuid-waarde om naar `md5('aquatech-uuid:' || waarde)::uuid` (in elke kolom dezelfde). **Nieuwe regels**: een nieuw id is `crypto.randomUUID()`; een nieuwe id-kolom komt in `UUID_COLUMNS`-stijl (type `UUID`, nooit `''` als "leeg", gebruik NULL); nooit `COALESCE(uuid, 'tekst')`, `MAX(uuid)`, `LIKE`, `||` of `id > ''` op een id (cast met `::text`, of de nil-uuid als begin van een cursor); `unnest(?::uuid[])` en `ANY(?::uuid[])` voor lijsten id's; een tekst die uit `data` (jsonb) komt vergelijk je met `id::text`. `pgdb.js` (`readQuery`/`writeQuery`, ook `pg-pool.js`): een waarde die geen uuid is geeft buiten een transactie geen rijen (UPDATE/DELETE: 0 wijzigingen), een INSERT ermee blijft een fout; in een transactie en in de foutafhandeling (`error-report.js`) wordt 22P02 voor uuid een 404. Policies (`tenantPolicies`) vergelijken `tenant_id::text`. Tests gebruiken geldige uuid's als fixture (`crypto.randomUUID()` of een vaste constante), nooit 't1'/'u1'. Test: `test/uuid-migration.test.js`.
- **Lastmeting** (geen migratie, `tools/load-measure.js`, H-08): `TEST_DATABASE_URL=… node --import ./test/helpers/fast-scrypt.js tools/load-measure.js [--pool 0|5] [--schaal klein|middel|groot] [--out bestand.xlsx]` start de app met testdata en meet per leesroute p50/p95 en de vertraging van de hoofdthread (`monitorEventLoopDelay`); een hoge hoofdthreadwaarde = zware synchrone queries = kandidaat voor `db.async`. `--schaal groot` (`tools/load-scale.js`) kopieert per tabel een sjabloonrij tot tienduizenden rijen (artikelen, mutaties, bestellingen, audit, historie, gebruikers), want op de kleine testdata vallen de zware routes niet op. Al async: klantenlijst, offertes, facturen, debiteuren, werkorders, zoeken, catalogus, `api/kpis`, `api/tasks`, voorraadlijst, artikelkeuze, bestelvoorstel, mutaties, webshopproducten, codeomzetting, bestellingenlijst, auditlog, gebruikerslijst (patroon: een `…Async`-variant naast de synchrone functie, de SQL in één helper). Sinds 2026-12-01 ook async: backorders, Te picken en de orderpick-lijst (`fulfilment.planAsync`; `rememberBackorders` blijft een kleine synchrone schrijfactie na de async lezing) en de historie (`listHistoryAsync`). Nog synchroon: `/api/tasks`-rest, `merge-suggestions`, Past bij. **Paginering** (TE-11, geen migratie): `/api/admin/users` pagineert op de server als `limit` wordt meegegeven (`q`, `groep` personeel|personeel+gasten|klanten|gasten, `rol`, `offset`; antwoord met `total`; zonder `limit` komt alles zoals voorheen); Beheer > Gebruikers vraagt porties van 200 met *Meer laden* en filtert op de server (het historiefilter toont alleen de geladen gebruikers). `/api/stock/movements` heeft `limit`/`offset` en geeft `total`; het scherm laadt 1000 per keer (*Meer laden*) en de Excel-export haalt eerst alles op. **Een nieuwe zware leesroute gebruikt `db.async` en wordt met dit hulpmiddel gemeten.**
- **Databasepool** (`database/async-db.js` + `pg-pool.js`): `db.async.get/all/run(sql, ...params)` = Promise, met
  PostgreSQL via `pg.Pool` (`PG_POOL_SIZE`, standaard 5, 0 = uit; houdt `search_path`, `statement_timeout` en de RLS-scope per
  verbinding bij), met PG_POOL_SIZE=0 synchroon in een Promise. **Alleen losse queries, nooit een transactie** (geweigerd; transacties
  blijven `db.prepare`/`transaction`). Nu gebruikt voor de sessie van API-verzoeken (`store.prefetchSession`) en de
  webshopcatalogus (`storefrontData.warm`). Een trage leesquery die de server niet mag stilzetten: via `db.async` (alleen met een actieve PostgreSQL-pool; bij `PG_POOL_SIZE=0` draait de query synchroon en blokkeert een trage query de eventloop alsnog). Supabase:
  Session pooler houden (niet 6543), *Pool Size* ≥ `PG_POOL_SIZE` + 2.
- **Verwijderen**: live-tenant via `DELETE /api/platform/tenants/:id`
  met `{ confirm: <slug> }` (`store.deleteTenant`: wist elke tabel met
  `tenant_id` voor de tenant + testomgevingen, uit het schema gelezen, met
  `defer_foreign_keys`; verwijzingen naar gewiste gebruikers elders → NULL).
  Geaccordeerde offerte weg alleen met `{ confirm: <offertenummer> }` (409
  `confirm_required`). Back-ups: `DELETE /api/admin/backups/:name`.
- **README bijwerken** (wens Daniël 2026-11-11): elke PR die features, modules, instellingen of de installatie/het
  reviewproces wijzigt, werkt `README.md` (root) in dezelfde PR bij. Het README is het overzicht voor mensen; de details
  blijven in CLAUDE.md, DOCS.md en CHANGELOG.md.
- **Multitenancy-schakelaar** (instelling `multitenancy`, `platform: true`, Hoofdbeheer > Multitenancy, standaard uit):
  uit = alles in de hoofdtenant, geen organisatiecode bij inloggen, andere organisaties kunnen niet inloggen (`inScope` in
  server.js); datamodel en RLS blijven gelijk. Tests met meer organisaties: `createApp({ env: { MULTITENANCY: '1' } })`.
- **Testdata beweegt mee met elke feature** (wens Daniël 2026-10-19): een
  nieuwe feature (tabel, status, koppeling) krijgt in dezelfde PR testdata in
  `backend/src/platform/test-data.js` (`buildTestData` voor de opbouw, `seedFeatures`
  voor alles wat via de echte stores moet: klantlinks, reacties, werkorders,
  webshop). `test/testdata.test.js` faalt als een tabel met `tenant_id` na
  het vullen leeg is (uitzonderingen met reden in `NO_TESTDATA`).
- **Testdata** (`backend/src/platform/test-data.js`): `POST
  /api/platform/tenants/:id/testdata` (alleen test-tenants) wist de omgeving
  en maakt testaccounts per rol (`<slug>.klant1` enz., één gedeeld
  wachtwoord, alleen in het antwoord), tuinen (zones via de plannerlibs in
  een vm-sandbox) en offertes (`Core.fromPlan`). Testaccounts hebben
  `tenant_id` = de testomgeving; gebruikersbeheer gaat via `usersTenantOf(req)`
  (eigen tenant als het account daar woont, anders `homeOf`).
- **Rollen**: rechten per rol in `frontend/shared/roles.js` (UMD,
  ook door de server ge-required): `Roles.can(user, recht)`; hoofdbeheerder
  (`platform_admin`) heeft alle rechten. Server: `requireRight(recht)`,
  `/api/me` geeft `rights`; dashboardtegels via `right` (en `alt`) in
  modules.js. Installateur ziet alle plannen/offertes van de tenant
  (`/api/plans?all=1`), klant alleen eigen plannen + offertes met
  `quotes.customer_id` = zijn id en status ≠ concept (`POST
  /api/quotes/:id/respond`). Gast = klant. Migratie 6 bouwt `users` opnieuw
  (CHECK op rol) met `foreignKeysOff: true` in `db.js`.
- **Instellingen van uitgezette modules** (geen migratie): een module in `modules.js` kan `configuration: { sections, settings, routes }` hebben (Beheer-secties uit `beheer/indeling.js`, sleutels uit settings.js, API-adressen). Staat de module uit (`isOn(flags, id)`: onderdelen volgen `partOf`, beheer/hoofdbeheer altijd aan; effectieve vlaggen via `moduleFlagsOf(tenantId)` in server.js, uitbesteden is uit zonder multitenancy), dan verbergt Beheer die secties (`hiddenSections`, menu wordt na opslaan van *Modules aan/uit* opnieuw opgebouwd), weigert `PUT /api/admin/settings` die sleutels en een `reset` ervan met 409 `module_off` (een patch die de module tegelijk aanzet telt mee) en geven schrijfacties op `routes` 409 `module_off` (een middleware vóór de routes; lezen blijft werken). Bewaarde waarden blijven staan. Seizoensherinneringen worden zonder portaal niet verstuurd. **Een nieuwe module met eigen instellingen of instellings-API vult `configuration` in; nooit een eigen controle per route.** De Webshop-secties horen bij geen module (de webshop is de instelling `storefront`) en blijven altijd zichtbaar.
- **Modules aan/uit met onderdelen** (geen migratie, `platform/module-switches.js`, register in `dashboard/modules.js`): een kaart in Beheer > Modules is een module met `category` (+ `summary`) of een regel in `FEATURES` met `category`; een onderdeel met een eigen schakelaar is een module met `partOf` + `ownSwitch` of een `FEATURES`-regel met `partOf`. `needs` = werkt alleen als die module aan staat. Een `FEATURES`-regel met `setting` ({key} of {key, field}) bedient de bestaande instelling (één waarheid, nooit een tweede vlag ernaast); `mainOnly` = alleen de hoofdtenant. `moduleFlagsOf` (= `moduleSwitches.flagsOf`) geeft de vlaggen zoals ze gelden, ook in `GET /api/config`; opslaan via `GET|PUT /api/admin/modules` (alles of niets, audit `modules_gewijzigd`). `ALWAYS_ON` is alleen de lijst ter informatie. Een onderdeel zet adressen dicht met `configuration.blocked` (patronen met `*` voor één deel van het pad: 409 `module_off`, ook bij lezen, alleen als het onderdeel zelf uit staat; staat de module erboven uit dan geldt haar eigen regel; `routes` blijft "alleen schrijven"); een achtergrondtaak of een antwoord dat het onderdeel meestuurt vraagt `ModuleTools.isOn(moduleFlagsOf(tenantId), id)`; de frontend verbergt met `data-feature="<id>"` op het element (de zijbalk roept `applyFeatures` aan, klasse `feature-off`), of in code met `AquatechModuleTools.featureOn(id)` of `isOn(config.modules, id)`. **Een nieuwe niet-essentiële functie krijgt in dezelfde PR een schakelaar (standaard aan) en de server volgt hem met `ModuleTools.isOn(moduleFlagsOf(tenantId), id)`; een schakelaar zonder werking komt er niet in.**
- **Rollenbeheer**: rollen per organisatie in tabel `roles`
  (migratie 18, bij de live-tenant via `rootOf`; test volgt live), store
  `backend/src/platform/roles.js` (`store.roles`: `list`, `rightsFor`, `keysWith`,
  `keysOfKind`, `create/update/remove`, cache 30 s). Tabel bewaart alleen
  afwijkingen van de standaardrollen in roles.js plus eigen rollen;
  `users.role` is een vrije sleutel (geen CHECK meer). `identify()` zet
  `user.rights` (`withRights`), `Roles.rightsOf` gebruikt die. Soort
  `medewerker`|`klant` (`Roles.rightsForKind`), `needs` tussen rechten
  (`withNeeds`). Beheerder heeft vaste rechten en als enige `beheer`.
  Standaardrol **planner** (`werkorders` + `planning`). Rechten `planning`
  (planningmodule, `/schedule`, `/share`, `/send`) en `uitvoerder`
  (`workorders.staff`). Klantenlijsten via `keysOfKind('klant')`, nooit
  `role = 'klant'`. API `/api/admin/roles[/:key]`, UI `beheer/rollen.js`.
- **Bekijken als klant** (`beveiliging/impersonation.js`, mode
  `klant` in `impersonations`, migratie 34): beheerder (recht `beheer`) bekijkt
  in een **testomgeving** (alleen daar, wens Daniël) de app als een klant van
  de eigen organisatie; `/api/admin/view-as-customer`, balk bovenin via
  `shared/env.js` (hint `…|klant`), audit `klantweergave_*`. De
  supportimpersonatie van de hoofdbeheerder (mode `support`) blijft zoals hij was.
- **Plannenoverzicht** (`frontend/plannen/`, voor iedereen): tabel uit
  `/api/plans` (eigen) of `/api/admin/plans` (beheerder, `?deleted=1`,
  `historyCount`); samenvatting per plan via `summarize()` op
  `json_remove(data,'$.background')`; tijdlijn via
  `/api/admin/plans/:id/history`. Hergebruikt `beheer/beheer.css`.
- **Offertes** (`frontend/offertes/`, 0.21.0): rekenkern `quote-core.js`
  (UMD, ook door de server geladen: `sanitize`, `totals`, `fromPlan` met
  BOM + arbeidsnormen `LABOR`), opslag/routes in `backend/src/verkoop/quotes.js`
  (tabel `quotes`, migratie 5, nummer `<prefix><jaar>-0001` per tenant),
  bedrijfsprofiel = instelling `quoteProfile` (type `object`). PDF via
  afdrukversie (`#print`, print-CSS), geen PDF-bibliotheek. Document +
  tekenvak/akkoordformulier gedeeld in `offertes/quote-view.js|.css`.
  **Digitale offerte**: openbare pagina `frontend/openbaar/offerte.html`
  (token in `#t=`, naar de server alleen als kop `X-Offerte-Token`; API
  `/api/public/quote[/respond]`); bestanden zonder login via `PUBLIC_FILES`/
  `isPublicAsset` in server.js (nieuwe afhankelijkheid van die pagina daar
  toevoegen). Tabel `quotes`: `share_hash` (SHA-256), `share_token` (vault),
  `acceptance` (JSON-bewijs); met een acceptance geeft PUT 409 `locked`.
  Regels kunnen `optional`/`selected` zijn (`Core.included`, `chooseOptions`).
  E-mail via `mailer.js` (nodemailer, eigen SMTP: `mailServer` + geheim
  `mailPassword`); tests vervangen `mailerFor`.
  afdrukversie (`#print`, print-CSS), geen PDF-bibliotheek.
- **Klantkeuze in de offerte** (geen migratie): zoekveld bovenaan het blok Klant in `offertes.js` (`searchCustomers`/`pickCustomer`); `GET /api/quote-customers?q=` zoekt op de server (max 20, actief, via `store.listCustomerPage({ activeOnly })`) en geeft naam, bedrijf, e-mail, telefoon en adres; een keuze vult `customer.*` in en zet `customerId`. Een nieuwe plek die een klant kiest gebruikt deze zoekroute, nooit de hele lijst.
- **Nieuwe klant vanuit de offerte en btw verlegd** (geen migratie): knop *Nieuwe klant* in `offertes.js` (`openNewCustomer`/`saveNewCustomer`) maakt via `POST /api/customers` een klant (adres via de postcodezoeker, alleen met recht `klanten`; Zakelijk alleen met `beheer`) en kiest hem meteen. Het adres staat als tekst (`AddressLookup.mirror`, verborgen veld), niet als invulveld. *Btw verlegd*: `data.vatShift` {on, number, status, checkedAt, requestId, name} in de offerte; `QuoteCore.vatShifted/totals` (alles 0% btw, alleen met nummer én status `geldig`: onbereikbaar of nog niet gecontroleerd = gewoon tarief), `applyVatShift` in quotes.js controleert het nummer bij VIES (gedeelde `vies` uit server.js; nummer geldig en niet NL, `ongeldig` = 409 `vat_invalid`, `onbereikbaar` wordt bewaard) en overschrijft altijd het bewijs uit de browser. Het offerteadres is alleen vrij te typen als VIES het nummer *geldig* noemt (`checkVatShift` draait vóór de adrescontrole, `addressToVerify`; bij onbereikbaar blijft PDOK gelden, en een adres met een Nederlandse postcode wordt altijd gecontroleerd; nieuwe VIES-vragen max. 20 per minuut per gebruiker; `data-address-manual` in address-lookup.js). Een factuur uit zo'n offerte (`fromWorkOrder`) krijgt 0% btw en de vermelding. Een buitenlandse klant als *klantrecord* kan sinds 1.12.8: `sanitizeBusinessProfile(…, { kvkRequired: false })` in `verkoop/customers.js` (webshopregistratie en Beheer houden KvK verplicht) en `checkForeignVat` laat het adres vrij als VIES het (niet-NL) btw-nummer geldig noemt, met dezelfde Nederlandse-postcode-uitzondering. Bewust zo gelaten (net als bij de offerte): VIES bewijst alleen dat het nummer bestaat, niet dat het bij deze klant hoort; een medewerker met recht `klanten` is vertrouwd. De VIES-vraag telt ook mee voor de limiet als de rest van de invoer daarna wordt afgekeurd.
- **Betaaltermijn per klant** (migratie 56 `users.payment_days`, leeg = standaard): `store.cleanPaymentDays` (0-365, `''`/null = standaard); in het veld *Betaaltermijn (dagen)* van de klantkaart (`PATCH /api/customers/:id`, recht `klanten`). De offerte heeft `data.paymentDays` (`QuoteCore.sanitizePaymentDays`): de klantkeuze vult hem in (`/api/quote-customers` geeft de termijn van de klant of de standaard), `withPaymentDays` in quotes.js vult de standaard (factuurinstellingen `paymentDays`) in bij een lege waarde, `acceptance.paymentDays` legt hem bij het akkoord vast. `fromWorkOrder` zet hem op de factuur (`data.paymentDays`, `InvoiceCore.sanitize` rekent de vervaldatum ermee, `paymentText({ days })`). Webshop- en losse facturen gebruiken de standaard.
- **Documenttaal per klant** (migratie 58 `users.document_language`, `nl`|`en`): teksten van klantdocumenten staan in `frontend/shared/doc-text.js` (`DocText.text(taal, sleutel, waarden)`, `clean`, `localeOf`; UMD, ook door de server geladen; een nieuwe tekst in een klantdocument komt in beide talen in `TEXTS`, test eist dezelfde sleutels en invulvelden). De taal staat op de offerte (`data.language`, gekozen via de klantkeuze of de lijst *Documenttaal*) en op de factuur (`data.language`, uit de offerte via `fromWorkOrder`); `quote-view.js` (document + `signForm`), `openbaar/offerte.js`, `invoice-pdf.js`, `invoice-mail.js`, de verstuurmail en de bevestiging in quotes.js gebruiken hem. Een Engels document krijgt de Engelse betaaltekst/mail (`paymentText({ language })`); de ingestelde teksten in Facturen > Instellingen zijn Nederlands. Een nieuwe pagina die `DocText` nodig heeft voor de klant laadt `shared/doc-text.js` (de openbare offertepagina staat in `PUBLIC_FILES`). Webshopfacturen blijven Nederlands.
- **Interne notitie per offerte** (geen migratie): `data.internalNote` (`QuoteCore.sanitize`, 2000 tekens), blok *Interne notitie* in de editor; `forCustomer` in quotes.js haalt hem weg (portaal, openbare link), document/pdf/Excel/mail tonen hem niet. `WorkOrderCore.fromQuote` kopieert hem naar `data.internalNote` van de werkorder (alleen medewerkers; `customerWorkOrder` en `handoverOf` zijn whitelists, dus hij lekt niet). **Een nieuw klantgericht uitvoerkanaal van een offerte of werkorder toont `internalNote` nooit.**
- **Kortingsregel op offerte en factuur** (geen migratie): `discountType` (`pct`|`amount`), `discountPct`, `discountAmount` (excl. btw, nooit hoger dan het subtotaal, volgt het teken bij een credit) en `discountNote` (120 tekens, staat op het document) in `QuoteCore`/`InvoiceCore` (`discountOf`, `discountCaption`; `totals` rekent de fractie over de btw-tarieven en geeft `discountType/Amount/Note` terug). Overname offerte → factuur in `fromWorkOrder`, nacalculatie (`hasDiscount`; vast bedrag niet geschaald) en Visma (fractie per regel). **Een nieuwe plek die de korting toont gebruikt `discountCaption`, nooit `discountPct` alleen.**
- **Werkorders** (`frontend/werkorders/`, 0.28.0, recht `werkorders`:
  beheerder + installateur): kern `workorder-core.js` (UMD, `fromQuote`,
  `zonesFromPlan`, `sanitize`, `progress`), opslag/routes
  `backend/src/uitvoering/workorders.js` (tabel `work_orders`, migratie 10, nummer
  `WO-<jaar>-0001`). Alleen uit een offerte met status `akkoord`; koppeling
  met offerte/plan komt altijd uit de offerte. Knop **Werkorder maken** in
  de offerte-editor.
- **Planning + afspraaklink**: module `frontend/planning/` (recht
  `werkorders`; 0.40.0: agenda dag (installateurs als kolommen) / werkweek /
  maand, slepen naar tijdstip → `POST /api/workorders/:id/schedule`; zonder
  eindtijd blok uit geplande uren via `Core.fitHours`, 8 u per werkdag). Werkorder heeft `endTime` en `days`
  (werkdagen, `Core.workDays`). Klantlink zoals de digitale offerte:
  kolommen `share_*`/`viewed_at`/`sent_*` op `work_orders` (migratie 13),
  pagina `frontend/openbaar/afspraak.html` (kop `X-Afspraak-Token`, API
  `/api/public/appointment[/respond]`). Reacties als JSON-logboek in
  `work_orders.appointment`; stand berekend in `appointmentOf` (reactie telt
  alleen voor hetzelfde `Core.momentKey`). `workorders.respond(row, …, { via:
  'account', userId })` is ook bruikbaar voor een klantportaal.
- **Uren en materiaalverbruik** (`backend/src/uitvoering/worklog.js`, kern
  `werkorders/worklog-core.js`, tabellen `work_order_hours`/`work_order_materials`,
  migratie 23): boeken per werkorder (eigen regels; recht `planning` = ook
  voor collega's en na Gereed), `client_id` maakt POST idempotent (offline
  wachtrij in `worklog.js`), urenstaat `GET /api/worklog` → Excel.
  Voorraad haakt in via `workLogStore.hook(fn)` → `stock_movement_id`.
- **Nacalculatie** (recht `nacalculatie`: standaard beheerder): kern
  `werkorders/costing-core.js` (UMD, `compute`), route `GET
  /api/workorders/:id/costing` in `backend/src/uitvoering/costing.js` (hergebruikt
  `invoices.workOrder/quote/list`, `workLogStore.list`, `stock.saleInfo` met
  `{ withCost: true }`; `costPrice`/`hourlyCost` nooit naar facturen-API of klanten), blok + Excel in `werkorders/costing-panel.js`. Kostprijs per
  uur = `quoteProfile.hourlyCost`. Geen eigen tabel.
- **Marge in de offerte** (geen migratie, `QuoteCore.margin` in `frontend/offertes/quote-core.js`, `offertes/offertes-margin.js`, route `GET /api/quote-costs` in `uitvoering/costing.js`): per regel en in totaal (na korting) over de regels met een bekende kostprijs (materiaal met artikelcode en inkoopprijs, arbeid in uren met `quoteProfile.hourlyCost`); de rest staat als "geen kostprijs" en telt niet mee. Waarschuwing onder `quoteProfile.minMarginPct` (intern, 0 = geen). Alleen met recht `nacalculatie`, valt onder de module Nacalculatie, nooit in document, PDF, mail of openbare link. **Een nieuwe plek die de offertemarge toont gebruikt `QuoteCore.margin`, nooit een eigen berekening; inkoopprijzen komen nooit in de offerte-API.**
- **Aanbetaling op de offerte** (V-10, migratie 98, `verkoop/deposit-invoices.js`, `QuoteCore.sanitizeDeposit|depositOf|depositSplit`, `InvoiceCore.fromQuoteDeposit`): `data.deposit` {on, type pct|amount, pct, amount} op de offerte, het bedrag is **incl. btw** en wordt over de btw-tarieven van de offerte verdeeld (`depositSplit`, laatste groep = restant). Bij akkoord (naast de automatische werkorder, `onAccepted` in server.js) komt er één aanbetalingsfactuur: een gewone factuur met `data.deposit` {quoteId, quoteNumber, amount} (zonder dat veld is het geen aanbetaling; nooit `deposit: null` schrijven), definitief en per e-mail met betaallink; zonder mailserver of adres blijft hij definitief en onverstuurd met een taak *Aanbetalingsfacturen versturen* (`invoices.unsentDeposits`). Een unieke index (`invoices_deposit_once`: tenant + offerte, niet gecrediteerd) houdt het bij één. De eindfactuur (`fromWorkOrder` met `deposits` uit `invoices.depositsOf`) trekt per btw-tarief een negatieve regel af met `deposit: true`: `InvoiceCore.totals` rekent de korting alleen over regels zonder dat kenmerk. Instelling `depositInvoice` {enabled} (standaard aan) = module `aanbetaling-automatisch`; routes `GET|POST /api/quotes/:id/deposit-invoice` (recht `facturen`). **Een nieuwe plek die een eindfactuur uit een offerte maakt geeft `deposits` mee; een nieuw klantdocument toont de aanbetaling via `QuoteCore.depositOf`.**
- **Werkorder automatisch bij akkoord** (geen migratie, `workorders.createForAcceptedQuote`, `onAccepted` in `quotes.js`, bedrading `createWorkOrderOnAccept` in server.js): na een akkoord (medewerkerstatus, klantportaal of openbare link) komt er één werkorder (status `open`, zonder planning, eigenaar = offerte-eigenaar) met reservering via `stock.onWorkOrderChange`, audit `werkorder_automatisch_aangemaakt`; nooit een tweede als er al een werkorder van de offerte is; een fout laat het akkoord staan. Instelling `autoWorkOrder` {enabled} (standaard aan, per omgeving, ook `AUTO_WORK_ORDER=0` als startwaarde, zoals de tests) als schakelaar `werkorder-automatisch`. Taak *Werkorders in te plannen* in `api/tasks` (recht `planning`). Tests die handmatig een werkorder uit een geaccordeerde offerte maken zetten hem uit met `AUTO_WORK_ORDER: '0'`.
- **Startscherm installateur**: blok *Vandaag* op het dashboard
  (`dashboard/today.js`, recht `werkorders`), API `GET /api/my-day`
  (`workorders.day`: elke werkdag via `Core.workDays`, `next`, fototelling
  via `ctx.photoCounts`). `werkorders/?id=…#fotos` springt naar de foto's.
- **Installatiedossier per locatie** (`backend/src/uitvoering/locations.js`):
  geen tabel; locatie = adres van werkorder/melding via `locationKey`
  (photos.js, `l-<sha256>`). `GET /api/locations[/:key]` (recht `werkorders`,
  weergave *Per locatie* in `klantdossier/`, `?locatie=`) en
  `GET /api/portal/locations/:key` (klant, zonder bedragen/verbruik/interne
  velden; `portaal/locaties.js`). Portaal-werkorders en -meldingen hebben `location`.
- **Klantportaal** (`frontend/portaal/`, 0.37.0, recht `portaal`: alleen
  klant): `backend/src/uitvoering/portal.js`, `GET /api/portal` (plannen, offertes,
  werkorders, contact) en `/api/portal/workorders/:id` (opleverdossier via
  `customerWorkOrder`, zonder uren/instructies/notities). Werkorder zichtbaar
  als `quotes.customer_id` = klant en offerte ≠ concept. Optioneel:
  `ctx.photos.list(tid, woId, { customerOnly })` en `workorders.respond`
  (afspraak bevestigen, `POST .../appointment`).
- **Klanten** (module `frontend/klanten/`, recht `klanten`: beheerder + installateur, migratie 54 `users.address`, 55 index `invoices_customer`): een klant is een
  account met een rol van het soort klant (`keysOfKind('klant')`), ook zonder inlog (`store.createCustomer`, `password_hash` NULL, niemand
  kan erop inloggen). `verkoop/customers.js`: `GET|POST /api/customers` (zoeken `q`, filter `group`, `limit`/`offset`), `GET|PATCH
  /api/customers/:id` (klantkaart met offertes/werkorders/facturen, elk alleen met het bijbehorende recht), `POST .../invite` (zeven dagen
  geldige wachtwoordlink van de webshop, `shopAccounts.invite`; alleen hoofdtenant + mail + webadres). Klantgroep en groothandel wijzigt
  alleen recht `beheer`; adres altijd via `requireVerifiedAddress`. Beheer > Gebruikers heeft die velden niet meer (knop *Klantkaart*).
- **Foto's + klantdossier**: `backend/src/uitvoering/photos.js` (tabel
  `work_order_photos`, migratie 14; afbeelding + miniatuur via
  `vault.sealBytes` met AAD `<tenant>:foto:<id>:beeld|mini`, als tekst in de
  db zodat ze in back-ups/Supabase meegaan; server controleert JPEG/PNG/WebP
  op inhoud en stript EXIF). Frontend `werkorders/photos.js|.css` (upload,
  camera via `capture`, `PhotoViewer`), module `frontend/klantdossier/`
  (`/api/dossiers[/:key]`, key `a-<klant-id>` of `n-<hash naam>`).
  Klantportaal: `photos.list(..., { customerOnly: true })` en
  `GET /api/portal/photos/:id`.
- **Kleurthema**: `frontend/shared/theme.js` (UMD: `sanitize`,
  `problems` = contrast met wit, `derive`, `vars`, `css`, `apply`). Instelling
  `theme` (`platform: true`, Beheer > Instellingen weigert hem), alleen via
  `GET|PUT /api/admin/theme` (Beheer > Kleuren, recht `beheer`, 1.9.3: de organisatie komt uit de sessie, nooit uit de invoer; de hoofdtenant-standaard wijzigt bij multitenancy alleen een hoofdbeheerder; Hoofdbeheer
  heeft alleen nog platformbreed: tenants, hoofdbeheerders, Multitenancy). Hoofdtenant = standaard voor iedereen, live-tenant
  optioneel eigen thema (`themeFor` in server.js, testomgeving volgt
  live-tenant). Server levert `shared/theme.css` (openbaar, na brand.css op
  elke pagina, statisch leeg bestand voor file://), injecteert het in
  login/setup/wachtwoord, en openbare API's geven `theme` (vars) mee.
  **Nieuwe kleuren in CSS altijd via `--at-*`-variabelen**, nooit hardcoded.
- **Documentopmaak** (geen migratie, `verkoop/document-layout.js`, Beheer > Organisatie & gebruikers > Documentopmaak in `beheer/documentopmaak.js`): instelling `documentLayout` per organisatie (`internal` + `notInView`, alleen via `GET|PUT /api/admin/document-layout`; `POST …/preview` maakt een voorbeeld-PDF, Beheer tekent hem met pdf.js): logo (PNG-data-adres ≤ 300 kB/2400 px, de browser verkleint en zet om), `logoMode` default|custom|none, positie, hoogte, kop `band`|`plain`, kopkleur (contrast ≥ 4,5 met wit) en accentkleur (leeg = thema), lettertype `sans` (Helvetica) | `serif` (Times), bedrijfsgegevens in de kop, bedrijfsregel en eigen tekst in de voet, paginanummers. Het witte standaardlogo past alleen op een balk; bij een witte kop zonder eigen logo staat de bedrijfsnaam als tekst. **Elke PDF van de server tekent kop en voet met `drawHeader`/`drawFooter` en meet tekst met `pdf.wrap`/`pdf.textWidth` van het document (het lettertype is per document), nooit met een eigen kopcode of de losse `wrap`.** `createPdf({ font })`; kleuren via `paletteOf(layout, themeColors)`. **Afdrukken in de browser** (offerte, werkbon, klantdossier): `shared/doc-layout.js|.css` zet het document in een wikkel met CSS-variabelen (`--doc-primary|accent|font|logo-height`); de server geeft `documentLayout` mee bij `quote-profile` en de openbare offerte. **Een nieuw afdrukdocument in de browser gebruikt `AquatechDocLayout.wrap/logoHtml/footerHtml` en de variabelen, geen eigen logo- of kleurcode.**
- **Wachtwoord**: eigen wijzigen via `POST /api/account/password`
  (pagina `backend/src/paginas/password.html`, route `/wachtwoord`, inline script op
  CSP-hash). `users.must_change_password` (migratie 12): zolang aan toont
  elke pagina het wachtwoordscherm en geeft de API 403
  `password_change_required` (behalve me/health/auth). Standaard aan bij
  aanmaken door een beheerder en bij een reset (`withMustChange` in server.js);
  tests die met zo'n account inloggen geven `mustChangePassword: false` mee.
- **Mijn profiel**: pagina `frontend/profiel/` (geen tegel in
  modules.js; link in het gebruikersmenu van `dashboard/account.js` en
  onderaan `shared/sidebar.js`). API `GET/PUT /api/account/profile`
  (`store.updateProfile`), kolommen `users.email|phone|preferences`
  (migratie 15). Voorkeuren alleen de sleutels uit `PREFERENCES` in store.js
  (`preferencesOf`): `startPage` (dashboard.js stuurt bij de eerste keer per
  tabblad door) en `mailCopy` (bcc via `copyTo` in quotes/workorders.js).
  Versienummer staat niet meer in de kopbalk, alleen voor beheerders op het profiel.
- **Webshopkoppeling** (prototype WooCommerce): `backend/src/webshop/woocommerce.js`
  (adapter Store API/REST v3, `sanitizeShop`, alleen openbare https tenzij
  `SHOP_ALLOW_INSECURE=1` voor tests) en `backend/src/webshop/shop.js` (tabellen
  `shop_products`/`shop_sync`, migratie 11; koppelen aan `Catalog.articles`:
  handmatig code→sku, meta `aquatech_code`, sku = code). Instellingen
  `shopSource` + geheimen `shopConsumerKey`/`shopConsumerSecret` per tenant.
  API `GET /api/catalog` (ingelogd), `/api/admin/shop[/sync]` (beheerder).
  Frontend `beregening/js/shopcatalog.js` legt de prijzen over de catalogus
  (planner + offertes, vóór `fromPlan`); beheer in `beheer/webshop.js`.
- **Uitbesteden** (module `frontend/uitbesteden/`, recht `uitbesteden`:
  beheerder): `backend/src/uitvoering/outsourcing.js`, tabel `work_order_offers`
  (migratie 17; `tenant_id` = uitbesteder, `to_tenant_id` leeg = iedereen,
  na aannemen `receiver_tenant_id` + `received_work_order_id`, geen FK's naar
  de andere organisatie). Opt-in via instelling `outsourcing` {send, receive,
  region}; alleen tussen omgevingen van hetzelfde soort (live/test). Vóór
  aannemen alleen `previewOf` (geen klantgegevens/instructies), daarna
  `handoverOf` → `workorders.createReceived` (werkorder zonder offerte). De
  uitbesteder ziet alleen `execution` (status, planning, stappen). Werkorder-API
  geeft `outsourcing` mee (`ctx.outsourcingOf`). **Open aanbod = aanvraag** (audit B-29, geen migratie): bij een aanbod aan iedereen is Aannemen een aanvraag (`request`: `receiver_tenant_id` gevuld, `received_work_order_id` leeg; `isPending`), de uitbesteder bevestigt (`approve` → `createReceived`) of wijst af (`reject`, aanvrager komt in `declined`); het voorbeeld toont daar de neutrale titel "Werkorder". Een gericht aanbod blijft direct. **Aanbieden begrensd** (B-28): 20 per organisatie per uur (429 `rate_limited`) en één aanbiedingsmail per ontvanger per werkorder (`offeredBefore`).
- **Voorraadbeheer / Artikelen** (0.59.0; hernoemd in 1.4.0, module `frontend/artikelen/`, recht `voorraad`:
  beheerder + installateur): `backend/src/artikelen/stock.js`, tabellen `stock_items`
  (code uniek per tenant = catalogus-/stuklijstcode, `on_hand`),
  `stock_movements` (logboek met `balance`, `source` `gereed`|`handmatig`|
  `verbruik:<id>`) en `stock_reservations` (migratie 24; sinds 96 `work_order_id` of `web_order_id` met echte FK's en een CHECK dat precies één gevuld is: een webshopbestelling reserveert nooit meer onder `order:<id>`). Reserveren =
  benodigd − afgeboekt voor open werkorders, via `ctx.onChange` in
  workorders.js (na POST/PUT/DELETE). Gereed boekt de reservering af, tenzij
  er verbruik is (`syncUsage`, idempotent per verbruiksregel; vanuit
  `workLogStore.hook` met `{ nested: true }`, want `transaction` nest niet). Blok Voorraad op de
  werkorder: `werkorders/stock-panel.js`, API `/api/stock/workorders/:id`
  (recht `werkorders`). Bestelvoorstel (migratie 30): `reorder_qty`
  (*Bestellen tot*, leeg = 2× minimum), `GET /api/stock/reorder`
  (`stock.reorderProposal`), Excel in de browser.
- **Leveranciers** (migratie 59, `artikelen/suppliers.js`, tabblad Leveranciers + blok per artikel in `frontend/artikelen/suppliers.js`): `suppliers` (naam uniek per organisatie zonder hoofdletters, archiveren i.p.v. verwijderen zodra een artikel eraan hangt) en `item_suppliers` (artikelnummer leverancier, `cost_price` leeg = prijs van het artikel, `order_qty` = bestellen in veelvouden, hoogstens één `preferred`). `GET|POST|PATCH|DELETE /api/suppliers`, `GET|PUT /api/stock/items/:id/suppliers` (recht `voorraad`); een artikelgroep heeft er geen, `stock.removeRow`/`setSubItems` wissen de koppelingen. Bestelvoorstel per leverancier (geen migratie): `stock.reorderProposal(tenantId, { preferred })` met `suppliers.preferredByItem` rondt op `order_qty` af, gebruikt de leveranciersprijs en geeft `suppliers` (groepen) terug; Excel groepeert per leverancier. 
- **Weergave artikelgroep bewaakt** (Daniël 2026-12-09): een artikelgroep toont *opties* met waarden (Diameter, Draad) en bestelbare subartikelen; geen samenvoegknop (*Samenvoeging ongedaan maken*), geen "variabel artikel"/"hoofdartikel". `test/artikelgroep-weergave.test.js` bewaakt dat; een andere weergave krijgt eerst een mockup.
- **Woordenschat artikelen** (hernoemd in 1.46, migratie 103, `RENAMED_COLUMNS` in pgschema.js laat oudere back-ups terugzetten): een *artikelgroep* (`stock_items.is_group`) heeft *subartikelen* (`group_id`, `sub_values`; API `/sub-items`, code `subItems`, `articleGroup`). Nooit meer "variant", "hoofdartikel", "samengevoegd" of "variabel artikel" in UI, code, database of tests. WooCommerce-termen (`parentId`, variaties, `shop_products.parent_id`), tenants `parent_id`, categorie-`parentSlug` en GA4 `item_variant` blijven zoals ze zijn (externe woorden).
- **Sprekende artikelcodes** (stap 2 van 3, migratie 104, `artikelen/code-groups.js`, `frontend/shared/article-code.js`, tabblad *Merken & soorten* `frontend/artikelen/code-groups.js`, besluit Daniël 2026-11-26): code = `MERK.SOORT.DIAMETER.DRAADMAAT` (UD.KBI.20.12) of zonder merk `SOORT.DIAMETER.DRAADMAAT` (KBI.20.12); hoofdgroep = merk (`main_groups`), subgroep = soort (`sub_groups`, `main_group_id` leeg = soort zonder merk), `stock_items.main_group_id|sub_group_id`. Draadmaat = BSP in duimen als cijfers (½"=12, ¾"=34, 1"=1, 1¼"=114, 1½"=112, 2"=2), metrisch = het getal zelf; diameter en draadmaat staan alleen in naam en code, nooit in een eigen kolom, en de volgorde van subartikelen (klein naar groot) komt uit de code (`ArticleCode.compareCodes`). Een artikelgroep krijgt MERK.SOORT (bij een tweede van dezelfde soort MERK.SOORT-2). Een uitgegeven code verandert nooit meer; een merk of soort met artikelen houdt zijn code en wordt gearchiveerd. `item_aliases` = oude nummers/EAN als zoeknaam (uniek per omgeving, ook niet gelijk aan een andere artikelcode); `proposeCode` stelt een code voor en meldt of hij bezet is. **Een nieuwe plek die een artikelcode bouwt of leest gebruikt `ArticleCode`, nooit een eigen opbouw; nieuwe code die een artikel verwijdert wist ook `item_aliases`.** **Artikelformulier** (stap 2b/2c): `POST|PUT /api/stock/items` nemen `subGroupId` (merk volgt uit de soort); een artikel met een soort houdt zijn code en soort (409), een nieuwe of gewijzigde code die al een oud nummer van een ander artikel is geeft 409 (`aliasTaken` in stock.js). `GET /api/stock` en `/api/stock/articles` geven `aliases` mee (lijst en keuzelijst zoeken erop); subartikelen staan in de keuzelijst en de lijst klein naar groot via `ArticleCode.compareCodes`. Een artikel zonder EAN krijgt al een eigen Code128 via `Barcode.forItem`. **Bestaande artikelen omzetten** (stap 3, geen migratie, `artikelen/code-conversion.js`, tabblad *Bestaande omzetten* `frontend/artikelen/convert.js`, zijbalk Artikelen > Beheer): `GET /api/stock/code-conversion` stelt per artikel zonder soort een soort (woorden uit de naam, `pickSubGroup`), diameter (`readDiameter`) en draadmaat (`readThread`) voor en markeert `klaar`, `geen_soort`, `geen_diameter`, `bezet` of `dubbel`; `POST /api/stock/code-conversion/apply` (hoogstens 1000 regels) zet alleen wat klopt om in één transactie en meldt de rest per regel (de server bouwt de code zelf met `ArticleCode.buildCode`, nooit uit de browser); de oude code wordt een oud nummer (`item_aliases`, soort `oud`) en `stock.findCode` valt terug op zo'n oud nummer, zodat codes in bestaande offertes en werkorders blijven werken. Oude nummers zitten ook in de zoekindex van de webshop (`storefront-data.js` levert `aliases`, `search.js` zoekt erin) en in `zoek_artikelen` van de MCP-server.
- **Artikelen als subpagina's in de zijbalk** (geen migratie, wens Daniël 2026-11-26, optie A): de groep `artikelen` in modules.js heeft per onderdeel een module met `partOf` en een #-adres (`artikelen/#reserved|counts|texts|media|related|import|units`); `navSection` op de eerste module van een blok zet een tussenkop (Voorraad, Inhoud, Beheer) in `sidebar.js`. Met zijbalk (`body.has-nav`) staat de tabbalk uit; zonder zijbalk blijven de tabbladen. Formulieren en dialogen van Artikelen staan in `#v-forms` buiten de tabbladen, zodat knoppen op elke pagina ze kunnen openen. **Een nieuw onderdeel van Artikelen = een `tab-<naam>`-pane, een tab in `TABS`/`TAB_TITLES` en een module-regel; de sidebar-test bewaakt dat.**
- **Inkoop in de zijbalk** (geen migratie): groep `inkoop` in modules.js met Bestelvoorstel, Inkooporders, Leveranciers en Mutaties als modules met `partOf: 'voorraad'` en een #-adres als `href` (`artikelen/#orders`); `currentId` in sidebar.js markeert het open tabblad, `showTab` roept `AquatechNav.refresh()` aan. Een nieuwe inkoopregel = één module-regel + een tabblad in `artikelen/` (`TABS`, `data-purchasing`). Bestelvoorstel is een tabblad (`loadReorder`).
- **Inkooporders** (migratie 61, `artikelen/purchase-orders.js`, tabblad Inkooporders in `frontend/artikelen/orders.js`): `purchase_orders` (nummer `IO<jaar>-0001`, status concept|besteld|deels_ontvangen|ontvangen|geannuleerd) en `purchase_order_lines` (momentopname van code/naam/eenheid/artikelnummer leverancier, `qty`, `unit_cost`, `received_qty`). `receive` controleert eerst alles en boekt dan via `stock.book` (soort ontvangst, bron `inkoop:<nummer>`, `unitCost` van de regel → FIFO-laag); **een opslagfunctie die een fout teruggeeft in plaats van gooit, mag binnen `transaction` niets half geschreven hebben** (valideer eerst). `incomingByItem` (concept + besteld + deels ontvangen) gaat als `incoming` in `stock.reorderProposal`, zodat niets dubbel wordt besteld (ook bron voor het verwachte aantal bij backorders, punt 15). `fromProposal` maakt per voorkeursleverancier een concept (binnen een transactie via `insertOrder`, want `transaction` nest niet). Leverancier en artikel met orders worden gearchiveerd i.p.v. verwijderd. **Inlezen** (migratie 64 `purchase_orders.supplier_reference`): `POST /api/purchase-orders/read` (`order-read-route.js`, lezer `order-reader.js` met `createApp({ createOrderReader })` voor tests, koppeling `order-matching.js`) leest PDF/foto met de AI van de omgeving (zelfde limieten als plan herkennen, feature `inkoop_inlezen`) en schrijft niets; `POST /api/purchase-orders` met `receiveNow` maakt en boekt alles in (alles of niets, `createReceived`), `rememberSkus` bewaart leveranciersnummers (`suppliers.rememberSku`).
- **Automatische bestelvoorstellen** (migratie `purchase_orders.origin` + tabel `purchase_proposal_dismissals`, `artikelen/purchase-orders.js` `autoPropose`, routes `/api/purchase-orders/proposals[/refresh|approve|dismiss|restore]`, blok in tabblad Bestelvoorstel `frontend/artikelen/proposals.js`): `app.locals.purchaseProposalsAll` (uurlijks in `runMaintenance` en 30 s na de start, per omgeving afgevangen) houdt per voorkeursleverancier één concept met `origin = 'voorstel'` bij; nooit bestellen zonder goedkeuring (`approve` = `place`). Een PUT op een voorstel maakt er `handmatig` van (daarna nooit meer aangeraakt, telt als onderweg); `incomingByItem(…, { excludeProposals })` voorkomt dat voorstellen zichzelf als onderweg tellen. Instelling `purchaseProposals` {enabled} (standaard aan, per omgeving, bewust niet `liveOnly`: alleen concepten), `ctx.proposalsEnabled(tenantId)` = instelling + module voorraad aan; voorstel-routes en sectie `bestelvoorstellen` staan in `configuration` van de module voorraad. Afgewezen artikelen blijven overgeslagen tot ze weer boven het minimum zijn. **Nieuwe code die een artikel verwijdert wist ook de dismissals.**
- **Prijslijst met korting en ingangsdatum** (migratie 122, TAK-0015, `artikelen/supplier-price-list.js`, `frontend/artikelen/price-list.js`): inkoop = bruto × (1 − korting), korting uit `supplier_discount_rules` (artikel > categorie) of `suppliers.default_discount_pct`; brutoprijs, korting en moment staan bij de koppeling (`item_suppliers.gross_price|discount_pct|price_list_at`, `setForItem` behoudt ze als het artikelscherm ze niet meestuurt), de fabrikantcode is `supplier_sku`. Ingangsdatum vandaag of eerder = meteen (`commitLine`: koppeling + `stock.addCostPrice`, verkoopprijs volgt via `repriceItem`), later = `supplier_price_changes` en uurlijks `applyDueChanges`. Handmatig aangepast = artikelprijs wijkt af van de vorige lijst (alleen overschrijven op keuze). Een onbekende code wordt nooit automatisch gekoppeld (`links`/`creates`, nieuw artikel zonder webshop en categorie); vervallen artikelen alleen archiveren op keuze. **Nieuwe code die een artikel verwijdert wist ook `supplier_price_changes` en `supplier_discount_rules`.**
- **Prijsfactor** (migratie 65, `artikelen/price-factor.js`, tabblad Prijsfactor in `frontend/artikelen/price-factor.js`, sidebar Inkoop): `stock_items.price_mode` (`vast` = zoals altijd | `factor`) + `price_factor` (eigen factor, leeg = erven). Verkoopprijs (excl. btw) = inkoopprijs × factor, afgerond met `roundPrice` (instelling `priceFactors`: `defaultFactor`, `rounding` {mode: cent|0.05|0.10|0.50|1.00|x.95|x.99, direction: dichtstbij|omhoog}, factoren per categorie en leverancier; alleen via `GET|PUT /api/stock/price-factors`, opslaan recht `beheer`). **Rangorde**: artikel > voorkeursleverancier > diepste categorie met factor (via het webshopproduct en `placeIn`) > standaard. **Automatisch, zonder goedkeuring** (Daniël 2026-11-19, geen prijsvoorstellen meer): elke nieuwe inkoopprijs (artikelformulier, `cost-prices`, handmatige ontvangst, inkooporder via `stock.receiptCost`) of gewijzigde eigen factor zet de verkoopprijs direct goed (`stock.repriceItem`); opslaan van de instelling (`PUT /api/stock/price-factors`, antwoord `repriced`) en het uurlijkse onderhoud (`app.locals.pricesRefreshAll`: vangt leverancier-, categorie- en menuwijzigingen) doen `priceFactors.repriceAll` (bulk, `stock.applyAutoPrices`). Elke wijziging: audit `verkoopprijs_automatisch` {artikel, oud, nieuw, bron}. Het tabblad Prijsfactor is alleen instelling + overzicht. Verpakkingen zonder eigen prijs en zakelijke kortingen rekenen over de uitkomst. **Een nieuwe plek die een inkoopprijs wijzigt roept `stock.repriceItem` aan (binnen de transactie); verkoopprijs uit inkoopprijs altijd via `PriceFactor.priceFrom`/`roundPrice`.** Margeweergave: `PriceFactor.marginPct` (% van de verkoopprijs, `margin` in de artikel-API).
- **Losse artikelen samenvoegen tot een artikelgroep** (`backend/src/artikelen/group-suggestions.js` + `stock.mergeSuggestions|mergeIntoGroup`, `frontend/artikelen/merge.js`): geen migratie. `GET /api/stock/merge-suggestions` (groepen op naam minus maat/kleur, zelfde eenheid/btw/omzetgroep) en `POST /api/stock/merge { ids, code, name, attributeName, values }` zetten losse artikelen onder een nieuw artikelgroep; id, code, voorraad, prijzen, boekingen en reserveringen blijven (verwijzingen elders gaan op code). Een apart webshopproduct-koppeling vervalt (daarna *In webshop zetten*). Terugdraaien kan niet automatisch.
- **EAN en etiketten** (migratie 62 `stock_items.ean`, unieke index `(tenant_id, ean)` waar gevuld): `frontend/shared/barcode.js` (UMD: `cleanEan`, `encodeEan`, `encodeCode128`, `forItem`, `bars`; ook door de server geladen), `artikelen/labels.js` (`sanitizeLabelTemplates` = instelling `labelTemplates`, `buildLabelPdf`, routes `GET /api/stock/label-templates` en `POST /api/stock/labels`, recht `voorraad`). PDF via `createPdf({ pageSize })`, één etiket per pagina, geen ZPL. Strepen min. 0,19 mm (`MIN_MODULE_MM`), anders een melding. Frontend: blok *Etiketten* in `artikelen/labels.js`, editor in Beheer (`#s-labels`, `renderLabelTemplates` in beheer.js). **Een nieuwe plek die etiketten afdrukt gebruikt `ItemLabels.print(items, sjabloon)`; streepjescodes altijd via `Barcode`, nooit een eigen codering.**
- **Verpakkingen** (migratie 63, `artikelen/packagings.js`, blok in `frontend/artikelen/packagings.js`): `item_packagings` (code uniek per artikel, `factor` ≥ 2 basiseenheden, `sale_price`/`business_price` leeg = factor × stukprijs, eigen `ean`, `audience` iedereen|zakelijk|groothandel via `visibleFor`). Voorraad blijft in de basiseenheid. `GET|PUT /api/stock/items/:id/packagings` (lijst wordt vervangen; EAN uniek over artikelen én verpakkingen: `eanTaken` in stock.js controleert beide). Deel B (`webshop/web-orders.js`): winkelwagencode `CODE@PAL` (`splitCartCode`), `priceCart` geeft een regel met `code` = wagencode, `baseCode`, `stockPer` (= factor), aantal en prijs per verpakking en beschikbaarheid `floor(voorraad / factor)`; voorraad in de basiseenheid via `stockQtyOf`/`stockLinesOf` (reserveren, afboeken, retour-terugboeking, `web-sales`). Een nieuwe plek die bestelregels naar voorraad vertaalt gebruikt `stockQtyOf`. De keuze van een verpakking op de productpagina volgt bij punt 33. **Nieuwe code die een artikel verwijdert of artikelgroep maakt wist ook `item_packagings`.** **Verpakking van verpakkingen** (migratie 117, TAK-0010 deel 2): `parent_id` + `parent_qty` (nullable); een doos van 13 zakken heeft `factor` = factor zak × 13, afgeleid bij het opslaan (`resolveNesting`: kring, onbekende onderliggende en meer dan `MAX_LEVELS` = 3 niveaus geweigerd), dus alle afboeklogica blijft in de basiseenheid. Voorraad (`floor(on_hand / factor)`), kostprijs (kostprijs × factor) en uitsplitsing (`breakdownOf`) per verpakking zijn alleen afgeleid en nergens bewaard: een verpakking heeft geen eigen voorraad, waarde of artikelregel, een artikelgroep-subartikel blijft een eigen artikel. **Een nieuwe plek die voorraad of waarde toont rekent in de basiseenheid en leidt verpakkingscijfers af, nooit een eigen opslag per verpakking.**
- **Tijdelijke prijsaanpassing per artikel** (TAK-0013, migratie 122, `artikelen/item-promo.js`): `stock_items.promo_kind|promo_value|promo_from|promo_until` (waarde met teken: negatief = verlagen, bedrag excl. btw, datums Europe/Amsterdam inclusief); `sale_price` verandert nooit. Alleen de particuliere prijs volgt (`buildCatalog` en `priceCart` via `ItemPromo.applyTo`); een verlaging geeft `promo` {percent, regularIncl, saveIncl} voor de doorgestreepte prijs en badge (`promoNote` in storefront-pages.js), een verhoging is onzichtbaar. Zakelijk rekent altijd over de brutoprijs (eigen prijs en categoriekorting) en wordt begrensd op de actieprijs (`capBusiness`); een verpakking met eigen prijs doet niet mee. Subartikelen hebben een eigen aanpassing. **Een nieuwe plek die een particuliere prijs toont of berekent gebruikt `applyTo`, nooit `sale_price` rechtstreeks.**
- **Kortingen per productcategorie voor zakelijke klanten** (geen migratie): instelling `categoryDiscounts` {rules [{categorySlug, discountPct}]} (`internal`, alleen via `GET|PUT /api/admin/category-discounts`, `webshop/category-discounts.js`, Beheer > Webshop > Zakelijke kortingen in `beheer/kortingen.js`); slugs zijn die van het gepubliceerde webshopmenu. **Rangorde**: diepste categorie met een korting wint (`resolverFor`); een eigen zakelijke prijs van het artikel en een verpakking met eigen prijs gaan voor (geen categoriekorting); verpakking zonder prijs = factor × stukprijs met de hoogste van categorie- en (groothandel) klantkorting, geen staffel; groothandel = hoogste van staffel/klant/categorie (`wholesalePrice(…, categoryDiscount)`, bron `categorie`), nooit opgeteld; particulier nooit. `buildCatalog(rows, sold, tree, config)` zet `priceBusiness` (na korting), `priceBusinessList`, `categoryDiscountPct` en `discountByCode`; de catalogcache onthoudt de kortingen (`discountKey`). `priceCart` haalt de kortingen via de injectie `categoryDiscountsOf` (server.js, alleen een catalogus als er regels zijn). Offertes gebruiken geen zakelijke prijzen. **Een nieuwe plek die een zakelijke prijs toont of berekent gebruikt `priceBusiness`/`priceCart`, nooit `business_price` of `sale_price` rechtstreeks; een groothandelsprijs rekent over `priceBusinessList` met `categoryDiscountPct`.** Orderregels van een verpakking dragen `itemName` (artikelnaam voor de rapportage in de basiseenheid).
- **Omschrijvingen in bulk** (geen migratie, `artikelen/item-text-bulk.js`, `item-text-log.js`, tabblad Teksten > *Alles in één keer schrijven* in `frontend/artikelen/item-texts.js`, routes `/api/stock/item-texts/bulk/todo|run|model` en `/:itemId/restore`, wens Daniël 2026-11-26): per artikelgroep (subartikelen en archief overgeslagen; een samengevoegd artikel krijgt één tekst) eerst `researcher.researchFeatures` (web search, prompt in related-research.js; `validateFeatures` in related-compat.js houdt alleen kenmerken met adres uit de zoekresultaten, bronzin en alle getallen in die zin) en daarna `writer.write` uit alleen de bronvelden (`buildFacts` met de specificaties van Past bij en de kenmerken, velden met "(volgens fabrikantbron)"). Kenmerken en logboek staan in `item_specs.specs` (`kenmerken`, `kenmerkenAt`, `textLog` {action nieuw|overschreven|behouden|hersteld, at, model, reason, previous {text, source eigen|webshop}}); een artikel dat alleen dit heeft krijgt een rij met status `niet_gevonden` en `descOnly` (Past bij zoekt het dan alsnog op en bewaart de extra velden in `saveSpecs`). Zonder bestaande omschrijving en zonder waarschuwing (getal, eenheid, bewering, link) gaat de tekst direct live (`applyWritten`, SEO-velden alleen als ze leeg zijn); met een bestaande tekst oordeelt de AI (`verdict` behouden|vervangen) en bij vervangen blijft de vorige tekst bewaard en kan terug (`restorePrevious`); met een waarschuwing wordt het een concept. De bulkrun telt niet mee voor `aiDailyLimit`, maar heeft een eigen dagplafond (instelling `descriptionBulkDailyItems`, standaard 2000, in het geheugen geteld per omgeving: één container) en een uurlimiet van 120 verzoeken; een artikel in behandeling wordt overgeslagen (`inFlight`, status `busy`) en `applyWritten` overschrijft alleen als de bestaande tekst nog gelijk is aan de `basis` waarop de AI oordeelde (anders `changed`, niets overschreven), logt `product_tekst` en `kenmerken_opzoeken` met status `ok` (**nooit het resultaat van een zoekopdracht als status van het verzoek doorgeven**: `gevonden`/`niet_gevonden` telde zo als mislukt, #490). **Achtergrondtaak** (wens Daniël 2026-11-26, geen migratie, `artikelen/background-jobs.js`): *Alles schrijven* en de Past bij-ronde (opzoeken + koppelen) draaien als taak op de server (`POST|GET …/bulk/job`, `…/job/stop`; `POST|GET /api/stock/related-ai/job`), niet als lus in de browser: de taak loopt door als het venster sluit en het scherm volgt hem elke 3 s (ook na terugkomen). Eén taak per soort en omgeving, stand in het geheugen; starten 6 per uur, dagplafonds `descriptionBulkDailyItems` en `relatedAiDailyItems` (1000). `processBatch`/`researchBatch` verwerken één portie voor zowel het portie-verzoek als de taak. **Hervatten na een herstart** (geen migratie): een lopende taak staat in de interne instelling `backgroundJobs` (`createJobPersistence`: `save` bij de start, `clear` in `onFinish`); `app.locals.resumeBackgroundJobs` (server.js, 30 s na het opstarten) start bewaarde taken opnieuw met wat nog aan de beurt is, want de update-timer herstart de container bij elke release. De dagplafonds staan in Beheer > Instellingen > AI. **Een nieuwe lange AI-ronde is een taak via `createJobs().start`, nooit een lus in de browser.** **Specs in plaats van teksten** (wens Daniël 2026-11-26, geen migratie): de bulkrun staat standaard op `mode: 'specs'`: kenmerken opzoeken (voorkeursbron bosta.com, daarna de fabrikant; alleen met adres en bronzin) en met `drafts.applySpecs` als `stock_items.specifications` zetten (eigen specificaties nooit overschreven, alleen nieuwe namen erbij; marker `specsAt` in `item_specs`); er wordt geen tekst meer geschreven (`mode: 'texts'` bestaat nog). Een omschrijving met `textLog.action` nieuw/overschreven toont de shop niet (`readDetails`, ook feed en JSON-LD), de tekst blijft bewaard. De productpagina zet de zichtbare specificaties als `additionalProperty` in de Product-JSON-LD. **Een nieuwe plek die de omschrijving van een artikel toont gebruikt `detailsOf`, nooit `stock_items.description` rechtstreeks.** **PDF's bij artikelen** (migratie 105, `artikelen/item-documents.js`, deel 1 van 3: opslag en routes, nog geen scherm): tabel `item_documents` (versleuteld, AAD `<omgeving>:artikel-pdf:<id>`, `public` = op de productpagina te downloaden, hash van het ontvangen bestand voorkomt dubbelen). Upload `POST /api/stock/items/:id/documents` (body = de PDF, kop `X-Bestandsnaam`, recht `voorraad`); de PDF gaat door `inspectSlip` (werkthread, opnieuw opgebouwd zonder annotaties, acties en metadata; eigen grenzen via de parameters: 10 MB, 40 pagina's, 5 per artikel). Een echt verwijderd artikel wist zijn PDF's (`stock.removeRow`). **Download op de productpagina** (deel 2a, geen migratie): `readDetails` geeft `documents` per code mee (alleen `public`, subartikel + artikelgroep), `detailsSection` toont het blok *Downloads* en `GET /artikel-pdf/:id/:naam` levert de PDF als bijlage via `documents.file(…, { publicOnly: true })` (gearchiveerd artikel = 404). Het blok in het artikelformulier (deel 3, `frontend/artikelen/documents.js`, `#d-documents`) beheert de PDF's: toevoegen, tonen op de productpagina aan/uit, weghalen. **De PDF als bron voor specificaties** (deel 2b, geen migratie, `artikelen/item-pdf-specs.js`, knop *Specificaties uit PDF lezen*): `POST /api/stock/items/:id/documents/specs` laat `researchPdfFeatures` de PDF's van het artikel (ook van een artikelgroep, niet van een subartikel) lezen (bijlage, geen webzoektocht; verbruik `kenmerken_pdf`), `validatePdfFeatures` houdt alleen kenmerken met een aangeleverd bestand als `source`, een bronzin en getallen uit die zin; een PDF-kenmerk gaat voor een opgezocht kenmerk met dezelfde naam, andere eerder opgezochte kenmerken blijven, en `drafts.applySpecs` voegt alleen nieuwe namen toe aan de eigen specificaties. Nog niet in de bulkrun (alleen per artikel). **Een nieuwe AI-bron voor kenmerken levert `{ name, value, bron, quote }` en gaat door een eigen validator, nooit ongecontroleerd in `kenmerken`.** **Een nieuwe plek die een PDF van een artikel toont gebruikt `itemDocuments.file`, nooit eigen SQL.** Model voor het schrijven: instelling `descriptionAiModel` (standaard Sonnet), kenmerken zoeken met `relatedAiModel`. **Een nieuwe plek die een AI-tekst direct live zet gebruikt `applyWritten` zodat de vorige tekst bewaard blijft.**
- **Artikelafbeeldingen** (`backend/src/artikelen/item-images.js`, migratie 41): tabel
  `item_images` (versleuteld via `vault.sealBytes`, `content_hash` = gedeelde foto's,
  `source_url`) + `stock_items.image_id`; één afbeelding per artikel, upload via
  `PUT /api/stock/items/:id/image` (browser verkleint tot 1200 px), shop toont hem via
  `winkel/artikelfoto/<id>` (catalogus-waarde `own:<id>`, `imageOf` in storefront-data.js, geldt vóór
  het adres van het webshopproduct). Overnemen uit de oude webshop: knop *Afbeeldingen uit webshop*,
  `POST /api/stock/images-import { after }` in porties van 25, herhaalbaar. Tests: `imageFetch` in
  `createApp`. Een nieuw artikelveld in een formulier met knoppenrij: gebruik `.row.actions`.
- **Verkoop, webshop en facturen** (Brincr vervangen deel 1; migratie 26):
  `stock_items` heeft `sale_price`/`vat_rate`/`revenue_group` (Aquatech = bron).
  `backend/src/webshop/shop-sync.js`: tweerichting met WooCommerce REST v3
  (`shopSource.push`/`pushStock`): prijs + beschikbaar (stand − gereserveerd)
  terug via `/products/batch`, daling webshopvoorraad t.o.v. `shop_stock_seen`
  = verkoop (afboeking bron `webshop`), alleen-in-webshop gewijzigde prijs
  wordt overgenomen; `shop_dirty` + `stock.onDirty` → na 3 s, elke 10 min
  `app.locals.shopSyncAll`. Facturen: `backend/src/verkoop/invoices.js` + kern
  `facturen/invoice-core.js` (UMD), tabel `invoices`, recht `facturen`
  (beheerder), instelling `invoicing` (voorvoegsel, betaaltermijn,
  omzetcategorieën groep × btw met grootboekrekening). Concept → definitief
  (nummer `<prefix><jaar>-0001`, vergrendeld) → betaald; credit = nieuw
  concept met negatieve regels. Losse verkoop boekt voorraad af (bron
  `factuur:<id>`). Export Visma als Excel (`exportRows`). Gepland: deel 3
  Visma eAccounting-API.
- **Artikelen met subartikelen** (migratie 33): artikelgroep
  (`stock_items.is_group`, kenmerken in `attributes` `[{ name, values }]`)
  zonder eigen voorraad; elke combinatie is een subartikel (gewoon
  voorraadartikel met `group_id` + `sub_values`, eigen code/prijs/
  voorraad). `stock.setSubItems` (API `PUT /api/stock/items/:id/sub-items`)
  maakt ontbrekende subartikelen aan; eenheid/btw/omzetgroep/archiveren volgen
  de artikelgroep. Artikelgroep-code op een werkorder reserveert niets
  (`chooseSubItem`). Keuzelijst `GET /api/stock/articles` +
  `shared/article-picker.js` (werkorder/offerte: eerst artikel, dan maat).
  WooCommerce: variaties komen mee (REST), `shop_product_id` van een subartikel =
  variatie-id, push via `/products/<id>/variations/batch`,
  `createMissingVariations` + `publish` (knop *In webshop zetten*) maken
  producten/variaties aan vanuit Aquatech.
- **Online betalen in de eigen webshop** (Mollie): instelling
  `shopPayment` {online, publicUrl, onAccount, holdHours} + geheim
  `mollieApiKey` (alleen hoofdtenant, Beheer > Webshop > Betalen).
  `webshop/mollie.js` (client, tests via `createApp({ mollieFetch })` en
  `test/helpers/mollie-fake.js`), `webshop/web-payments.js` (start, sync,
  expireUnpaid, optionsFor). Bestelling met `data.payment = 'online'` heeft
  `data.pay` {status open|betaald|mislukt|verlopen, id, ids, checkoutUrl}; de
  uitkomst komt altijd uit een opvraging bij Mollie (webhook `POST
  /winkel/mollie/webhook/<bestelling>/` krijgt alleen het id, terugkeer
  `?betaald=1` vraagt zelf op); overgang naar betaald één keer via
  `web-orders.changePay`. Verzenden pas na betaling, bevestigingsmail pas na
  betaling, factuur van online betaalde bestelling al bij de betaling (definitief + betaald, `onPaid`-haak; afrondingsregel in `fromWebOrder` houdt het bedrag gelijk), onbetaald
  vervalt na `holdHours` (`app.locals.webPaymentsExpire`, elk uur). Redirect
  naar Mollie loopt via GET `bestelling/<id>/betalen/` (CSP `form-action
  'self'` blokkeert een redirect direct vanuit het formulier).
- **Online betalen, audit 1.33.0** (geen migratie, `webshop/web-payments.js`): een onbetaalde online bestelling houdt de voorraad 30 minuten vast (`data.stockHoldUntil`, `PAY_HOLD_MINUTES`); daarna geeft `releaseUnpaidHolds` hem vrij (`reservationReleasedAt`), de bestelling blijft tot `reservedUntil` betaalbaar. `holdForPayment` (bij het starten van een betaling) en `changePay` (betaald na vrijgave) reserveren opnieuw; te weinig voorraad bij het starten = geen betaling (`?betaalfout=2`). Plafond voor gasten: 2 open onbetaalde bestellingen per e-mailadres, 3 per bezoeker. Betaald op een geannuleerde bestelling of een tweede betaling (`pay.duplicates`): geen betaalhaken, automatisch terugbetalen, haak `onLatePayment`. Terugbetalen: eerst vastleggen (`status: 'aangevraagd'`), dan Mollie, dan afronden; `reconcileRefunds` stemt af via `mollie.listRefunds`. `onPaid(hook, { key })` = stap die bij een fout opnieuw wordt geprobeerd (`catchUpPaid`, moet twee keer kunnen lopen); zonder sleutel loopt hij één keer. **Een nieuwe stap na een betaling die niet verloren mag gaan krijgt een sleutel; een nieuwe terugbetaling loopt via `webPayments.refund`, nooit rechtstreeks `mollie.createRefund`.** Bewust zo gelaten: registreren in de shop meldt dat een e-mailadres al een account heeft (B-30, besluit Daniël 2026-11-23: een neutraal antwoord kan alleen als nieuwe klanten eerst hun mail bevestigen). **Winkelroutes (audit T-19, B-31, B-39)**: `attachToUser` neemt de gastretouren van de bestelling mee; de intrekroute loopt via `orderAccessOf` + `returns.get`. `inspectSlip` draait hoogstens twee controles tegelijk (anders `busy` → 429) en er geldt een limiet per bestelling per minuut. In `POST /afrekenen` staan pogingenlimiet en captcha vóór het rekenwerk; `action=update` heeft een eigen ruime limiet (`totalsLimiter`). Het plafond per e-mailadres voor gasten telt alleen bestellingen die nog voorraad vasthouden. **Een nieuwe zware stap in een openbare route komt ná de limiet en de captcha.** **Bedrading (server.js)**: de stappen `factuur` en `bevestiging` hebben een sleutel (herkansing via `catchUpPaid`); `onHookFailed` → audit `webshop_betaalstap_mislukt`; `onLatePayment` → audit `webshop_betaling_teruggestort`, mail `sendLatePayment` en Bewaking `webshop-terugbetalen` (`lateRefundsNeeded`, sluit vanzelf); `app.locals.webPaymentsRelease` elke 5 minuten. **Een nieuwe stap na een betaling krijgt een sleutel en moet zonder schade twee keer kunnen lopen.**
- **Verzendmethodes** (geen migratie, instelling `shopShipping` in `webshop/shipping.js`): `CARRIERS` = `dpd`, `pallet`, `eigen` (elk `{ enabled, label, zones [{country, name, freeFrom, tiers}] }`, DPD staat standaard aan, pallet en eigen transport alleen als ze expres aan gaan), `pickup` (*Afhalen in Nunspeet*, €0, `ophalen`) en `defaultWeightGrams` op het hoogste niveau. Afrekenen toont een keuzelijst (`<select name="shippingMethod">`, bezorgen eerst, afhalen als laatste); `Shipping.defaultMethod` kiest vooraf nooit afhalen zolang een bezorgmethode kan. De kosten komen als verzendregel (`shipping.priceExcl` + btw 21%, factuurregel *Verzendkosten (label)*). Alleen `dpd` heeft een volgcode. **Code die onderscheid maakt tussen bezorgen en afhalen test op `method !== 'ophalen'` (of `Shipping.CARRIERS`), nooit op `'dpd'`.** Het DPD-label volgt met de DPD-koppeling.
- **Levermethode en levertijd per artikel** (1.18, migratie 74, `webshop/delivery-rules.js` + `delivery-times.js`): regels `{ method, minQty, maxQty }` (dpd|eigen|pallet, aantal in de basiseenheid) op het artikel (`stock_items.delivery_rules`, een subartikel erft van de artikelgroep) en per categorie (instelling `deliveryRules`, `internal`, alleen via `/api/admin/delivery-rules`, Beheer > Webshop > Levermethodes); rangorde artikel > artikelgroep > diepste categorie > geen beperking. `priceCart` geeft `delivery.blocked` (`blockedMethods`: een methode mag als hij is toegestaan of zwaarder is dan alles wat het artikel toestaat; **een gemengde wagen gaat met de zwaarste methode (pallet) mee**, geen weigering of splitsen; geen enkele regel die past = alles geblokkeerd behalve ophalen); ophalen valt buiten de regels. Pallet en eigen transport kunnen per land een aantalstaffel `qtyTiers` hebben (gaat voor de weegklassen). Levertijd: per methode `leadDays` {min,max} (of null = onbekend) + `dayType` `calendar`|`working` in `shopShipping` (standaard DPD 1-2 kalenderdagen, pallet 3-5 werkdagen, eigen 5-10 werkdagen, ophalen 0); een eigen levertijd van het artikel (`lead_days_min/max`) gaat voor alles; niet op voorraad = verwachte datum van een openstaande inkooporder, anders `item_suppliers.lead_days`, plus de methodetijd; anders **"Levertijd op aanvraag"**. Altijd indicatief (externe partijen), geen belofte in voorwaarden of mail; `data.shipping.eta` is een momentopname op de bestelling. Bestelregels bevatten de regels niet. **Een nieuwe plek die bezorgopties toont gebruikt `shippingQuote` (met `cart.delivery`), nooit `Shipping.optionsFor` zonder `blocked`.** Bewust zo gelaten: automatisch splitsen van een gemengde wagen en levertijd per zending bij backorders (fase 2 van de spec `levermethode/spec-levermethode-levertijd.docx`).
- **Bestellen als gast** (geen migratie, `webshop/guest-orders.js`, instelling `shopPayment.guestCheckout`, standaard aan, Beheer > Webshop > Betalen): afrekenen zonder account via de loginmuur (*Bestellen zonder account*, `afrekenen/?gast=1`, verborgen veld `guest=ja`; `refreshTotals` in storefront-checkout.js stuurt `guest` mee). `payments.guestCheckoutAllowed` = online betalen werkt (sleutel + webadres) én niet uitgezet. **Een gast is altijd een particulier** (nooit zakelijke prijzen, btw verleggen, VIES, groothandel of dropshipping: die vragen een account; `place` forceert dat met `user.guest`), **betaalt altijd online** (nooit op rekening; `paymentOptionsOf` geeft voor `GUEST_VIEWER` `['online']`) en voor voorraad geldt dezelfde `priceCart.ok` (geen backorder-bestellen). De bestelling heeft `user_id` NULL en `data.guest` {hash = SHA-256 van het token, sealed = het token versleuteld met `vault` (AAD `<tenant>:gastbestelling:<id>`) voor de mails}; `shapeFull` geeft alleen `guest: true`, hash en sealed komen nooit uit `guestAccessOf`/de API. **Toegang**: `createGuestOrders` (`newAccess`, `hasAccess`, `grantedToken`, `linkOf`); de browser onthoudt het token in cookie `aquatech_gastbestelling` (httpOnly, Lax, over https `__Host-`, hoogstens vijf bestellingen); de mail bevat `…/bestelling/<id>/?k=<token>`, dat `GET /bestelling/:id` tegen een cookie inwisselt en doorstuurt naar het adres zonder token (Referrer-Policy no-referrer; het token staat dus nooit in adresbalk, Referer of GA-`page_location`). Een link verloopt zoals andere klantlinks (`platform/public-links.js`: 180 dagen na plaatsen of 90 na de laatste wijziging). Alle bestelroutes (`bestelling/:id`, `betalen`, `factuur.pdf`, `retour`, `retour/:id/intrekken`) gaan via `orderAccessOf` (eigen account of gasttoken); zonder toegang geeft een gastbestelling een neutrale pagina zonder gegevens (betalen in een andere browser), een onbekende bestelling zonder inlog gaat naar inloggen. **Een nieuwe route op een bestelling gebruikt `orderAccessOf`, nooit `orders.getForUser` alleen.** Limieten: 3 gastbestellingen per e-mailadres per uur (`orders.countGuestSince`), 10 per bezoeker per uur (`guestOrderLimiter`), captcha-actie `checkout`. Mails: `guestLinkOf` (alleen in de mail aan de klant, nooit in de melding aan het bedrijf; link alleen met het webadres uit Beheer). Retour als gast: `returns.request/withdraw` met `{ guestOrderId }` (alleen die bestelling). **Account na de bestelling** (alleen aangeboden en geaccepteerd zodra de bestelling online betaald is): `POST /bestelling/:id/account` (alleen wachtwoord; naam en e-mailadres van de bestelling, via `accounts.register`, dus dezelfde limiet van 5 per uur en dezelfde controle op een bestaand adres) koppelt alleen déze bestelling (`orders.attachToUser`, audit `webshop_gastbestelling_gekoppeld`); er wordt nooit op e-mailadres aan een bestaand account gekoppeld (het adres is niet bevestigd). GA: `checkout_guest` (alleen de keuze, geen tweede `begin_checkout`) en `checkout_type` `gast`|`account` op `purchase`. **Betalingsherinnering ook voor gasten** (besluit Daniël 2026-11-18, geen vinkje): na een uur één mail met de gastlink naar het bij het afrekenen ingevulde (onbevestigde) adres, via `reminderAllowed` (max. 1 per bestelling en 1 per adres per 24 uur, ook over gasten en accounts heen; een account vereist nog steeds een bevestigd, gelijk adres). Bekend en bewust: iemand kan zo een ander adres een ongevraagde mail laten krijgen; beperkt door de captcha-actie `checkout`, de gastlimieten (3 per adres en 10 per bezoeker per uur) en de herinneringslimiet, en de mail zegt dat niets doen genoeg is. Bewust zo gelaten: geen "link kwijt"-formulier (de eigen browser houdt het cookie; anders contact opnemen), geen gastbestelling zonder online betalen.
- **Afleveradres** (geen migratie): webshopbestelling `data.address` = afleveradres (verzenden/pakbon), `data.billingAddress` = factuuradres, `data.deliverySame`; het formulier stuurt `deliveryForm=1` mee en zonder `deliverySame=ja` geldt "afwijkend" (`deliverySameOf`; een aanroep zonder `deliveryForm` = gelijk). Velden `delivery*` (PDOK-controle per adres, `deliveryUnverified`), `billingCountry`. `fromWebOrder` zet het factuuradres op de factuur. Offerte: `data.delivery` {same, address}; werkorder/bestelling uit een offerte gebruikt dit later (items 7/8). **Een nieuwe plek die een bestelling verzendt of een pakbon maakt gebruikt `address`, een factuur `billingAddress || address`.**
- **Planner ↔ webshop** (geen migratie): `GET /api/config` geeft `shop` (`{ ordering }` of `null`, alleen hoofdtenant met `storefront` aan); planner (`beregening/index.html`, `data-shop-link`) en zijbalk (`shared/sidebar.js`) tonen daarmee de link terug naar `/`. Knop *Alles in winkelwagen* in de stuklijst (`app.js` `_cartForm`) post `q:<code>` naar `POST /winkelwagen/planner` (storefront.js; `plannedLinesFrom` + `setCartLines` in storefront-cart.js): prijs, btw, subartikelen, voorraad en groothandelsvoorwaarden komen uit `priceCart`, het planaantal *vervangt* het aantal in de wagen, onbekende codes gaan als `?plan=&niet=` naar de winkelwagenpagina. Een nieuwe plek die materiaal naar de wagen stuurt gebruikt dit adres.
- **Knop naar het beheer in de shopkop** (geen migratie): `viewer.isStaff` (shop-accounts.js, = account dat geen klant is) → `staff` in `renderWith`; `layout()` toont `.shop-admin` (header) en *Naar het beheer* (mobiel menu) naar `${root}app/`. Gast/klant/bezoeker nooit; pagina's voor staff zijn `private, no-store`. Een nieuwe shopkop-knop voor ingelogden volgt dit patroon (rol op de server, niet met CSS).
- **Vindbaarheid voor zoekmachines en AI** (`webshop/seo.js`, geen migratie): zuivere functies voor JSON-LD (`Store`, `WebSite`, `Product`/`Offer`, `BreadcrumbList`, `FAQPage` uit de Beheer-pagina `veelgestelde-vragen`), `robots.txt`, `sitemap.xml`, `llms.txt` en `productfeed.xml` (Merchant Center); routes in `storefront.js` (alleen bij shop aan), `layout()` in storefront-pages.js zet canonical/OpenGraph via `seoHead`. Een pagina zonder `canonicalPath` krijgt `noindex`; **een nieuwe openbare pagina die in zoekresultaten hoort geeft dus een `canonicalPath` mee** (en komt in `sitemapEntriesOf`). Webadres: `shopPayment.publicUrl`, anders de host van het verzoek (`publicBaseUrl`). Prijzen in JSON-LD/feed zijn altijd consumentenprijzen incl. btw.
- **Google Analytics (GA4) in de webshop** (geen migratie, `webshop/shop-analytics.js` + `storefront-analytics.js` (asset `analytiek.js`), Beheer > Webshop > Google Analytics): instelling `shopAnalytics` {enabled, measurementId} (`liveOnly`, alleen hoofdtenant, `sanitizeAnalytics`: alleen een geldig `G-…`-ID, anders leeg). **Zonder actief ID (uit of ongeldig) staat er niets in de pagina en blijft de CSP gelijk**; met ID zet `layout()` data-attributen op `<body>` (`analyticsAttributes`: ID, klantgroep, privacy-adres, `data-internal` voor medewerkers, `data-shop-events`), laadt `analytiek.js` en komt de link *Cookie-instellingen* in de voet. `cspWith` voegt alleen `https://www.googletagmanager.com` aan `script-src` en `connect-src` ook `*.google-analytics.com`/`*.analytics.google.com` toe; er komen nooit inline scripts bij. Een voorbeeld (`?voorbeeld=1`) meet niet. Het script laadt **niets van Google vóór Accepteren** (Consent Mode v2: alles `denied`, bij Accepteren alleen `analytics_storage` granted, advertentie-opslag nooit, `allow_google_signals: false`); keuze in localStorage `aquatech_shop_consent`; Weigeren of intrekken zet `ga-disable-<id>` en wist `_ga*`-cookies. Gebeurtenissen: de server zet ze per pagina klaar (view_item_list, view_search_results, search_no_results, view_item, view_cart, planner_to_cart, begin_checkout, checkout_login_wall, checkout_error (alleen het soort fout, nooit de tekst), purchase op de bedankpagina met bestelnummer als transaction_id); het script meet kliks zelf (select_item, add_to_cart, remove_from_cart, add_shipping_info, add_payment_info) en voorkomt een dubbele purchase via localStorage. Nooit naam, e-mail of adres in een gebeurtenis; `item_id` = artikelcode. Een nieuwe pagina met gebeurtenissen geeft `events` aan `layout()` (builders in shop-analytics.js). Nog niet gebouwd uit het koopfunnel-voorstel: sign_up/login, Core Web Vitals en de eigen serverkant-funnelteller. Tests: `test/shop-analytics.test.js` (het script draait in een vm-sandbox met een nagebootste DOM).
- **Onzichtbare captcha** (geen migratie, `beveiliging/captcha.js` + `shared/captcha.js`, Beheer > Toegang & beveiliging > *Onzichtbare captcha*): Google reCAPTCHA v3. Instelling `captcha` {enabled, siteKey, minScore, onUnreachable} + geheim `captchaSecret` (beide `liveOnly`, per omgeving; de inlogpagina gebruikt de hoofdtenant, tekening indienen de organisatie van `?org`, de shop de hoofdtenant). `createCaptcha({ settingsFor, fetchImpl, disabled, report })` → `activeOf`/`publicOf` (alleen de sitesleutel gaat naar de browser), `check(tenantId, { token, action, remoteIp })` (token verplicht en eenmalig, de actie moet gelijk zijn, score ≥ `minScore`), `checkSecret`. In server.js: `captchaGate(req, tenantId, action, token)` doet de controle + auditlog `captcha_geweigerd` (nooit het token) en geeft status 400 `captcha_failed` of 503 `captcha_unavailable`. **Zonder actieve captcha doet alles niets: geen veld, geen script, de CSP blijft gelijk.** Actieve captcha: `captchaFields(actie)` in storefront-pages.js (verborgen veld `captchaToken` met `data-site-key`/`data-captcha-action` + de vermelding van Google, want het kenmerk is verborgen), `shared/captcha.js` (laadt Google pas bij het eerste gebruik van een formulier en vraagt vlak voor het verzenden een vers token; `data-captcha-skip` op een knop die geen token nodig heeft), de inlogpagina krijgt `<meta name="aquatech-captcha">` en een uitgebreide CSP (`sendAuthPage`), de openbare planner via `publicPlannerCaptcha`, de shop via `captchaKeyOf` in storefront.js. Acties staan in `ACTIONS`. **Google onbereikbaar of geheim geweigerd**: `onUnreachable` `allow` (standaard; limieten en inlogblokkering blijven) of `block`, altijd een waarschuwing in Bewaking (sleutel `captcha`, sluit bij herstel). Een clientfout (adblocker) geeft **geen** vrijkaart: het formulier gaat met een leeg token weg en de server weigert met een duidelijke melding. Noodschakelaar bij een foute sleutel die het inloggen blokkeert: omgeving `CAPTCHA_DISABLED=1`. **Een nieuw openbaar formulier krijgt een actie in `ACTIONS`, `captchaGate` na de limiet en vóór het werk, en (shop) `captchaFields`.** Tests: `createApp({ captchaFetch })` + `test/helpers/captcha-fake.js`.
- **Adres via postcode** (PDOK Locatieserver): `backend/src/platform/address-lookup.js`
  (server haalt op, 24 u cache, tests via `createApp({ addressFetch })`), routes
  `GET /api/address-lookup` (login) en `GET /winkel/adres/`; de browser belt nooit
  rechtstreeks naar PDOK. Gedeelde frontendcomponent `shared/address-lookup.js`:
  zet `data-address-lookup` op een adresveld en laad het script; de shop gebruikt
  `AddressLookup.attach` in `storefront-checkout.js`. Nieuwe adresvelden altijd zo. Sinds 1.5.6 is het adresveld zelf alleen-lezen (alleen postcode/huisnummer/toevoeging invulbaar) en controleert de server elk gewijzigd adres met `createAddressGuard`/`requireVerifiedAddress` (moet exact PDOK zijn; ongewijzigd ouder adres blijft geldig); een nieuwe route die een adres opslaat krijgt die middleware. Tests gebruiken `test/helpers/pdok-fake.js` (`addressFetch`).
- **Afrekenen zonder knop**: land/btw-nummer/verzendmethode werken het totaal op de achtergrond bij (`storefront-checkout.js`, `refreshTotals`, onderdeel `data-shipping-options` + `.checkout-summary` worden vervangen); de knop *Totaal bijwerken* is alleen de terugval zonder script. Nieuwe invoer die het totaal beïnvloedt: stuur hem mee in `refreshTotals`.
- **Groothandelsvenster** (`webshop/wholesale.js` + `storefront-wholesale-pages.js`, migratie 44): `/winkel/groothandel/`
  voor klanten met `users.wholesale` (alleen bij klantgroep `zakelijk`, vaste korting `wholesale_discount` 0-50%; Beheer >
  Gebruikers). Snelbestellijst, plakken van code + aantal (`parseOrderList`) en opnieuw bestellen posten alle naar hetzelfde adres
  (veld `action`, dus relatieve links blijven kloppen). Per artikel `order_pack_size`, `order_min_qty` (veelvoud van de eenheid) en
  `price_tiers`; **let op**: `min_qty` is de minimumvoorraad, niet de minimale afname. Stukprijs = zakelijke prijs min de hoogste van
  staffel- en klantkorting (niet opgeteld). Voorwaarden gelden alleen voor groothandelsklanten (`priceCart(..., { wholesale })`;
  `packProblem` blokkeert afrekenen). Winkelwagencookie: 60 regels, 9999 stuks, 3600 tekens (`addCartLines`).
- **Categorieboom en menu** (`webshop/category-tree.js|.json`, geen migratie): de indeling van aquatechshop.nl (hoofdcategorie → tot vijf niveaus) met intro en afbeelding (`assets/cat-*.webp`, lokaal). Een product hangt op *naam* aan de diepste passende categorie (`placeIn`; de webshop levert alleen platte namen); onbekende namen blijven losse categorieën, alleen een hoofdcategorie genoemd = *Overig*, `hidden` = alleen via het adres (Beregening oud). `catalog.categories[]` heeft `children`/`parentSlug`/`depth`/`count` (incl. subcategorieën); `groups[].categories` zijn de bovenste. Menu: koppen zonder link, flyout per niveau (`nav-fly`, CSS), smal scherm geneste `details`. Pagina's `groep/<slug>/` en `categorie/<slug>/` delen `browsePage` (zijbalk, prijsfilter, blokken, sorteren, 24 per pagina). Aanpasbaar in Beheer > Webshop-inhoud > Menu: content-sleutel `menu` in `shop_content` (concept/live/vorige, `normalizeTree` in shop-content.js, `treeOf` in `createStorefrontData`, editor `beheer/webshop-menu.js`); de vier koppen (`group`) zijn vast, hernoemen houdt de indeling via `match`. De standaardboom (JSON) geldt zolang er niets gepubliceerd is.
- **Backorders en deelleveringen** (geen migratie, `webshop/fulfilment.js`): alles zit in `web_orders.data`: per regel `shippedQty` (in de eenheid van de orderregel), `shipments` [{id, at, by, lines [{index, qty}], tracking}], `allowPartial` (*Deellevering toestaan*, standaard aan; `POST .../allow-partial`), `backorderSince` (een bestelling uit een offerte met tekort, of na een deellevering) en `backorderReadyAt` (na een ontvangst weer leverbaar, gewist bij het verzenden). Status blijft `nieuw` tot alles geleverd is (dan `verzonden`, factuur en verzendmail zoals altijd: één factuur per bestelling, pas bij de laatste zending); na een deellevering kan niet meer geannuleerd worden. De leverstatus wordt **berekend, niet bewaard** (`fulfilment.plan(tenantId, orders)`, vier queries per 200 artikelen): fysieke voorraad min reserveringen van werkorders, verdeeld over de open bestellingen eerst-besteld-eerst-geleverd (reserveringen met `web_order_id` en `created_at` van de bestelling); per regel `ready`/`backorder`/`expected` (verwachte datum uit `besteld`/`deels_ontvangen` inkooporders, gedekt in dezelfde FIFO-volgorde); `canShip` = alles leverbaar, of een deel bij `allowPartial`. `webOrders.ship(tenantId, id, lines|null, user, { trackingCode, ignoreStock })` / `POST /api/admin/web-orders/:id/ship` is de API voor deelleveren én voor de latere orderpick-app: `lines` [{index, qty}] met minder dan leverbaar laat het verschil op backorder (reservering krimpt via `stock.issueOrderPart`), `ignoreStock` mag meer dan de voorraadstand zeggen. `GET .../backorders` (tabblad Backorders, Excel in de browser), Te picken toont alleen wat nu kan (`waitingForStock` de rest), de pakbon krijgt kolommen besteld/eerder/nu/backorder + verwacht (`hasBackorderColumns`, teksten `packing.*` in DocText), `onPartialShipped` stuurt de mail. Na een ontvangst (`afterReceive` in de inkooporder-routes) markeert `markBackorderReady` bestellingen die weer kunnen. **Een nieuwe plek die wil weten wat van een bestelling nog geleverd moet worden gebruikt `remainingOf`/`withFulfilment`, nooit `line.qty` alleen.** `listToPick`/`listBackorders` zetten eenmalig `backorderSince` (een kleine schrijfactie vanuit een leesroute, bewust: zo wordt ook een tekort door een telverschil onthouden). **Per regel in backorder met reden** (TAK-0023, geen migratie): in het orderdetail (`webshop-bestellingen/bestellingen.js`) heeft elke open bestelling per regel *Te leveren nu* (standaard het leverbare aantal); minder dan het restant vraagt een reden (`BACKORDER_REASONS` in web-orders.js: `onvoldoende_voorraad` of `voorraad_klopte_niet`). `ship(…, { reasons: [{ index, reason, actualStock }] })` / `POST …/ship` met `reasons`: bij `voorraad_klopte_niet` boekt `ship` eerst in dezelfde transactie een voorraadcorrectie (`stock.book`, soort `correctie`, bron `bestelling:<nummer>`) naar het werkelijke aantal, daarna de zending; een fout daarna draait alles terug (`shipError`). Elke reden komt in `data.backorderLog` (wie, wanneer, regel, aantal in backorder, reden, voorraad voor/na) en staat als Backorder-historie in het detail. Een bestelling met `backorderSince` toont de pill *Backorder*. De pakbon van een zending (`POST …/:id/packing-slip` met `shipmentId`) heet voor de tweede en volgende zending *Nalevering bij bestelling …* en toont alleen de regels van die zending (`orderForShipment` zet `followUp`). **Bestelvoorstel**: `webOrders.backorderDemand` (alleen lezen, geen schrijfactie, dus ook binnen een transactie) geeft per artikel het openstaande backorder-aantal met de ordernummers (bestellingen met een vervallen reservering tellen niet mee); `stock.reorderProposal(…, { backorders })` zet `backorder` bij de regel en bestelt boven het minimum minstens backorder min onderweg. Onder het minimum is de backorder al meegeteld (de reservering staat in `available`), dus daar telt hij niet dubbel. Facturatie is ongewijzigd. Bewust zo gelaten: bestellen zonder voorraad in de shop (backorders ontstaan nu uit offerte-bestellingen, telverschillen en deelverzenden) en een factuur per zending.
- **Bestelling bij de leverancier vanuit een klantorder** (TAK-0022, migratie 121, `artikelen/supplier-fulfilment.js`, `delivery-address.js`, blok in `frontend/webshop-bestellingen/leveranciersbestelling.js`): `stock_items.supplier_delivers` (vinkje in het blok Leveranciers, `PUT /api/stock/items/:id/supplier-delivers`); `webOrders.onPlaced` (na de transactie; ook `notifyPlaced` na een offerte-bestelling) zet per leverancier één concept-inkooporder klaar (`createForCustomerOrder`: `web_order_id`, herkomst `klantorder`, unieke index per klantorder en leverancier, leverancier = `preferredByItem`, artikelnummer leverancier anders de interne code), afleveradres klant (bij ophalen ons magazijn), `delivery_kind|delivery_to`. Nooit automatisch versturen: `POST /api/purchase-orders/:id/approve-send` = `place` + `purchaseOrderMail.send` (bcc naar het bedrijfsadres; zonder mailserver 409 en het concept blijft). `POST …/:id/tracking` bewaart de volgcode van de leverancier en mailt de klant (`sendSupplierTracking`, één keer per code) alleen bij afleveradres klant. Een order met `web_order_id` buiten het magazijn telt niet mee in `incomingByItem`. Overzicht: `GET /api/purchase-orders/customer-orders[?webOrderId=]` (tabblad Backorders en het orderdetail). **Een nieuwe plek die een klantorder-bestelling maakt gebruikt `createForCustomerOrder`, en versturen loopt altijd via approve-send.** Bewust zo gelaten: het label *Volgcode* bij de eigen verzending is algemeen maar de eigen volgcode blijft DPD-specifiek (geen vervoerderkeuze); track & trace uit de mail van de leverancier herkennen en filter op leverancier ontbreken nog.
- **Dropshipping met eigen pakbon** (migratie 69 `web_order_slips`, `webshop/order-slips.js`, geen DPD): afrekenvelden `dropshipping=ja` + `dropshipProofEmail` (niet bij ophalen) → `data.dropshipping` {proofEmail, slip}; de klant uploadt de PDF na het bestellen via `POST /bestelling/:id/pakbon` (raw `application/pdf`, ≤ 2 MB, ≤ 10 pagina's, `inspectSlip` bouwt hem in een werkthread met pdf-lib opnieuw op, zonder annotaties/acties, versleuteld per bestelling). `pickable` eist de pakbon; `packing-slips.js` `pdfFor` (async) zet via `assemblePdf` de klantpakbon in plaats van de onze. Verzendmail gaat ook naar `proofEmail`. **Een nieuwe plek die een pakbon van een bestelling toont of afdrukt gebruikt `pdfFor`, nooit `packingSlipsPdf` rechtstreeks.** Het afleverbewijs zelf komt met de DPD-koppeling.
- **Orderpick, deel 1: rol en API** (geen migratie, `webshop/orderpick.js`, `shipping-labels.js`): standaardrol **picker** met alleen het recht `orderpick` (beheerder heeft het ook; installateur niet); routes onder `/api/orderpick` (`requireRight('orderpick')`, `no-store`): `GET /orders` (te picken bestellingen via `orders.listToPick`, **zonder prijzen, adres of klantnaam**), `GET /orders/:id` (regels op magazijnlocatie, `scanCodes` = EAN en code van het artikel, bij een verpakkingsregel de EAN van de verpakking en de wagencode, `shipmentCount`, `label`), `POST /orders/:id/pick` {lines [{index, qty}], shipmentCount} = `webOrders.ship` met `expectedShipments` (andere zendingen intussen → 409 `changed`; nooit `ignoreStock`, nooit "alles"), `POST …/shipments/:sid/packing-slip` (`pdfFor(…, { shipmentId })`: aantallen van die zending via `orderForShipment`, eerdere zendingen meegeteld) en `POST …/shipments/:sid/label`. Het pick-antwoord bevat niet de bestelling zelf. Magazijnlocatie en EAN zijn de bestaande `stock_items.location|ean` en `item_packagings.ean`. **DPD-label**: `createApp({ shippingLabelProviders: { dpd } })` met `{ configured(tenantId), create(tenantId, { order, shipment }) → { pdf, trackingCode } }`; zonder koppeling 409 `label_not_configured` en `label.available = false`; per zending wordt het label één keer gemaakt (`shipment.label` via `recordShipmentLabel`, daarna 409 `label_exists`, gelijktijdig 409 `label_busy`; een herdruk moet de koppeling zelf bieden); een teruggegeven volgcode gaat via `orders.setTracking` bij de bestelling. **Een nieuwe orderpick-route krijgt dezelfde `requireRight`-poort en geeft de picker nooit prijzen of adressen terug.** Bewust zo gelaten: een bestelling heeft één volgcode (`shipping.tracking`, bij de laatste zending de eerste labelcode als er nog geen is); de codes van alle zendingen staan in `shipments[].label.trackingCode`, maar alleen de eerste gaat naar de klant. Een niet-vastgelegd label (databasefout) staat alleen in het geheugen van de server (`unrecordedLabels`, verloopt niet, weg na een herstart; de volgcode staat in het log).
- **Orderpick, deel 2: het scherm** (geen migratie, `frontend/orderpick/`, module `orderpick` in modules.js, groep Magazijn, recht `orderpick`): `orderpick-core.js` (UMD, getest in `test/orderpick-core.test.js`: `findLine`, `clampQuantity`, `initialStates`, `nextOpenLine`, `summarize`, `canFinish`, `pickBody`) en `orderpick.js` (DOM). Flow: lijst → bestelling (regels in de volgorde die de server geeft: locatie, niet-leverbaar onderaan) → per regel één scan, aantal vooraf op het leverbare aantal, OK of *Niet aanwezig* (regel valt weg uit de aanroep: het aantal gaat op backorder) → *Order gepickt* = `POST …/pick` met `{ lines, shipmentCount }` en een `Idempotency-Key` → pakbon en label als blob (knop wordt een link, want een nieuw tabblad na een wachttijd blokkeren telefoons). Scan: Enter van een toetsenbordscanner in `#op-scan`, of de camera met `BarcodeDetector` (alleen waar de browser die heeft); goed = groen + korte trilling + toon, onbekend of al behandeld = rood + trillen. Een regel zonder EAN en code mag met *Bevestig zonder scan*. Voortgang per gebruiker in localStorage (`aquatech_orderpick_progress:<gebruiker>@<omgeving>`, alleen bij dezelfde bestelling en hetzelfde aantal zendingen, 24 uur) en *Net gepickt* (`…_recent`, voor de pakbon of het label achteraf; de server onthoudt de zending-id niet voor de picker). Een 409 `changed` of `not_pickable` wist de voortgang en ververst de lijst. Uitlijning gecontroleerd op 1440 en 375 px (geen horizontale scroll).
- **Orderpick, deel 3: offline** (geen migratie): `offlineAllowed` laat ook het recht `orderpick` toe; `CACHEABLE` heeft `api/orderpick/orders` en `…/orders/:id` (zonder prijzen/adressen, `loadList` haalt de eerste 30 alvast op via `AquatechOffline.prefetch`), `QUEUEABLE` alleen `POST …/orders/:id/pick`, `orderpick/` staat in `PRECACHE_PAGES`. Zonder verbinding geeft de pick 202 `{ queued, id }`: de pagina bewaart `…_queued` (orderId, nummer, wachtrij-id), verbergt die bestelling uit de lijst en toont *Wacht op verbinding*. Geen samenvoegsleutel (elke pick staat op zichzelf; de wachtrij gebruikt zijn eigen `Idempotency-Key`). Bij het versturen komt `synced` met de pick-uitkomst: dan gaat de bestelling naar *Net gepickt* (pakbon en label blijven online); een afgewezen pick (409 `changed`) blijft in het offline-paneel met de keuze weggooien/opnieuw, weggooien zet de bestelling terug. Een `queued`-regel waarvan de wachtrij-id niet meer bestaat wordt bij het laden van de lijst opgeruimd. Pakbon en label zijn bewust niet offline.
- **DPD-koppeling** (geen migratie, `webshop/dpd.js` + `dpd-routes.js`, Beheer > Koppelingen > *DPD verzendlabels* `beheer/dpd.js`): Shipper Webservice REST (login V2_1 `getAuth`, token 24 uur in het geheugen, ShipmentService V3_5 `storeOrders`, A6-PDF, volgcode = `parcelLabelNumber`); test = `wsshippertest.dpd.nl` (labels daar zijn niet geldig), live = `wsshipper.dpd.nl`. Instellingen `dpd` (Delis ID, depot 4 cijfers, afzender, `test` standaard aan) en geheim `dpdPassword` (beide `internal` + `liveOnly`, alleen hoofdtenant, alleen via `GET|PUT /api/admin/dpd` en `POST …/test`; het wachtwoord gaat nooit terug). `createDpd` past in de haak van `shipping-labels.js` (`createApp({ dpdFetch })`; `shippingLabelProviders` overschrijft); een fout met `readable: true` gaat met zijn melding naar de picker. Gewicht per zending = besteld gewicht naar verhouding (max. 31,5 kg), product B2B bij klantgroep zakelijk anders B2C, één pakket per zending. Tests: `dpd.test.js`, `helpers/dpd-fake.js`. **Een nieuwe vervoerder is een provider met `configured`/`create` in dezelfde haak, nooit een aanroep vanuit orderpick.js.** Nog niet: afleverbewijs bij dropshipping, retourlabels, parcelshop, ZPL.
- **Goederenontvangst in de orderpick-app** (geen migratie, `artikelen/goods-receipt.js`, `frontend/orderpick/receiving-core.js` + `receiving.js`, tabblad *Ontvangen* op `orderpick/` (`#ontvangst`, `?ontvangst=<inkooporder>`), module `ontvangst` (`partOf: 'voorraad'`, recht `orderpick`)): routes `GET /api/orderpick/receipts[/lookup?code=|/:id]` en `POST …/:id/receive` onder dezelfde poort als orderpick (recht `orderpick`, `no-store`), zonder prijzen of bedragen. Alleen orders met status `besteld`/`deels_ontvangen`; `lookup` zoekt op ordernummer of leveranciersreferentie, anders op artikel (EAN, code, leveranciersnummer) met nog openstaand aantal. Boeken loopt via `purchaseOrders.receive` (alles of niets, `stock.book`, FIFO-laag met de inkoopprijs van de regel); daarna `webOrders.markBackorderReady` (antwoord `releasedOrders`). Elke regel meldt `seen` (het eerder ontvangen aantal dat het scherm kende): wijkt dat af dan 409 `changed`, zodat een herhaalde tik of tweede scherm nooit dubbel boekt; meer dan openstaat vraagt `allowOver: true` (anders 409 `over_received`). De route `/api/orderpick/receipts` staat in `configuration.routes` van de module voorraad (uit = 409 `module_off` bij schrijven). Bewust niet offline (geen `QUEUEABLE`). Het invoerveld van het aantal wordt tijdens het typen niet opnieuw getekend (anders valt een tik op OK weg). **Een nieuwe plek die inkoopontvangst boekt gebruikt `purchaseOrders.receive`, nooit `stock.book` zelf.**
- **Voorraadtelling** (migratie 87, `artikelen/stock-counts.js`, tabellen `stock_counts`/`stock_count_lines`/`stock_count_entries`, spec in de projectbestanden `voorraadtelling/spec-voorraadtelling.md`): bevroren tellijst per peildatum (alleen `stock_managed`, geen artikelgroepen; prijs per eenheid = gewogen gemiddelde van de FIFO-lagen met prijs, anders inkoopprijs, anders onbekend: nooit raden). Beheer `/api/stock-counts` (recht `voorraad`; afsluiten met wachtwoord, 5 per kwartier), tellen blind onder `/api/orderpick/counts` (recht `orderpick`, nooit verwacht aantal of prijs). Verschil = geteld − stand op het telmoment (`expected_qty` + mutaties sinds het bevriezen tot `counted_at`); afsluiten boekt via `stock.book` (soort `telling`, bron `telling:<nummer>`), alles of niets, niet-getelde regels vragen `open: nul|ongewijzigd`, regels op hertellen `acceptRecounts`. Een artikel met telregels wordt gearchiveerd i.p.v. verwijderd. **Een nieuwe plek die voorraad op basis van een telling corrigeert gebruikt deze telling, nooit `stock.move` met `telling` per artikel.** Beheerscherm: tabblad *Telling* in `frontend/artikelen/counts.js` (`window.ArtikelenCounts`, Excel met samenvatting/regels/ingaven via de report-route). Tellen in de orderpick-app (`frontend/orderpick/counting-core.js` + `counting.js`, modus *Tellen* naast Picken en Ontvangen, `#tellen`): locatie kiezen, scan of tik, aantal leeg vooraf (een lege invoer is geen 0; *Niets aanwezig (0)* is een aparte knop), elke ingave met eigen `clientId` (bij een mislukte verzending dezelfde sleutel, dus nooit dubbel); het scherm kent nooit een verwacht aantal of prijs (test bewaakt dat). **Offline tellen** (geen migratie): `CACHEABLE` heeft `api/orderpick/counts/open` en de regels per locatie (`…/lines?location=`, `loadList` haalt alle locaties alvast op), `QUEUEABLE` de ingave `POST …/counts/:id/lines/:lineId/count` (eigen `clientId`, dus nooit dubbel); zonder verbinding komt 202 `{ queued, id }`, de regel telt alvast als geteld (`queued`, bewaard in `aquatech_orderpick_counts_queued:<gebruiker>@<omgeving>`) en bij `synced` (of weggooien) krijgt de regel zijn echte stand. Afsluiten, hertellen en beheer blijven online. **PDF's** (`artikelen/stock-count-pdf.js`, `GET /api/stock-counts/:id/telstaat.pdf[?alleen=verschillen]` en `…/telformulier.pdf[?locatie=]`, recht `voorraad`, audit `voorraadtelling_telstaat|telformulier`): `createPdf` + `drawHeader`/`drawFooter` met de opmaak van de organisatie (`documentOptionsOf` in server.js); de telstaat toont verwacht (op het telmoment), geteld, verschil en waarde, het telformulier is blind (per locatie een blad, alleen artikel, eenheid en een leeg vak; test bewaakt dat er geen bedrag of verwacht aantal in staat). Knoppen bij de telling in `artikelen/counts.js`.
- **Vracht in de kostprijs** (TAK-0018, migratie 118, `artikelen/freight.js`, tabblad *Vracht* in `frontend/artikelen/freight.js`, instelling `freightSettings` {defaultPct, units met laadmeters}): vracht staat per `stock_layers`-rij (`freight_unit_cost`, `freight_amount`, `freight_source` geschat|handmatig|factuur); kostprijs bij afboeken, `stockValue` en telgemiddelden = inkoopprijs + vracht. Regel per artikel > artikelgroep > tweede categorie > hoofdcategorie > standaardpercentage (`resolveRule`); `allocate` verdeelt een bedrag (percentage-regels eerst, rest naar laadmeters, anders inkoopwaarde, totaal exact). Een vrachtfactuur (`freight_invoices` + `freight_invoice_layers`) werkt alleen de resterende voorraad bij; een nieuwe ontvangst krijgt een schatting van de vorige laag. **Laagvracht wijzig je alleen via `stock.setLayerFreight`; verkoopprijzen volgen vracht niet automatisch.** Test: `test/freight.test.js`. **Ontvangstbon** (TAK-0020, migratie 119): een ontvangst zonder inkooporder (`createReceived`) is een `purchase_orders`-rij met `origin` `ontvangst`; de vracht op de bon (`freight`) gaat via `freight.applyManual` (bron handmatig, in dezelfde transactie) naar de lagen met bron `inkoop:<nummer>`; `POST /api/purchase-orders/:id/freight-invoices` boekt een vrachtfactuur op die lagen (vervangt het bonbedrag). Test: `test/receipt-freight.test.js`. **Document bij de bon** (TAK-0021, migratie 120, `artikelen/order-documents.js`): het ingelezen PDF-document staat versleuteld in `purchase_order_documents` (AAD `<omgeving>:order-pdf:<id>`, `inspectSlip`); de lezer geeft `ean`, `freightAmount` en met `kind: 'freight'` een vrachtfactuur; koppelen is zeker op leveranciersnummer, code, EAN en oud nummer, **nooit automatisch op omschrijving** (`sure` false); `read-invoice` vergelijkt zonder te schrijven, `apply-invoice` zet bevestigde prijzen door via `stock.reviseLayerCost` (verkocht houdt zijn kostprijs). Test: `test/order-document-invoice.test.js`.
- **Inkoopprijzen, FIFO en margerapportage** (migratie 45): `artikelen/stock-costs.js`
  (prijshistorie `stock_cost_prices`, lagen `stock_layers`, kostregels `stock_cost_entries`); elke mutatie via
  `stock.book` gaat langs de lagen (oudste eerst, retour tegen de prijs van de afboeking via `costBasis`,
  onbekende prijs blijft leeg, nooit raden). Nieuwe code die voorraad wijzigt moet via `book`, nooit
  `on_hand` rechtstreeks. Rapportage `webshop/web-sales.js` (`web_sale_lines`, aangevuld bij elke rapportage
  via `sync`, `GET /api/admin/webshop-report`), tabblad Rapportage in `webshop-bestellingen/`.
- **Debiteuren, webshopbestellingen, PDF en mail** (migratie 27):
  `debtors.js` (tabel `debtors`, `ensure` bij definitief, `match_key`),
  `shop-orders.js` (WooCommerce-bestellingen met status uit
  `invoicing.shopOrders` → factuur met `shop_order_id`, uniek; elke 10 min na
  shopsync), `pdf.js` (eigen PDF-schrijver, geen bibliotheek) +
  `invoice-pdf.js`, `invoice-mail.js` (`send`/`autoSend`, PDF als bijlage,
  `invoicing.autoSend`). Routes `/api/invoices/:id/pdf|mail|send`,
  `/api/invoices/shop-orders/sync`, `/api/debtors[/:id]`.
- **Eigen assortiment in de planner**: `/api/catalog` geeft
  `assortment` (catalogus-codes die als niet-gearchiveerd voorraadartikel of
  gekoppeld webshopproduct bestaan). Niet leeg → `Catalog.setAssortment`
  (via `shopcatalog.js`): planner kiest alleen beschikbare artikelen
  (`C.available`/`C.pick`/`C.typeAvailable`, buizen gefilterd in `C.pipes`,
  rotatorkop via `autoRotatorModel`); `BOM.build` zet de rest in
  `rows.missing` (niet in stuklijst/offerte). Leeg = standaardcatalogus.
  Nieuwe artikelcodes in bom.js altijd via `add()` (en zo mogelijk `pick()`).
- **Visma eAccounting** (`backend/src/verkoop/visma.js`, migratie 28):
  OAuth2 per omgeving (refresh token = geheim `vismaRefreshToken`, keuzes in
  `visma`; beide `internal`: alleen via `/api/visma/*`, recht `facturen`).
  App-registratie óók per omgeving (`vismaApp` + `vismaClientSecret`, beide
  `internal` + `liveOnly`, formulier in Facturen → Visma, `GET|PUT /api/visma/app`,
  recht `facturen`; `app(tenantId)` in visma.js): elke organisatie heeft een eigen
  koppeling, er is niets platformbreeds meer. Factuur
  → verkoopfactuur, debiteur → klant (nummer = debiteurnummer), regel →
  Visma-artikel per omzetcategorie. Automatisch alleen met `visma.autoSync`
  (standaard uit) via `invoices.onFinalized` + `app.locals.vismaAll`, vanaf
  `visma.since`. Tests: nagebootste Visma via `createApp({ vismaFetch })`.
  Veldnamen van de Visma-API nog niet tegen de echte sandbox getest.
  Overzicht + logboek (migratie 52, `verkoop/visma-log.js`): `describeConnection` (scopes in gewone taal, `visma.scopes` uit het tokenantwoord) in `GET /api/visma` (`overview`); tabel `visma_log` (`vismaLog.record(tenantId, …)` via `visma.note`, herhaalde fout = teller `repeat_count`, leesactie max 1× per 30 min, bewaartermijn `auditRetentionDays`), `GET /api/visma/log` met keyset-cursor. **Elke nieuwe Visma-actie schrijft een logregel (kort, nooit tokens/secrets) en krijgt `origin` (handmatig/automatisch) mee.**
  Redirect URI (audit T-15): geen vaste standaard; leeg = webadres van de omgeving (`shopPayment.publicUrl`) + `app/api/visma/callback` (`redirectFrom`, `defaultRedirectOf`), zonder beide weigert verbinden; een ingevuld adres dat niet op `/app/api/visma/callback` eindigt is 400.
  Bediening (geen migratie): `visma.paused` + `visma.parts` {invoices, credits, customers} via `PUT /api/visma/controls`; `pendingFilter(tenantId, …)` geldt voor sync én status (klanten aanmaken uit = alleen al gekoppelde debiteuren); `disconnect` (async) trekt het refresh token in via `/connect/revocation` (best effort, `revoked`). **Een nieuw onderdeel dat naar Visma schrijft krijgt een eigen sleutel in `CONTROL_PARTS` en respecteert `paused`.**
- **Tekening indienen + controle** (`backend/src/beregening/drawings.js`):
  knop *Direct een tekening maken* op login.html → `beregening/?tekenen&org=`
  (`isPublicPlanner` in server.js: pagina alleen met `?tekenen`, code van
  beregening/ + enkele shared-bestanden openbaar; `ANON` in app.js: geen
  serveropslag, eigen localStorage-sleutel). Indienen: `POST
  /api/public/drawing` (instelling `drawingRequests`, limiet per IP en per
  tenant, honeypot `website`, `store.submitDrawing` maakt een gast met
  contactgegevens als eigenaar). Plannen: `review_status` concept |
  ter_controle | goedgekeurd (migratie 20), `POST /api/plans/:id/review-request`
  (klant) en `/review` {approve|reopen} (recht `plannen.goedkeuren`). Klant
  wijzigt goedgekeurd plan → ter_controle. Offerte met `planId` alleen uit een
  goedgekeurd plan (409 `plan_not_approved`, `ctx.planReviewOf`).
- **E-mail**: formulier in Beheer → Instellingen (`#s-mail`), API
  `/api/admin/mail[/test]` (alias van `/api/quote-mail`, in quotes.js).
  `mailServer.mode` `smtp` | `connector` (Exchange Online op IP: geen auth,
  `requireTLS`). WAN-IP via `backend/src/platform/wan-ip.js` (ipify e.a., IPv4, 1 u
  cache, `WAN_IP` gaat voor), route `GET /api/admin/wan-ip`.
- **Meldingen** (`backend/src/uitvoering/service-requests.js`, tabellen
  `service_requests` + `service_request_photos`, migratie 25): klant meldt in
  het portaal een storing/onderhoud met foto's (`/api/portal/requests…`,
  recht `portaal`, foto's via `vault.sealBytes` AAD
  `<tenant>:melding-foto:<id>:…`); medewerkers in module `frontend/meldingen/`
  (recht `werkorders`, `/api/service-requests…`). Omzetten via
  `workorders.createReceived` (werkorder zonder offerte); de klant ziet een
  werkorder als `quotes.customer_id` **of** `service_requests.customer_id` =
  klant (`OF_CUSTOMER` in workorders.js, `portal.ownRow`, `photos.customerOwns`).
- **Factuur online betalen in het klantportaal** (migratie 84 `invoice_payments`, `verkoop/invoice-payments.js`, blok Facturen in `frontend/portaal/`): hergebruikt de Mollie-instellingen van de webshop (`configOf`: sleutel + webadres, dus alleen de hoofdtenant; zonder die is er geen knop). Routes in `uitvoering/portal.js` (recht `portaal`): `GET /api/portal/invoices/:id/pdf`, `POST …/pay` (zelfde betaalpagina zolang de poging open is) en `POST …/check` (terugkeer `portaal/?betaald=<id>`); alleen facturen met `customer_id` = de klant, geen concept of credit. Openbare webhook `POST /api/public/invoice-payment/:id/webhook` krijgt alleen het betaling-id; de uitkomst komt uit `mollie.getPayment` (metadata `invoiceId` en bedrag moeten kloppen), de overgang naar betaald is één voorwaardelijke update en zet de factuur via `invoices.setPaid` op betaald (zichtbaar in debiteuren, audit `factuur_betaald_online`, haak `onPaid`). **Een nieuwe plek die een factuur door de klant laat betalen gebruikt `invoicePayments.start`, nooit een eigen Mollie-aanroep.** **Betaallink in de factuurmail** (geen migratie): `invoicePayments.linkFor` geeft een stateless link `GET /api/public/invoice-pay/:id/:handtekening` (HMAC met `vault.derive('factuur-betaallink')`, `publicLinkCheck`: 404 bij een foute handtekening, 410 verlopen via `linkExpired`; `verkoop/invoice-pay-routes.js`, limiet per bezoeker, no-store/no-referrer); de route start via `start` een betaling en stuurt door, de terugkeer (`?teruggekeerd=1`) vraagt Mollie op. Online factuurbetalen is hard beperkt tot de hoofdtenant (`mainTenantId`, audit T-03); een betaling op een gecrediteerde factuur → audit `factuur_betaald_na_creditering` + Bewaking `factuurbetaling-na-creditering`. `invoice-mail.js` zet `{betaallink}` en een regel onder `{betaling}` (`mail.payOnline`); zonder online betalen geen link. **Crediteren en betaald zetten (audit T-02, B-19)**: `finalizeTx` weigert een creditfactuur die met de eerdere definitieve credits boven het factuurbedrag of het gefactureerde aantal per artikelcode komt (`creditProblem`, rijslot op het origineel); `credit()` geeft alleen het resterende. **Een nieuwe plek die een creditfactuur maakt mag `invoices.create` gebruiken, maar definitief maken gaat altijd via `invoices.finalize` (daar zit de grens).** `setPaid` weigert terugzetten van een online betaalde factuur zonder `confirmOnline` (409 `confirm_required`); de route schrijft `factuur_betaald`/`factuur_onbetaald`. Een betaling op een gecrediteerde factuur meldt zich via `invoicePayments.onPaidAfterCredit`.
- **Seizoensherinneringen** (`backend/src/uitvoering/season-reminders.js`,
  tabel `season_reminders_sent`, migratie 31): instelling `seasonReminders`
  {enabled, portalUrl, items [{key, title, month, day, text}]} in Beheer →
  Instellingen. Elk uur (`app.locals.seasonRemindersAll`) mail via de
  tenant-mailserver aan klanten die in die omgeving wonen (test = alleen
  testaccounts; uitgeschakelde tenants overgeslagen) met e-mail + werkorder, één
  keer per sleutel per jaar (tot 21 dagen na de datum). Portaal: `reminders`
  (60 dagen), knop opent het meldformulier als onderhoud
  (`portaal/?herinnering=<key>`), afmelden via voorkeur `seasonReminders`.
- **Vaste AI-uitkomst + leren** (`backend/src/beregening/recognitions.js`, tabel
  `plan_recognitions`, migratie 22): `/api/plan/analyze` bewaart per omgeving
  onder SHA-256 van de afbeelding + model + `PROMPT_VERSION` (plan-analyzer.js)
  en geeft dezelfde tekening daarna uit de opslag (`recognition.cached`, geen
  kosten/daglimiet); `fresh: true` = opnieuw. Leren: de browser telt per
  kleur/textuur-vakje (`featureKey`, `FEATURE_VERSION`) welk type er lag
  (`LocalRecognizer.learn`) na een AI-herkenning of goedkeuring en stuurt alleen
  tellingen (`POST /api/plan/learn`); `GET /api/plan/learned` telt op,
  `classMap` gebruikt een vakje vóór de vaste regels. Andere vakjesindeling =
  `FEATURE_VERSION` ophogen (in localrecog.js én recognitions.js). Vaste test op
  Daniëls voorbeeldplan `test/fixtures/tuinontwerp-voorbeeld.png`.
- **Sproeierbibliotheek**: `beregening/js/sprinklerlib.js` (UMD,
  `window.SprinklerLib`; elke pagina/sandbox laadt hem vóór catalog.js) met
  behuizingen (`mount`, `regBar`) en nozzles (`group`, `arcs`, `rMin`,
  `matched`, `perf` [{bar, r, q l/u}]). `Catalog.setLibrary(eigen)` leidt
  `rotatorModels`, bereik per sproeiertype en artikelen af; sproeier heeft
  `body` + `model` (nozzle-sleutel, MP-sleutels als voorheen). Rekenen via
  `C.nozzleOf`/`headRange`/`fitHead`/`headPr`/`headMinBar`/`sprinklerFlowLph`.
  Eigen regels per omgeving in tabel `sprinkler_library` (migratie 29,
  `backend/src/beregening/sprinklers.js`, alleen afwijkingen van de standaard), Excel via
  Beheer → Sproeiers (`beheer/sproeiers.js`). Automatisch plaatsen: kostenweging
  `WEIGHTS` in planner.js (groen = 85–130% van het gemiddelde, droog/nat
  omliggend via `dry`/`wet`), type `auto` = `Planner.bestPlace` per gazon.
- **Toverstaf** (`js/autotrace.js`) en PDF-import (`vendor/pdf.min.js`, pdf.js
  3.11.174 met `isEvalSupported: false`) werken volledig in de browser.
- **Snelheid/navigatie**: `shared/common.js` in de `<head>` van elke
  pagina (vóór sidebar.js): `getJson('api/me'|'api/config')` deelt één verzoek
  per pagina, `excel()` laadt ExcelJS pas bij export (geen exceljs-scripttag
  in pagina's, test bewaakt dat), `origin()` = terugknop naar de herkomst
  (referrer), `onReturn()` = herladen na bfcache. Bestanden met `?v=<versie>`
  krijgen `private, max-age=31536000, immutable` (`staticHeaders`). Startpagina:
  server zet `<meta name="aquatech-start">` op het dashboard (`startPageOf`).
  Links naar een item altijd direct (`?id=`), nooit via een overzicht.
- **Paginering van lijsten** (geen migratie, `shared/pager.js` + `shared/pager.css`, besluit Daniël 2026-11-27: alle tabellen paginering): elke `table.grid` met meer dan 25 rijen krijgt vanzelf een balk boven en onder (25/50/100/300/Alles, één bewaarde keuze `aquatech_artikelen_paginagrootte`); rijen buiten de pagina krijgen `pager-off` (bij afdrukken staan ze er wel). Een rij met klasse `sub-item` of `data-pager-join` blijft bij de rij erboven; `data-no-pager` zet het uit voor een tabel die zelf in porties tekent en dan `AquatechPager.attach` gebruikt (artikellijst, Past bij). **Een pagina met lijsten laadt `shared/pager.css` en `shared/pager.js` (test bewaakt dat); een nieuwe lijst is een `table.grid` en krijgt het vanzelf. "Alles selecteren" en andere acties op de zichtbare rijen gebruiken `AquatechPager.shownIds(table)`, nooit de hele lijst.**
- **Queries**: per verzoek één query voor sessie+gebruiker+tenant
  (`store.findSessionWithUser`), tenant per verzoek onthouden
  (`withRequestCache`, AsyncLocalStorage), statische bestanden 30 s zonder
  sessiequery (`auth.isAuthenticatedForAsset`). Geen `SELECT *` als grote
  kolommen niet nodig zijn; overzichten via `jsonDigest` (db.js); geen query
  per regel. `test/queries.test.js` bewaakt dat.
- **Nieuws** (`frontend/nieuws/`, voor iedereen): berichten (tabel
  `news`, migratie 19, `backend/src/platform/news.js`, recht `nieuws` = plaatsen,
  doelgroep `medewerkers`|`iedereen`, optioneel mail naar collega's) en het
  versielogboek in gewone taal `frontend/nieuws/releases.js` (punten met
  `for: [rechten]`). **Het Nieuws-deel van het fragment in `changes/` komt bij de release bovenaan releases.js**
  (test eist dat). `api/me` geeft `news` (aantal nieuw, cache 30 s);
  gezien-stand in voorkeuren `newsSeenAt`/`seenRelease` (`POST /api/news/seen`).
- **Offline/PWA**: `frontend/sw.js` (geregistreerd door
  `shared/common.js`, ook manifest), regels in `shared/offline-core.js`
  (UMD, getest), pagina-API + paneel `shared/offline.js|.css`. Gegevens alleen
  voor de lijst `CACHEABLE` en een eigen account met `werkorders`; gewist bij
  uitloggen/andere gebruiker. **Schrijfactie offline-geschikt maken**: kop via
  `AquatechOffline.headers({ key, label, base, patch })`, 202 `{ queued }`
  afhandelen; server: `Idempotency-Key` werkt generiek (`idempotency.js`),
  conflictcontrole met `ifBaseOf(req)` → 409 `conflict`. Nieuwe GET die offline
  moet werken: in `CACHEABLE`. Nieuwe pagina offline: `PRECACHE_PAGES` in sw.js.
  Nieuwe schrijfactie in de wachtrij: ook in `QUEUEABLE` (offline-core). Een
  verzonden item draagt `X-Aquatech-Owner` (`<user>@<tenant>`, `AquatechCommon.ownerOf`);
  de server weigert een andere eigenaar (409 `owner_mismatch`, 0.69.0).
  Lokaal bewaarde gegevens (planner-concept, terugval-wachtrij) bewaren hun
  eigenaar en worden alleen aan die gebruiker getoond/verstuurd.
- **Foutmeldingen + debugmodus** (`platform/error-report.js`): elke 500 krijgt een foutcode (`errorId`, ook in het log
  `[fout <code>]`). Instelling `debugMode` (per omgeving, Beheer > Instellingen > Foutopsporing): aan + recht `beheer` → foutantwoorden
  (400+) krijgen `debug` (oorzaak, databasecode, plek in `src/`, aanroepketen; geheimen via `redact` eruit) en kop
  `X-Aquatech-Debug`; `shared/common.js` toont dan `shared/debug-panel.js`. `catchAsync` op app en webshoprouter: async routes
  hoeven geen eigen `wrapAsync` meer. **Een eigen foutantwoord na een `catch` bewaart de oorzaak met `withCause(res, error)`**;
  zet nooit `error.message` van een interne fout rechtstreeks in `message` (alleen bij bewust leesbare fouten, zoals SMTP).
  Webshopfouten: `respondShopError(res, error, next)` uit woocommerce.js (`SourceError` = leesbaar, met `cause`; rest → 500).
  Frontend: een terugvalmelding bij een status zonder `message` altijd via `AquatechCommon.statusMessage(status)`, nooit `HTTP ${status}` (test bewaakt dat); een netwerkfout geeft de fetch-hulp in common.js al een leesbare melding.
  Mailfouten: melding altijd via `mailFailure(error)` uit mailer.js (+ `withCause`), nooit `error.message` van nodemailer.
  Webshop: `MollieError` (leesbaar, met `cause`); bij facturen voor webshopbestellingen alleen een `InvoiceStepError` letterlijk bij de bestelling, andere fouten → log + "interne fout"; een foutuitkomst die als JSON naar de browser kan gaan krijgt de oorzaak niet-opsombaar (`withHiddenCause` uit error-report.js).
  Een nieuwe leesbare fout met een onderliggende oorzaak: `new Error(melding, { cause: error })` of `new SourceError(…, status, error)`.
- **AI-koppeling / MCP-server** (`backend/src/mcp/`, migratie 57 `oauth_grants`): `POST /app/mcp` (stateless, JSON,
  `mcp-server.js`), tools in `mcp-tools.js` (`zoek_klant`, `maak_klant`, `zoek_artikelen`, `maak_concept_offerte`: alleen concept,
  prijzen uit de voorraad, twijfel als `line.note` die `forCustomer` weglaat). OAuth 2.1 in `oauth-server.js` (metadata, registratie
  met ondertekende client-id, `/oauth/authorize|token|revoke`, toestemmingsscherm `paginas/koppelen.html`) en `oauth-grants.js`
  (tokens `aqt_<soort>_<tenant>.<geheim>`, alleen SHA-256, rotatie). Instelling `aiConnector` per omgeving; `userForGrant` in
  server.js controleert elk verzoek opnieuw (account, wachtwoord-vingerafdruk, omgeving, koppeling aan, geen klant: alleen intern, wens Daniël). **Een nieuwe tool** krijgt
  een scope in `SCOPES` (met de rechten van de rol), een limiet en audit bij schrijven, en schrijft hoogstens een concept.
  Concept-werkorder (scope `werkorders.concept`, tool `maak_concept_werkorder`, geen migratie): `ctx.createWorkOrder` = `workorders.createReceived` (status `open`, niet ingepland, geen uitvoerder) + `stock.onWorkOrderChange` (reservering); klant en werkadres komen uit de klantkaart, materiaal alleen met een bestaande artikelcode, `internalNote` meldt de herkomst; onduidelijk = `terugvragen`. **Elke MCP-schrijftool houdt dit patroon: alleen wat in de app zichtbaar en corrigeerbaar is.**
  Uren en materiaal boeken (scope `werkregistratie.boeken`, tools `boek_uren` en `boek_materiaal`, geen migratie): `workLogStore.addHours/addMaterial` met `actor` = `forUser` = de gebruiker zelf (nooit een collega), werkorder op nummer via `mcpLookups.workOrderByNumber`; afgeronde werkorder alleen met recht `planning`, gelijke boeking binnen 10 minuten vraagt terug (`ookAlsHetDubbelLijkt`), materiaal alleen met een bestaande artikelcode en alleen positief (retour in de app); voorraad volgt via de bestaande hook, audit `uren_geboekt`/`materiaal_geboekt` met `via: 'ai-koppeling'`.
  Rapporten als Excel (scope `rapporten.excel`, tool `maak_rapport_excel`, geen migratie): soorten `urenstaat` (`workLogStore.period`, met `planning` iedereen anders alleen eigen regels, max. 400 dagen), `openstaande_facturen` (`mcpLookups.openInvoiceRows`, recht `facturen`) en `voorraadlijst` (recht `voorraad`); eigen xlsx-schrijver `mcp/xlsx-writer.js` (zip met zlib, formule-achtige tekst krijgt een apostrof); het bestand wacht 15 min in het geheugen (`mcp/mcp-downloads.js`, per gebruiker + omgeving, 10 stuks, 50 MB) en wordt opgehaald via `GET /app/api/mcp-download/<token>` achter de sessie (andere gebruiker/omgeving 404). **Een nieuw MCP-rapport = een soort in `REPORT_RIGHTS` met zijn recht en bladen via `buildWorkbook`; nooit CSV, nooit een link die zonder inlog werkt.**
  Plan uit een tekening (scope `plannen.concept`, tools `plan_maken` en `plan_details`, geen migratie, recht `plannen`): een afbeelding kan niet door MCP, dus de AI-app leest de tekening zelf en geeft vlakken (`lawn|bed|hedge|planter|wet|dry`) met hoekpunten in meters door; `beregening/plan-builder.js` controleert dat (grenzen in `LIMITS`), laadt de DOM-vrije plannerkern (`geometry/sprinklerlib/catalog/planner/hydraulics/bom/concept`) in een eigen vm-sandbox per bouw met het assortiment, de prijzen (`catalogOf` uit `registerShopRoutes`) en de eigen sproeierbibliotheek van de omgeving, plaatst de sproeiers (`Planner.bestPlace/autoPlace`), deelt zones in en rekent de stuklijst: deterministisch, geen AI-kosten, de berekening draait in een werkthread (`plan-runner.js`, 20 s limiet; gazons samen max. 5000 m²). Zonder druk en debiet vraagt `plan_maken` terug (`ookMetAannames` om door te gaan; aannames staan in het verslag). Bewaard via `store.savePlan` als concept van de gebruiker (bijsturen = opnieuw aanroepen met `planId`, alleen eigen plannen of met `plannen.alle`); verslag met `aandachtspunten` (ook als het assortiment geen sproeiers heeft). Limiet 10 plannen per uur, audit `plan_via_ai`. **Een nieuwe plannerberekening via MCP gebruikt `plan-builder.js`, nooit een eigen kopie van de rekenkern.**
  Plan omzetten (tool `plan_omzetten`, scope `plannen.concept` + `offertes.concept` of `werkorders.concept`, geen migratie): `plan-builder.js` `quoteLinesFromPlan` (zelfde sandbox, `QuoteCore.fromPlan`, kapotte vlakken overgeslagen; draait ook in de werkthread, `ctx.planLines`). Offerte via `ctx.createDraft` (alleen concept; `planId` alleen als het plan `goedgekeurd` is, anders los + `let_op_plan`), werkorder via `ctx.createWorkOrder` (stappen uit arbeidsregels, materiaal alleen met een bestaande artikelcode zonder subartikelen, de rest in `nietOpDeWerkorder`). Zonder klant `terugvragen` (`ookMetOpenPunten` om door te gaan). Audit `offerte_concept_via_ai`/`werkorder_concept_via_ai` met `via: 'plan'`.
  Leesfuncties (`mcp/mcp-lookups.js`, geen migratie): `klant_details`, `prijs_voor_klant` (`webOrders.priceCart` met de klantgroep; scope is een lijst, alle nodig), `status_opvragen` (per soort het recht van de module, `DOCUMENT_RIGHTS`) en `openstaande_debiteuren` (scope `facturen.lezen`). Een leestool geeft geen interne velden (`note`, `internalNote`, kostprijs) en toont per onderdeel alleen wat de rol mag.
- **Bewaking en meldingen** (1.16, migratie 72 `monitor_incidents`, `platform/monitoring.js` + `monitoring-notify.js` + `monitoring-checks.js` + `monitoring-routes.js`, Beheer > Systeem > Bewaking in `beheer/bewaking.js`): `createMonitor` bewaart incidenten (hoogstens één open per tenant + controle, unieke index) en verstuurt melding (mail via `mailerFor`, webhook en heartbeat alleen naar openbare https-adressen via netguard/pinned-fetch) bij openen, herinnering (`reminderHours`), ernst omhoog en herstel; een meldingsfout komt in `notify_error`, nooit als nieuw incident. Instelling `monitoring` (`internal`, `liveOnly`, alleen via `/api/admin/monitoring`; drempels en `heartbeatUrl` alleen met `canUpdate`). Platformcontroles (database, schijf, back-up, update, runtime, serverfouten via `errorCounter` in error-report.js, Drive) staan onder de hoofdtenant met scope `platform`; tenantcontroles (mail, Mollie, Visma, webshop, AI) per omgeving. `main` roept elke 5 minuten `app.locals.monitorRun` aan (niet tijdens onderhoudsmodus, eerste 2 minuten na de start overgeslagen). Dure externe controles (mail verify, Mollie) hoogstens 1× per uur. **Een nieuwe koppeling krijgt een controle in `createMonitoringChecks` (of meldt direct met `monitor.report(tenantId, sleutel, { ok, severity, message })`); meldingen bevatten nooit geheimen (`redact`).** Heartbeat: na elke ronde een GET op `heartbeatUrl`, `/fail` erachter bij een open platformfout.
- **Verkleinde frontend in de release-image** (geen migratie, `hub/backend/tools/minify-frontend.js`, test `test/minify-frontend.test.js`): de aparte Docker-bouwstap `frontend-build` verkleint alle eigen `.js`/`.css` van `frontend/` met esbuild (devDependency; een native binary, **alleen in de bouwstap**: de regel *geen native npm-modules* geldt voor het runtime-image, dat esbuild niet bevat). `vendor/` en `.min.`-bestanden blijven gelijk; namen en `?v=`-adressen blijven gelijk. Tests en lokaal draaien gebruiken de leesbare bron. De backend wordt niet verkleind.
- Health: `GET /api/health` (versie uit `package.json`).

## Checklist voor elke nieuwe feature (zonder dat Daniël erom vraagt)

Database-, navigatie- en beveiligingsregels (PR #45, #46, #47) gelden
standaard voor alle nieuwe code. Controleer ze zelf vóór de PR en noem in
de PR-beschrijving kort hoe eraan voldaan is.

**Documentatie**: `README.md` (root) bijwerken als de PR features, modules, instellingen, installatie of het
reviewproces wijzigt; een fragment `changes/<naam>.md` (notes voor CHANGELOG en Nieuws) bij elke wijziging in
`hub/`.

**Queries** (elke query is een rondgang naar de database):
- Geen `SELECT *`/`t.*`: alleen de kolommen die nodig zijn; grote kolommen
  (`data`, beelden, blobs) niet in overzichten, gebruik `jsonDigest`.
- Geen query per regel (N+1): één query met `IN (...)`/JOIN of een map vooraf.
- Een paar rijen ophalen (winkelwagen, één artikel)? Dan geen `LEFT JOIN (SELECT … GROUP BY)` over
  de hele omgeving, maar per rij via de index (bijv. `(SELECT SUM(r.qty) FROM stock_reservations r
  WHERE r.tenant_id = i.tenant_id AND r.item_id = i.id)`); de groepering past bij hele lijsten.
- Een nieuwe `WHERE`/`ORDER BY` op een groeiende tabel krijgt een index met
  `tenant_id` vooraan (migratie in `PG_MIGRATIONS`).
- Gebruiker/tenant per verzoek niet opnieuw opvragen (`req.user`,
  `withRequestCache`). Breid `test/queries.test.js` uit voor nieuwe routes.

**Uitlijning van schermen** (wens Daniël 2026-11-11, "dit moet de standaard zijn"): elke PR die een scherm raakt levert nette
uitlijning op: één raster, kaarten in een rij even hoog zonder lege gaten, formuliervelden op één lijn met het label boven het
veld en een korte hulptekst. Gebruik de gedeelde klassen in `frontend/shared/layout.css` (`.form-grid` met `.full`/`.span-2`/`.cols-4`,
`.card-grid` + `.card`, `.form-actions`), geen eigen marges per scherm. Controleer vóór de PR de uitlijning op 1440 en 375 px
(besluit Daniël 2026-11-11: geen schermafbeeldingen meer in de PR of de projectbestanden, dat kost te veel tokens; de uitlijning moet
wel logisch kloppen, controleer ze met de DOM/CSS of een gerichte meting in plaats van met beelden).

**Navigatie en laden** (frontend):
- Links naar een item direct (`?id=…`), nooit via een overzicht; terugknop
  via `origin()` uit `shared/common.js`.
- `api/me`/`api/config` alleen via `getJson` (één verzoek per pagina);
  onafhankelijke verzoeken parallel (`Promise.all`), het item zelf al
  ophalen terwijl de login-check loopt. Na terugkeer verversen met `onReturn()`.
- Scripts/CSS met `?v=<versie>`; zware bibliotheken pas laden bij gebruik
  (zoals `excel()`). Geen bevestigingsvraag als er niets verloren gaat.

**Beveiliging** (ASVS L2 + AVG):
- Tenant-isolatie: elke query filtert op `tenant_id = req.tenantId`
  (gebruikersbeheer via `homeOf`/`usersTenantOf`); id's uit de URL altijd
  samen met de tenant opzoeken, nooit alleen op id.
- Rechten op de server met `requireRight(recht)` (rechten in
  `shared/roles.js`, `Roles.can`); de frontend verbergt alleen. Klant ziet
  alleen eigen gegevens (`customer_id`), nooit uren/notities/interne velden.
- Limieten per bezoeker via `clientKey(req)` (auth.js: IPv4-adres of
  IPv6-/64, op basis van `remoteIp`/CF-Connecting-IP achter de tunnel; 1.6.5)
  en `createRateLimiter`; elk openbaar of duur endpoint krijgt er één.
  `remoteIp` alleen voor het auditlog/opslaan van het adres.
- Uitgaande verbindingen naar door een tenant ingevulde hosts altijd via
  `netguard.publicAddress` (geen SSRF naar het eigen netwerk).
- Schrijvende `/api`-verzoeken: de `Sec-Fetch-Site`-controle niet omzeilen;
  nieuwe body-routes krijgen een eigen `express.json({ limit })`.
- Uploads: type op inhoud controleren (niet op naam/MIME), grootte begrenzen,
  metadata strippen (`inspectImage` doet JPEG, PNG en WebP), opslaan via
  `vault.sealBytes`. Vaak opgevraagde afbeeldingen via
  `platform/image-cache.js` (wissen bij verwijderen). Openbare links: token alleen
  als SHA-256 opslaan, via een kop (niet in de URL-query) versturen.
- Geheimen als `type: 'secret'` in settings.js, nooit in logs, `audit`-detail
  of frontend. Invoer server-side saneren (`sanitize`), parameters altijd
  via `?`, nooit tekst in SQL plakken.
- Tests voor elke nieuwe route: andere tenant → 404, ontbrekend recht → 403.
- Een nieuwe query op een tabel met `tenant_id` filtert op `tenant_id`; `test/tenant-filter.test.js` faalt anders
  (echte uitzondering: reden in de PR en `node tools/tenant-filter.js --update`).
- Links naar de shop in mails en SEO altijd via `publicBaseUrl` (webadres uit Beheer), nooit uit `req.headers.host`.

## Meldingen van gebruikers
Meldingen (bugs en wensen, code TAK-xxxx) komen niet van de beheerder maar van collega's die functioneel en soms vaag formuleren. Voor het bouwen gelden deze regels:
- **Eerst vertalen, dan bouwen:** zet elke melding om in een technische opdracht en loop de beslisladder af. Een wens is een probleem, geen ontwerp: los het op in de bestaande structuur, niet letterlijk zoals gevraagd.
- **Bestaat het al?** Dan komt dat als reactie op de melding terug (waar en hoe het werkt) en wordt de melding afgewezen met die reden. Er wordt niets gebouwd.
- **Afwijzen of doorzetten:** strijdig met de projectregels (prijsregels, beveiliging, SaaS-hold, Vue, eigen boekhouding/CRM/HR, afhalen promoten) = afwijzen met reden, of voorleggen aan de beheerder. Raakt het een migratie, een kernbestand of een nieuwe module, dan eerst een korte opzet.
- **Klein en gericht:** geen ombouw of refactor naar aanleiding van een melding. Eén melding, of een bundel gerelateerde meldingen, per PR.
- **Bug altijd met test:** eerst een test die de bug laat zien, dan de fix.
- **Visueel:** een nieuw scherm of ander uiterlijk krijgt eerst mockup-opties bij de melding; bouwen na akkoord.
- **Openbare repo:** in PR's, commits en code alleen `Melding: TAK-xxxx`, nooit namen, klantgegevens of screenshots.
- **Hooks:** de harde verboden (geen nieuwe dependency, nooit `releases.js`) blijven door de guard-hooks afgedwongen.

## Beslisladder vóór nieuwe code (tegen overbouwen, besluit Daniël 2026-11-27)
Loop vóór het schrijven van nieuwe code deze trap af en stop bij de eerste trede die het oplost:
1. **Moet het bestaan?** Vraagt de opdracht er echt om? Zo niet: niet bouwen en dat melden.
2. **Bestaat het al in de codebase?** Zoek eerst (kaart in `AGENTS.md`, `map`-verkenner) en hergebruik of breid uit; geen tweede kopie.
3. **Kan de standaardbibliotheek het?** Geen eigen hulpfunctie voor wat al ingebouwd is.
4. **Kan het platform of de browser het native?** (database, HTML/CSS, Web API's) Geen script voor wat CSS of de database kan.
5. **Kan een al geïnstalleerde dependency het?** Gebruik wat er staat.
6. **Pas dan een minimale nieuwe wijziging**, zo klein en eenvoudig mogelijk. Geen nieuwe dependency zonder duidelijke reden, die in de PR-beschrijving staat.

Eenvoud is geen code golf: namen, commentaar en leesbaarheid blijven volgens de codestijl. Geen speculatieve opties, abstracties of instellingen "voor later".

Een nieuwe dependency in `hub/backend/package.json` geeft een waarschuwing van de vangrail (`.claude/hooks/rules.mjs`, regel `nieuwe-dependency`).

## Codestijl (wens Daniël 2026-10-22, geldt voor alle code)

Daniël leest de code zelf na; hij moet zonder zoeken kunnen zien wat iets is.
`test/codestyle.test.js` (met `tools/codestyle.js`, `npm run codestyle`)
bewaakt de eerste twee regels voor elk eigen `.js`-bestand (backend `src/`,
`test/`, `tools/` en `frontend/`, zonder `vendor/`).

- **Duidelijke namen.** Variabelen, parameters en functies zeggen wat erin
  zit of wat ze doen: `row`, `workOrder`, `tenantId`, `formatPrice`, niet
  `r`, `wo`, `t`, `fmt`. Geen namen van één letter, behalve `i`/`j` als
  teller, `x`/`y` als coördinaat, `_` voor een ongebruikte parameter en `$`
  als querySelector-hulp. Ook geen cryptische afkortingen (`q`, `tx`, `el`,
  `cb`, `tmp`, `str`); gangbare termen mogen (`req`/`res` in Express, `id`,
  `url`, `db`, `pdf`). Sorteerfuncties: `(left, right) =>`. Fouten:
  `catch (error)`. Namespaces/modules (`App`, `Catalog`, `Core`, `Roles`)
  blijven zoals ze zijn.
- **Elke functie een commentaarblok** (`/** ... */`, in het Nederlands) direct
  erboven: wat de functie doet (één of twee zinnen), per parameter
  `@param {type} naam uitleg` en `@returns {type} uitleg` als er iets
  terugkomt. Geldt voor function-declaraties, `const naam = (…) => …`,
  methoden en functies in een toegewezen/teruggegeven object; losse
  callbacks als argument (`.map((row) => …)`, `addEventListener`) en korte
  functies in een object op één regel niet.
  Een bestand begint met een kort kopcommentaar: wat erin staat.
- **Mappenstructuur**: één map per module onder `frontend/`, gedeelde code in
  `frontend/shared/`. Backend per onderwerp onder `backend/src/`: `database/`,
  `beveiliging/`, `platform/` (store, instellingen, rollen, mail, nieuws),
  `beregening/`, `verkoop/`, `webshop/`, `uitvoering/`, `artikelen/`,
  `paginas/` (HTML die de server vult); in de root van `src/` alleen de
  opdrachten `server.js`, `backup.js` en `paths.js`
  (`FRONTEND_DIR`, `PAGES_DIR`: nooit zelf `'..'` tellen naar de frontend).
  Bestandsnamen in kebab-case (`invoice-pdf.js`). Een nieuw backendbestand
  hoort in de map van zijn onderwerp; een nieuw onderwerp krijgt een eigen map.
  Geen losse bestanden (screenshots, exports) in de root van de repo; die
  horen in de projectbestanden.
- `tools/codestyle-baseline.json` somt de bestanden op die nog niet zijn
  opgeschoond; die lijst wordt alleen korter. Een nieuw bestand moet meteen
  voldoen. Raak je een bestand uit de lijst flink aan, schoon het dan op en
  haal het eraf.
- Opschonen verandert nooit het gedrag: alleen namen en commentaar.
- Tests: gedeelde hulpcode in `backend/test/helpers/` (`http-client.js`:
  `createClient`, `listen(app)` → `{ server, base }`, `createLogin(base,
  { password })` → `as(username, org)`; `png.js`). Geen eigen kopie van
  een testclient of serverstart in een testbestand. Alle tests voldoen
  sinds 0.68.4 aan de codestijl.

## Typecontrole (stapsgewijs, besluit Daniël 2026-11-29)

Geen herschrijving: `// @ts-check` + JSDoc in de gewone JavaScript, `tsc --noEmit` als controle (`typescript` en `@types/*` alleen devDependency, geen bouwstap). `tsconfig.json` is bewust niet strikt (`noImplicitAny` uit); `checkJs` staat uit, een bestand doet mee met `// @ts-check` direct onder het kopcommentaar (staat er alleen een JSDoc-blok van de eerste functie boven, dan bovenaan het bestand).
- **Nieuw backendbestand = meteen `// @ts-check` en zonder typefouten.** `tools/typecheck-baseline.json` somt de bestanden op die nog niet meedoen; die lijst wordt alleen korter. Raak je zo'n bestand flink aan, zet het dan op de pragma, los de fouten op en haal het uit de lijst. `test/typecheck.test.js` (in `npm test`, dus ook in CI zonder aparte workflowstap) bewaakt de pragma, `tsc` en het datamodel; lokaal `npm run typecheck`.
- **Datamodel**: `src/database/row-types.js` wordt gegenereerd uit het schema (`npm run row-types`, `tools/generate-row-types.js`; nooit met de hand wijzigen, na elke migratie opnieuw draaien). Per tabel een `@typedef` zoals de app de rij leest (BIGINT/NUMERIC = number, tijdstip/jsonb = tekst, boolean = 1/0). Gebruik `@param {Partial<import("../database/row-types").StockItemsRow>} row` (met `&` voor extra kolommen uit een JOIN), zodat een verkeerde kolomnaam een fout geeft.
- **Uitkomsten die een fout kunnen zijn** typ je als één object met optionele velden (`{ value?: X, error?: string, field?: string }`), niet als vereniging van twee vormen: de code leest `result.error` vóór `result.value`.
- **Express-verzoek**: `src/express-types.d.ts` voegt `req.tenantId`, `req.user` e.d. toe; zet je in server.js een nieuw veld op `req`, voeg het daar ook toe. Een middleware in JSDoc is `import("express").RequestHandler`, niet `Function`.
- Volgorde van de uitrol: datamodel en kernopslag (klaar) → API-routes (klaar) → de rest; de lijst in de baseline bepaalt wat nog moet (nu vooral `server.js`, `store.js` en de `storefront-*`-bestanden, waarvan de browserscripts DOM-typen nodig hebben).

## Harde regels

- **Structuurcheck** (Daniël 2026-11-29): draai `/structuurcheck` bij elke grote mijlpaal (bijv. een release met migraties, een nieuwe module of vóór go-live), en kaart structurele verbeteringen (typecontrole, architectuur, tests, beheer) zelf aan als het project groeit.
- **Alle URL's in de frontend relatief** (`css/app.css`, nooit `/css/...`),
  zodat de app ook onder een padprefix achter een reverse proxy werkt. Geen CDN's:
  vendor-bestanden lokaal in `frontend/<module>/vendor/` (test controleert dit voor alle pagina's).
- Frontend gebruikt gewone `<script>`-tags (geen ES-modules), zodat
  `index.html` ook via `file://` werkt.
- Geen native npm-modules (multi-arch: aarch64 + amd64, image wordt op de host gebouwd).
- UI-teksten, commentaar, changelog en docs in het **Nederlands**.
- Exports: **Excel (.xlsx), geen CSV**, tenzij expliciet anders gevraagd.
- Geen modelnamen/-ID's in commits, PR's, code of docs.
- **Webshop nog niet live**: niet laten indexeren (geen webadres in Beheer > Webshop > Betalen, geen vrijgave van robots/sitemap) tot Daniël go-live meldt; de vindbaarheidsfuncties (zie *Vindbaarheid*) blijven wel bestaan. Geen verborgen tekst voor bots (cloaking).
- **AI-sleutels**: elke tenant gebruikt een eigen AI-sleutel; nooit het Claude-abonnement of een setup-token voor AI-functies in de app (de Claude-reviews in CI zijn de enige uitzondering).
- Prijzen in `frontend/beregening/js/catalog.js` zijn indicatieve placeholders.
- **Geen `SELECT *` of `t.*`** in de backend; `test/queries.test.js` controleert dat.
- **Nooit `pkill -f`** in de cloud-sandbox; stop een testserver met
  `kill $(lsof -ti tcp:3300)`.

## Lokaal draaien en testen

```sh
cd hub/backend && npm install
DATABASE_URL=postgres://… DATA_DIR=/tmp/bp PORT=3300 node src/server.js   # http://localhost:3300/app/ -> eerste beheerder aanmaken
TEST_DATABASE_URL=postgres://… npm test                                   # node --test tegen PostgreSQL
```

Docker is niet beschikbaar in de cloud-sandbox; CI (`ci.yml`) bouwt en
smoketest de image voor amd64 en arm64. Playwright/Chromium staat klaar
(`$(npm root -g)/playwright`, browsers in `/opt/pw-browsers`).

## Graphify (code-graph voor threads, besluit Daniël 2026-12-11)
Uitzondering op "geen tools van derden": Graphify (`graphifyy`, vaste versie in `.claude/hooks/graphify-start.sh`) bouwt een kennisgraaf van de code. Het draait alleen als hulpmiddel in de sessie (SessionStart-hook, ~25 s, geen model, geen sleutel; de installatie haalt uv en graphifyy van PyPI, op vaste versie, zonder hashcontrole; de hook slaat CI (`GITHUB_ACTIONS`) over); het zit niet in het image of de app.
- `graphify def NAAM`, `graphify callers NAAM`, `graphify importers BESTAND`, `graphify outline BESTAND`, `graphify query "vraag"` geven file:line zonder brede greps. Een `graph-miss` of leeg antwoord: val terug op `rg`.
- `graphify-out/` staat in `.gitignore` en wordt nooit gecommit (9,7 MB per versie, bouwt in ~12 s opnieuw). Na grote wijzigingen: `graphify update .`.
- **Sturing**: `.claude/hooks/graphify-guard.sh` (PreToolUse op Bash|Grep en Read|Glob, plus SessionStart `compact`) geeft bij een zoekopdracht een hint met de graph-treffers (`graphify hook-guard`). Alleen een hint, blokkeert nooit en draait naast `guard.mjs` (daar wint een deny); stil zonder graph of in CI. Test: `.claude/hooks/graphify-guard.test.mjs`. Geen `graphify claude install` (die schrijft een absoluut pad en eigen CLAUDE.md-sectie).
- **Docs**: `.md` staat structureel (zonder model) in de graph; `graphify section "<kopje>"` print één sectie i.p.v. het hele bestand (werkt alleen op echte kopjes `#`, niet op vette opsommingspunten). Betaalde extractie (`graphify extract`) alleen na Daniëls OK.
- **Meting** (2026-12-11, `graphify/meting-2026-12-11.xlsx` in de projectbestanden): ≈95% minder contextuitvoer over 7 representatieve zoektaken; `importers` is een gelijkspel.
