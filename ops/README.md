# Ops: the stack (Laravel + Vue behind nginx)

This folder holds the Docker setup and the server work for AquaTech Hub: a Laravel API and shop pages (`backend/`)
and a Vue SPA (`frontend/`), behind nginx.

**Status: live since 2026-12-14** on apps01 (stack `hub-prod`, `/opt/aquatech-hub/hub-prod`). The old Node app
(`hub/`) is gone from the repository and, after servertaak 034 (`0013-oude-app-verwijderen.sh`), from the server
(Melding: TAK-0201). Updates, backups, restores and disk space run through the servertaken in `ops/servertaken/`.

## Layout

```
tunnel ── hub-edge (:8080, alias hub-web) ── web (nginx) ─┬─ app (PHP-FPM :9000) ── PostgreSQL, schema `hub`
                                                          ├─ ssr (Inertia SSR for the shop pages)
                                                          └─ queue, scheduler ────┘
app, queue, scheduler ── uitgang (nginx, TLS pass-through) ── internet: only the hosts in egress.conf
```

| Service | Image | Job |
|---|---|---|
| `hub-edge` | `ghcr.io/danieldh00/aquatech-web` | small nginx in front of `web` that an update never restarts (ADR 0155) and that chooses between the two sets (ADR 0190) |
| `web` | `ghcr.io/danieldh00/aquatech-web` | nginx: serves the SPA and shop assets, hands everything else to Laravel |
| `app` | `ghcr.io/danieldh00/aquatech-app` | Laravel on PHP-FPM 8.5 |
| `ssr` | same image as `app` | Node SSR server for the Vue shop pages (`hub-ssr-<set>:13714`) |
| `queue` | same image | two `php artisan queue:work` workers: `database` (mail, short jobs) and `database_long` (Drive, AI, Visma; TAK-0190); the only one that sends mail |
| `scheduler` | same image | `php artisan schedule:work` |
| `uitgang` | image of `web` | the only way to the internet: passes TLS to the hosts in `docker/web/egress.conf` (ADR 0059) |
| `migrate` | same image | runs the migrations once at every start and stops |
| `db` | `postgres:17` | only with `DB_MODE=eigen` (local, CI, separate test stack) |

### Routing (nginx)

One address for everything; `docker/web/nginx.conf` decides per path:

| Path | Goes to |
|---|---|
| `/api/…`, `/health` and `/health/logs` (health API, handed to `/api/health…`), `/sanctum/csrf-cookie`, `/up`, `/app/mcp`, `/app/oauth/…`, public app API addresses | Laravel |
| `/app/spa-assets/…`, `/app/fonts/…`, `/app/huisstijl.css`, `/app/app-shell.css`, `/app/beregening/…` | files from the SPA build |
| every other address under `/app/` | `index.html` of the SPA (an unknown screen opens the start page); `/app/api/…` is 404 |
| shop pages and forms on `/` | Laravel (own locations, ADR 0154; forms via `@shop_form`) |
| every other address on `/` | Laravel `@shop_fallback`: 404 page, redirects, `/sw.js` (TAK-0183) |

- SPA responses get the security headers (CSP, nosniff, `Referrer-Policy: same-origin`: Sanctum recognises an API
  call of the SPA only by Referer or Origin). Files with a hash in their name are cached for a year (`immutable`),
  fonts 30 days, the two fixed css files 5 minutes, `index.html` never.
- The SPA must be built with base `/app/` and assets in `spa-assets/`; the web image build stops otherwise.

### The edge (`hub-edge`, ADR 0155)

The tunnel points to `hub-edge` (alias `hub-web`, :8080), not straight to `web`. When `web` is briefly away the visitor
gets a maintenance page with status 503 (`Retry-After`, `noindex`, not cached) and API calls the same 503 as JSON,
instead of Cloudflare's 502. Config: `docker/edge/switch.conf` (compose `configs`; `nginx.conf` there is only for an edge from before ADR 0190).

### An update without interruption (ADR 0190)

`app`, `ssr` and `web` exist in two sets, `a` and `b` (`HUB_SLOT`). An update (0002 with `servertaken/switch-lib.sh`) runs the
migrations, starts the new set next to the running one, asks it for pages, and only then sends the visitors there: `hub-edge`
looks for the file `<stack>/edge/b` at every request, so the switch is one file and needs no restart. The old set finishes
its requests and goes. `uitgang`, `hub-edge` and `tunnel` are also replaced start-first, when they change. A version that does
not work is removed and nobody saw it. Test with real containers and constant visitors: `ops/switch-test.sh <app-image>
<web-image>` (part of the smoke test). Both versions share the database for about a minute, so a migration must work with the
previous version. PostgreSQL itself is the one part that cannot be replaced without a short interruption.

### Database

Production uses the PostgreSQL container `aquatech-postgres` (compose project `/opt/apps/aquatech`, which also keeps
the tunnel `aquatech-cloudflared`, the daily encrypted backup `aquatech-pg-backup.timer` and WAL archiving). Laravel
has its own schema `hub` (`DB_SCHEMA`); the old app's schema `aquatech` is dropped by 0014 after a verified final dump.
Two roles (`docker/db/10-roles.sh`):

| Role | May | Used by |
|---|---|---|
| `app_migrate` | owner of schema `hub`, migrations (DDL) | only `migrate` |
| `app` | read and write rows in `hub` (no DDL) | `app`, `queue`, `scheduler` |

The `migrate` service refuses to run when Laravel is not on the schema from `DB_SCHEMA`, so nothing ever lands in
`public` or in schema `aquatech`. Two modes, chosen with `DB_MODE` in the stack's `.env`:

| `DB_MODE` | Compose files | When |
|---|---|---|
| `eigen` | `compose.yaml` + `compose.db.yaml` | local, CI smoke test, separate test stack: own `postgres:17`, roles and schema at the first start |
| `bestaand` | `compose.yaml` + `compose.naast-oud.yaml` | production: the existing PostgreSQL (`DB_HOST`, `DB_NETWORK`) and the tunnel network (`OLD_APP_NETWORK`, name kept for existing hosts) |

With `INGRESS=cloudflared` in `.env` (only with `DB_MODE=eigen`, a stand-alone stack on a VPS) `compose.tunnel.yaml` is added: a `tunnel` container that brings visitors in, token in `secrets/tunnel_token` (ADR 0164, `docs/vps-develop.md`).

No ports are opened on the host. In a shared Docker network every service name is also an alias: the stack is called
`hub-test`/`hub-prod` and never uses the names `aquatech` or `postgres`.

## Build and smoke test locally

From the repository root (needs Docker):

```sh
docker build -f ops/docker/app/Dockerfile -t aquatech-app:lokaal .
docker build -f ops/docker/web/Dockerfile -t aquatech-web:lokaal .
ops/smoke-test.sh aquatech-app:lokaal aquatech-web:lokaal
```

The smoke test starts the whole stack with throwaway secrets and its own database and checks: `/up` and
`/api/status` through nginx and PHP-FPM; that every `/app/` path gives the SPA and `/app/api/…` is 404; that nginx
proxies nowhere but Laravel; that shop pages and forms are answered by Laravel; the security and cache headers; the
database roles and that every table is in schema `hub`; and `Strict-Transport-Security` on the shop, SPA, planner, PWA and API answers over https. Then it cleans up.

Servertaken tests (no Docker needed, faked `docker`, `git`, `systemctl`):

```sh
for t in ops/servertaken/tests/*.test.sh; do bash "$t" </dev/null; done
```

## Servertaken

Server work is never a loose command. Every action is a numbered, idempotent script in `servertaken/`, run from a
fixed commit SHA through a numbered task of the fixed command on the Proxmox host (`deploy/apps01/pve/servertaken.sh`).

| Script | Goal |
|---|---|
| `0001-stack-aanmaken.sh <stack> <sha>` | folders, repo at the commit, secrets and `.env`. Asks nothing; refuses without the required environment variables. Run again with a new SHA it only moves the repo (compose, servertaken) to that commit. |
| `0002-stack-bijwerken.sh <stack> [--force\|--controleren]` | pull the newest images of the channel (app and web must come from the same commit, otherwise nothing changes; TAK-0336), migrate, start the new version next to the running one and switch the visitors when it works (ADR 0190); on failure the running version simply stays. Below 500 MB free memory it waits for the next round. Every stack with backups (`DB_MODE=bestaand`, `hub-prod`, or `BACKUP_HOME` in `.env` as servertaak 0021 sets on the VPS; TAK-0187, TAK-0329): with a new app image first a backup (or the dump of the last hour) and a migration dry run on a throwaway copy (internal network, max 600 s); if that fails the update stops before anything changes and Beheer > Systeem > Updates shows why. `MIGRATION_DRYRUN=off` in `.env` skips only the dry run. A run that is cut off (power, reboot) leaves `.update-bezig` in the stack directory; the next run then starts the stack after all (TAK-0386). Only `queue` and `scheduler` are away for a moment; how long the site did not answer is measured through the edge and goes to `update/status/stilstand.json` (TAK-0539, TAK-0624). |
| `0004-overstap.sh hub-prod [--terugval]` | the cutover of 2026-12-14 (ADR 0095, `docs/omzetting/cutover.md`). Refuses to run once 0013 removed the old app. |
| `0005-back-ups-zichtbaar.sh hub-prod\|<stack with DB_MODE=eigen> [--installeren]` | server backups visible in the app (ADR 0114): mirrors (hard links) the encrypted dumps of `pg-backup.sh` to `/opt/aquatech-hub/hub-prod/backups`, mounted read-only as `/backups`. |
| `0006-updaten-vanuit-de-app.sh hub-prod\|hub-test [--installeren\|--aanvraag\|--timer]` | updating from the app (ADR 0147): `update/status/` (host writes) and `update/request/` (app writes); path unit for Nu controleren / Nu updaten and the quarter-hour timer that respects the switch and the rollout window. Check: Beheer > Systeem > Updates. |
| `0007-hersteltest-back-up.sh hub-prod [--installeren]` | weekly restore test of the backup (TAK-0059): newest `hub-*.dump.enc` into a throwaway postgres without network, compare with production, throwaway app, result in `backups/hersteltest.json`. Sunday 03:30. |
| `0008-schijfgebruik.sh <stack> [--opruimen\|--installeren]` | disk usage (Docker, `/opt/aquatech-hub`, backups, WAL, pgdata, logs) to `backups/schijf.json`; daily timer 06:15; `--opruimen` removes only unused hub images and journal above 200M. |
| `0009-back-ups-beheren.sh hub-prod\|<stack with DB_MODE=eigen> [--installeren\|--aanvraag\|--timer\|--diagnose\|--noodherstel <file>\|--noodherstel-wal <folder>]` | backup schedule, Nu back-up maken, full and per-record restore from the app (ADR 0156); skips a backup and refuses a restore when the disk would fill up (TAK-0186, TAK-0386); `--timer` also hands the WAL status of a shared database server to Bewaking; `--noodherstel` restores a dump on a rebuilt server; `--noodherstel-wal` (only `DB_MODE=eigen`, TAK-0329) restores the newest base backup plus all WAL from a folder with the Drive copies, up to the last archived segment, and keeps the previous data in a volume `<volume>_voor_herstel_<stamp>` (`docs/noodherstel-nieuwe-stack.md`). |
| `0010-schijfruimte-vrijmaken.sh hub-prod\|<stack with DB_MODE=eigen> [--uitvoeren\|--installeren]` | free disk space with fixed retention (TAK-0186), target at least 30% free; never touches the master key, secrets, pgdata or the newest backup chains. Without option a dry run; daily timer 05:45. With `KEEP_HUB_DUMPS` below 3 (the VPS: 1) a dump only goes when the app reported it on Google Drive; without that the newest 3 stay (TAK-0335). |
| `0011-github-toegang.sh [--wizard\|--installeren\|--vervangen\|--status]` | read-only tokens for the private repository (ADR 0159) on every machine that fetches from GitHub: Proxmox host, apps01, the VPS and the restore-test VM. First step there once the repository is private; not needed while it is public. |
| `0012-runner-vm.sh [--wizard\|--aanmaken\|--opruimen\|--status]` | CI runner VM on the Proxmox host (ADR 0159), label `aquatech`. |
| `0013-oude-app-verwijderen.sh hub-prod` | removes the old app after a final backup of the whole database (TAK-0201, servertaak 034): its update and restore-test units and the `hub-proef` units off, `compose.zonder-oude-app.yml` in its compose project (the tunnel no longer waits for it), container and images removed, `app_migrate` loses its read right on schema `aquatech`, the copy of the old master key leaves the stack. Keeps the database, backups, WAL, the tunnel and the old data folder. |
| `0014-oud-schema-verwijderen.sh hub-prod` | drops the old app's schema `aquatech` (TAK-0205, host task 035): needs 0013 done; refuses when an object outside the schema depends on it or an old role is connected; installs the `pg-backup.sh` that skips a missing schema; a final encrypted dump to `<old dir>/backups/oud-schema/` (+ `.hmac`, outside every clean-up), verified (HMAC, decrypt, every table in it) before `DROP SCHEMA aquatech CASCADE` in one transaction; the old login roles `aquatech_runtime`/`aquatech_app` lose login and are dropped when they own nothing. Restore steps in the script header. |
| `0015-vps-voorbereiden.sh [--controleren]` | prepares a bare Debian/Ubuntu VPS for a stand-alone stack (ADR 0164, `docs/vps-develop.md`): Docker, git, cosign, ufw (SSH only), unattended-upgrades, swap, quarter-hour update timer for `hub-test`. Refuses to run on apps01. Run by the fixed command of the VPS (`deploy/vps/servertaken.sh`). |
| `0016-productiekopie-maken.sh hub-prod [--verzenden <user@host>]` | on apps01: a one-off encrypted copy of schema `hub` (read-only `pg_dump`, NEW random passphrase in a `.sleutel` file, never the master key) for a develop stack; `--verzenden` scp's both files to `~/hub-kopie/` (home of that user) on the VPS (ADR 0164). |
| `0017-productiekopie-terugzetten.sh hub-test <dump> <sleutel>` | on the VPS, only hub-test with `DB_MODE=eigen`: sets `EGRESS=dicht` (empty allowlist, `compose.uitgang-dicht.yaml`, which also switches the copied mail settings off), the log mailer and `MAIL_SETTINGS_WIN=false` first, replaces schema `hub` with the copy, deletes every Laravel-encrypted setting (kept with `--geheimen-houden`), and always sessions, shop sessions, tokens, OAuth grants, the health and back-up pull API tokens, jobs, cache and push subscriptions, then runs 0002 and deletes the copy from disk (TAK-0330). |
| `0019-productiebestanden-maken.sh hub-prod` | on apps01: encrypts the production `app_key` and the `storage` volume (uploads; not framework/logs, mounted read-only) into `hub-kopie-<stamp>.bestanden.enc`, same passphrase as the 0016 copy (ADR 0164). |
| `0020-productiebestanden-terugzetten.sh hub-test <bestanden.enc> <sleutel>` | on the VPS, only hub-test after 0017: installs the production app_key (old one kept as `app_key.oud`), replaces the uploads (without copied API token hashes), runs 0002 and deletes the archive and its key from disk. Makes 2FA and photos work 1-to-1; egress stays closed. |
| `0021-wal-archief-vps.sh <stack> [--sleutel-zetten\|--sleutel-overnemen <stack>\|--installeren\|--timer\|--diagnose]` | backups on a stack with its own database, the VPS (ADR 0165): master key from the vault (stdin, once; an app key is refused), or taken over from another stack on the same server with new backups (`--sleutel-overnemen`, TAK-0663), `BACKUP_HOME`/`BACKUP_CHAIN=off`/`KEEP_HUB_DUMPS=1` in `.env`, WAL archiving into `<stack>/wal-spool` (one database restart), nightly dump (`hub-pg-dump.timer` 01:30, `pg-backup.sh`), every 5 minutes WAL encrypted into `backups/wal` and the newest full backup linked into `backups/base` for the Drive copy; local copies go only once on Drive and a day old. Also runs 0005, 0008, 0009 and 0010 `--installeren`. Status `update/status/wal.json` (Bewaking `wal-archief`). |
| `0022-hersteltest-proxmox.sh [--instellen <https://host>\|--sleutel-zetten\|--app-sleutel-zetten\|--installeren\|--nu\|--diagnose]` | on a Docker VM on the home Proxmox, not on a server (ADR 0165): pulls the newest dump and the newest base backup + WAL through the pull API (token from Beheer > Systeem > Back-ups > Hersteltest), checks the HMAC, restores the dump and runs the migrations of the image production runs (the build from the pull API, else `master`; only with a valid cosign signature, `IMAGE_SIGNATURE=off` skips that check), replays base + WAL to the end, waits and retries when the API answers 429 (TAK-0329), all on internal networks, and reports both runs to the app. With `--app-sleutel-zetten` (the app key from the vault, once) it also proves that the stored secrets open with that key (TAK-0539). Sunday 05:30. |
| `0023-ontwikkelomgeving.sh hub-prod [--aanzetten\|--uitzetten\|--testdata-opnieuw\|--testdata-weg\|--status]` | apps01 as development environment (ADR 0167): `--aanzetten` sets `IMAGE_CHANNEL=develop` and `TESTDATA=aan` in `.env` and runs 0002 `--force` (0002 then tops up the test data after every healthy update); `--uitzetten` goes back to `master` without test data top-up; `--testdata-opnieuw`/`--testdata-weg` rebuild or remove the test data set (`php artisan testdata:vullen`). Refuses a stack with its own database (the VPS). From the PVE host: `servertaken.sh ontwikkelomgeving aan\|uit\|testdata-opnieuw\|testdata-weg`. |
| `0024-wordpress-shop.sh [--installeren\|--terugzetten [--live]\|--back-up\|--kopie\|--back-up-terugzetten <name>\|--tunnel-token\|--status-token\|--diagnose\|--stoppen]` | on the VPS: the WordPress shop from a Duplicator backup in its own compose project `wpshop` (`ops/wpshop`, ADR 0181): MariaDB, WordPress, nginx, own tunnel. Restores as a closed test copy (password, noindex, no way out) or with `--live` as the real shop; nightly backup 02:50, newest 3 kept, then `--kopie`: an encrypted copy ready for 0029. `/health` for the status monitor. Check: `--diagnose`. Runbook: `docs/vps-wordpress-shop.md`. |
| `0025-livegang-controle.sh <stack>` | is this server ready to go live? One green or red line per point (address, channel, way out, mail, test data, tunnel, containers, server files, WAL archive, base backup, restore test, disk, memory, key fingerprints); read only, exit 1 with a red line (TAK-0539). On the VPS: `aquatech-servertaken controle`. |
| `0026-kopie-bewaren-proxmox.sh [--installeren\|--nu\|--diagnose]` | on the VM of 0022: fetches every new backup of the VPS each hour through the pull API, checks its HMAC and keeps it (dumps 30 days, full backups with WAL 14 days, always the newest three and two) in `/var/lib/aquatech-kopie` or `COPY_DIR`; never overwrites, stops before the disk is full, reports to the app (ADR 0184, TAK-0577). `--installeren` also asks for the app key when 0022 does not have it. |
| `0027-uitgang-kiezen.sh hub-test [--test [address]\|--dicht\|--status]` | on the VPS, only hub-test with `DB_MODE=eigen` and a copy of production: `--test` makes it a test stand (`EGRESS=test`, `compose.uitgang-test.yaml`): Microsoft and the test hosts of other services are reachable, only mail that a person sends with a button leaves, plus automatic mail to only the given address; `--dicht` closes it again; without an option it only shows the state. Restarts the stack through 0002; a failed start puts the old choice back (ADR 0185, TAK-0580). Never part of the open tasks: the owner chooses it. |
| `0028-wordpress-plugins-bijwerken.sh --klein\|--proef\|--groot\|--terug\|--status` | on the VPS: updates WooCommerce in the live WordPress shop of 0024 to 10.3.9 and switches WP File Manager off (`--klein`), or all free plugins (`--groot`) after a trial on a closed copy (`--proef`). Full backup first, then 1 to 3 minutes of maintenance page, and pages, prices, VAT, cart and payment methods compared before and after; on a difference plugins and database go back. Way back later: `--terug`. Runbook: `docs/vps-wordpress-shop.md`. |
| `0029-wordpress-kopie-bewaren.sh [--installeren <https://shop>\|--nu\|--diagnose\|--uitpakken <name> <folder>]` | on the VM of 0022: fetches the encrypted copy of the backups of the WordPress shop every hour, checks it and keeps it (database dumps 30 days, files 14 days, always the newest three) in `/var/lib/aquatech-wpshop-kopie` or `COPY_DIR`; never overwrites, goes on after a broken download, stops before the disk is full, reports to `/health` of the shop (ADR 0189, TAK-0608). `--uitpakken` makes a backup for `0024 --back-up-terugzetten`. |
| `0030-productie-vullen.sh hub-prod` | fills a new production Hub once from the test stand on the same server (articles, suppliers, prices, choices; ADR 0192) and makes the first account. Rows go through a pipe between the two app containers, never to disk. Part of `aquatech-servertaken productie`. |
| `0031-website-overnemen.sh <stack> [--overnemen\|--aanvragen\|--vergelijken]` | takes over aquatechservice.nl from its own containers on the same server (content, images, settings, keys, figures), shows it from the Hub too (`WEBSITE_HOSTS`) and compares every page; `--aanvragen` takes over what visitors asked, each once, only to hub-prod. Visitors notice nothing until the address is switched in Cloudflare. Runbook: `docs/website-overzetten.md` (ADR 0196, TAK-0635). |
| `0032-oude-website-opruimen.sh hub-prod --stoppen\|--verwijderen` | after the switch: removes the old containers (`--stoppen`, the data stays) and at least 30 days later their data (`--verwijderen`, cannot be undone). Never part of the open tasks: the owner chooses it. |
| `0033-artikelen-overnemen.sh hub-prod [--proef\|--overnemen\|--terug] [--vervangen]` | brings articles, suppliers, prices, pictures and stock of a production Hub in use up to date with the test stand, by id (ADR 0200). Without an option a trial that changes nothing (VPS task 019). `--overnemen` makes a back-up and an encrypted copy first, `--terug` puts that copy back. The move is never part of the open tasks: the owner chooses it. Runbook: `docs/vps-develop.md` (TAK-0687). |

`<stack>` is `hub-test` (follows `master`) or `hub-prod` (production). The old test environment `hub-proef` (servertaak 0003, `compose.proef.yaml`) is removed (TAK-0203); its units were switched off by 0013. Two numbers do not exist: 0003 (that test environment, removed) and 0018 (skipped, never used). `deploy/apps01/compose.shop-api.yml` belongs to 0004 and is only kept because 0013 still cleans it up on the server; `deploy/apps01/remove-staging.sh` is the script of host task 016.

Folders on the server:

```
/opt/aquatech-hub/<stack>/
├─ repo/            checkout of this repository at a fixed commit
├─ .env             stack settings (0600), written by 0001 from ops/stack.env.example
├─ images.env       pinned image digests (written by 0002)
├─ images.prev.env  previous digests, for rolling back
└─ secrets/         0700; files 0444: app_key, db_migrate_password, db_app_password,
                    graph_client_secret (may be empty), db_superuser_password (only DB_MODE=eigen)
```

A change in `ops/` reaches the server with `0001` again on the new SHA, then `0002 <stack> --force` (a servertaak
such as 033 or 034 does both).

### Separate test stack with its own database

- [ ] `sudo git clone https://github.com/danieldh00/Aquatech.git /tmp/hub && sudo git -C /tmp/hub checkout <sha>`
- [ ] `sudo APP_URL=https://<host> APP_DOMAIN=<host> DB_MODE=eigen /tmp/hub/ops/servertaken/0001-stack-aanmaken.sh hub-test <sha>`
- [ ] `sudo /opt/aquatech-hub/hub-test/repo/ops/servertaken/0002-stack-bijwerken.sh hub-test`
- [ ] Check: `sudo docker compose -p hub-test ps` shows `app`, `queue`, `scheduler`, `uitgang` and `web` as *healthy*.
