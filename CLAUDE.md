# AquaTech Hub — working memory

> **Live stack = `backend/` (Laravel) + `frontend/` (Vue) + `ops/` (since 2026-12-14). Read `AGENTS.md` and the short `backend/CLAUDE.md`, `frontend/CLAUDE.md`, `ops/CLAUDE.md` first; architecture: `docs/ARCHITECTUUR-NIEUW.md`.** Everything below in this file describes the old app in `hub/` (frozen reference, nothing new is built there) and is only needed when porting behaviour. What still blocks removing `hub/`: `docs/hub-verwijderen-blokkades.md`.

> Short entry point for agents: see `AGENTS.md` (map, commands, core rules). This file is the full working memory; on conflict this file wins. Fixed workflow to save usage (targeted tasks, draft PR until the work is done, run touched tests locally first, small PRs, stop after the merge): section *Zuinig werken* in `AGENTS.md`.

> **Feature docs:** `docs/features/` has one short file per existing feature. Check it before building something, and add or update the file in the same PR as the feature.

> **Decisions and runbooks:** short decision dossiers in `docs/adr/`; key policy, incident runbook, scale limit, PostgreSQL version switch and dependencies in `docs/`. A new decision gets an ADR.

> **Workflow and context:** the general workflow (project-independent, portable to other projects) is in `docs/WERKWIJZE.md`; the AquaTech-specific context (product, price rules, environment) in `docs/AQUATECH-CONTEXT.md`. On conflict this file wins.

> **The old app (`hub/`) is frozen (Daniël 2026-12-14, hard rule).** Nothing new is built in `hub/` anymore: no features, no fixes, also not for meldingen (TAK) or tasks from the hourly runs. All work goes into the new stack (`backend/` Laravel + `frontend/` Vue). `hub/` only changes for the cutover or a fallback, with the owner's explicit OK, until it is removed; the one exception is the server-task list (`hub/backend/src/platform/host-tasks.js` + its test, with `deploy/apps01/pve/servertaken.sh`) and the Node webshop storefront (`hub/backend/src/webshop/storefront*` + its shop tests, Daniël 2026-12-14, until the storefront moves to the new stack). The guard hook enforces this via `docs/omzetting/bevroren.json` (domain "oude app (alles)"). A melding that only exists in the old app: rebuild it in the new stack, or reject it with that reason.

> **Hourly run builds dashboard items itself (Daniël 2026-12-14, hard rule).** Dashboard items (meldingen and tasks) are picked up one at a time, at most one per hour, by the hourly run; no separate threads for them (max 1 thread total). Big approved meldingen go in order TAK-0045, 0040, 0041, 0043, 0042, 0044 (TAK-0034/0035/0036 stay parked), one PR-sized slice per run; the next run continues the same melding until it is done.

## Language policy (Daniël 2026-12-13, token efficiency)

- Work internally in English: reasoning, plans, task lists, tool calls, subagent prompts, thread briefs, handoffs, summaries, memory/notes, code comments, commit messages, runbooks and project knowledge files.
- Reply to Daniël in English, tersely, even when he writes Dutch.
- Client-facing output stays Dutch: app UI text, TAK-melding and dashboard-task comments, emails/Teams messages to clients or colleagues, user-facing script output.
- Never translate proper nouns, product names, paths, UI labels, menu paths (e.g. "Beheer > Koppelingen"), terms like ARTIKELGROEP/SUBARTIKELEN, or quoted error messages.
- Translate an internal Dutch file to English whenever you touch it. Existing Dutch code comments stay until their file is touched; new comments are English (`codestyle` checks presence of the doc block, not its language).

**Product name AquaTech Hub** (folder `hub/`; GHCR image stays `ghcr.io/danieldh00/aquatech`; webshop customers see "AquaTech Shop"; company name in documents stays AquaTech Service). The planner is the module *Beregeningsplanner* (`frontend/beregening/`, storage key `aquatech-beregeningsplanner-v1` stays, otherwise local work is lost). PWA shell cache is named `aquatech-hub-shell-<version>` (old `aquatech-shell-*` is cleaned up; IndexedDB queue and data cache are not renamed, so nothing unsent is lost).
Web app to design garden irrigation (in the line of the DVS Beregnungsplaner).
Grows into a modular ERP-like package: start page = **dashboard**
(`frontend/index.html`, module registry `frontend/dashboard/modules.js`), the
planner is module `frontend/beregening/` (URL `beregening/`). Planned:
planning, stock management. Admins/main admins (`usesSidebar` in
modules.js) get a sidebar on every page (`shared/sidebar.js|.css`,
0.35.0) instead of the tiles; a new module page loads `dashboard/modules.js`
and then `shared/sidebar.js` (a test guards that). A module = folder under `frontend/` with its own
`index.html`; the server serves it generically (relative redirect
`<id>` → `<id>/`, express.static with `redirect: false` because of a path prefix behind a proxy).
House style AquaTech Service (aquatechservice.nl) in `frontend/shared/brand.css`:
navy `#172f5e`, green `#19924f` (buttons), teal `#2cb0c0`, Montserrat (local),
white logo `shared/logo-white.png` on navy. The login page has the logo inline
(data URI), because it is served without access to files.
Runs as a plain web server in Docker (`docker-compose.yml` in the root,
port 3300). **Nothing in the app may depend on Home Assistant** (decision
Daniël 2026-10-18): no ingress, no HA options, no Supervisor detection.

**Address layout**: the webshop is the root `/`; the whole app (dashboard, modules, `/app/api`,
login, public quote/appointment links, `sw.js`/`manifest.json`) lives under `/app/`. `server.js` strips the
prefix (`req.inApp`), so inside the app all paths and relative URLs stay as they were; the shop router
(`webshop/storefront.js`) is on `/`. Old addresses are redirected (`legacyAppRedirect`: modules, `/login`,
`/openbaar/…`, `/admin`, `/winkel/…`); `/api/health` works in both places, other `/api/…` outside `/app` is 404.
Webshop off (default) → `/` redirects to `app/`. Tests: app paths with `/app/…`, shop paths without `/winkel`.

Sister projects: `danieldh00/Hardlooptool` (port 3200), `danieldh00/Lijstjes`
(3100), `danieldh00/Russianlanguageapp` (3000). This app uses **port 3300**.

## Branch model

- **`master`** is the production and GitHub default branch; `release.yml` builds the image
  from it. `feature/beregeningsplanner` is the old start branch and
  is no longer used (may go).
- **Never work directly on `master`.** Every task in its own branch
  `feature/<name>` or `claude/<name>` (the `claude/...` branch assigned by the session counts as such), always fresh from `master`:
  ```sh
  git fetch origin master
  git checkout -B claude/<name> origin/master
  ```
- Workflow per task: change → `npm test` → release-notes file `changes/<name>.md` (if
  `hub/` changed; **no** version bump, no CHANGELOG/releases.js) → update README.md (for features/setup) → `git push -u origin <branch>` → PR to
  `master` → CI green (`ci.yml` + `version.yml`) → **Claude review**
  (`claude-review.yml`: jobs *Claude code review* and *Claude security review*, the
  required checks; resolve comments or answer them with a reason). **CodeRabbit is not used** (decision Daniël 2026-11-11). **Before go-live** Daniël has the code run through a deep scan with CodeRabbit once, manually; we then fix its findings. The Claude reviews run on Daniël's Claude subscription (secret `CLAUDE_CODE_OAUTH_TOKEN`, created with `claude setup-token`), not on API credit; the security review runs via the same `claude-code-action`. **Cost of the Claude review** is bounded: every PR gets a real code and security review (no skip anymore, decision Daniël 2026-11-19: never merge without the Claude code review; a check without a verdict from claude[bot] is red) and a following push is only judged on what is new; the model comes from the repository variables `CLAUDE_REVIEW_MODEL` (first full review) and `CLAUDE_REVIEW_MODEL_PUSH` (lighter review per push). Delete the branch after merging. A next task starts again from
  `origin/master`, not from an old feature branch.
- If `master` is ahead of your branch (another session merged): first
  `git merge origin/master` in your branch, resolve conflicts, and raise the version
  again if needed (must be higher than the one on `master`).
- **Version and release notes are automatic**: a PR does **not** change `version` in
  `hub/backend/package.json`, `CHANGELOG.md` and `frontend/nieuws/releases.js`. Every PR that
  changes `hub/` adds one file `changes/<short-name>.md` (format and example: `changes/README.md`:
  `titel:`, `## Nieuws` with items and optional `[rechten]`, `## Changelog`). After the merge `release.yml` (job *prepare*,
  `backend/tools/release-notes.js`) gives each file the next version number (patch + 1, after x.y.9 the next minor, `bump: minor`
  in the header is possible; major only on Daniël's word), updates the three files, removes the fragment and commits to master
  with `[skip ci]`. The PR check `version-must-increase` (`version.yml`) fails on an own version/releases.js/CHANGELOG change
  or a missing fragment; docs/CI with no effect only: label `geen-releasenotes`. Only exception: adding a forgotten audience (`for: [...]`) to an existing item in `releases.js` is allowed in a PR (`audienceOnlyChange`); existing audiences, text, versions and new items stay refused. The version number in a PR is thus
  always the old one; tests that need the version read `package.json`. For the push to the protected master the
  secret `RELEASE_PUSH_TOKEN` is needed (fine-grained token with Contents: read and write on this repo; the owner is a bypass in the ruleset).
  Changes outside `hub/` (like this `CLAUDE.md`) need
  no bump.

## Server, login and storage

- Public URL **https://aquatech.den-hollander.com** via Cloudflare tunnel
  `apps01` to the Docker server (Proxmox VM `apps01`, `/opt/apps/aquatech`,
  see `deploy/apps01/README.md`).
- **CI/CD**: `release.yml` builds on a new version on `master` (automatically after a merge with a fragment) after tests and
  smoke test the image `ghcr.io/danieldh00/aquatech:<version>` + `:latest`; the
  server rolls that out within 15 min (`deploy/apps01/update.sh`, with rollback).
  Without a fragment no new version, no new image and thus no rollout.
- **Rollout window and dry run of migrations** (structural gaps H-02/H-03, no migration, server task `023`): `policy.json` in `update/request/` has next to `auto` the fields `windowEnabled`, `windowStart`, `windowEnd` (HH:MM, Europe/Amsterdam; default off; start equal to end = always open; across midnight is possible). `update.sh` (`window_open`) installs an *automatic* rollout only inside the window (the available version is still reported); a request *Nu updaten* always goes immediately. The app reads/writes it via `systemUpdate.rolloutWindow()/setWindow()` (`PUT /api/admin/system-update/window`, audit `update_uitrolvenster`, `inWindow` is the same rule as in the script) and shows it in Beheer > Systeem > Updates. Before maintenance mode `update.sh` runs `migration-dry-run.sh <image>`: newest dump → throwaway postgres on an internal network → the new image migrates once on that copy (`openDatabase` as owner). Exit 0 = succeeded, 1 = migration failed or took longer than `MIGRATION_DRYRUN_MAX_SECONDS` (600): update stops, version in `.failed-version`, current version keeps running; 2 = not executable (no dump, docker error): warning and continue. `MIGRATION_DRYRUN=off` in `.env` turns it off. Tests: `update-script.test.js`, `migration-dry-run-script.test.js`. **Migratiebeleid (migration policy)**: a new migration must be readable by the previous app version (add first, remove later); `DROP TABLE|COLUMN`, `RENAME` or `SET NOT NULL`/`TYPE` after migration 96 needs a line `-- contract: <reason>` (`test/migration-policy.test.js`); migrations run with `lock_timeout` 300 s and `statement_timeout` 0.
- **WAL archiving and point-in-time recovery** (structural gaps H-04, no migration, server task `024`, `deploy/apps01/wal/`, `compose.wal.yml`, `platform/wal-archive.js`): PostgreSQL archives every WAL segment compressed to `wal-archive/` (`archive_timeout=300`, so recovery point ~5 min; settings via `ALTER SYSTEM`, not in the compose command), `wal-backup.sh base` (03:15) makes an encrypted base backup (`backups/basebackup`, `.hmac` + `.startwal`, 7 days) and cleans up WAL, `wal-backup.sh status` (10 min) writes `update/status/wal-archive.json`; `pitr-restore.sh test` (Sunday 05:00) restores into a throwaway database without network (`pitr-test.json`), `pitr-restore.sh apply --yes [--target]` (via `pve/db-local.sh restore-pitr`) replaces `pgdata` and keeps the old one as `pgdata.voor-pitr-<time>`. The app only reads (`createWalArchive().view()`), monitoring `wal-archivering` (error on failing archiving or failed test, warning on old base backup/status). The archive is on the same disk (no protection against loss of the server; a copy outside the server belongs to the VPS move). **A new database task that touches pgdata takes `archive_mode` and `compose.wal.yml` into account.** Tests: `wal-archive`, `wal-backup-script`, `wal-setup-script`, `pitr-restore-script`.
- **Server tasks / host tasks** (no migration, `platform/host-tasks.js` + `host-tasks-routes.js`, checklist in Beheer > Systeem > Updates (`beheer/updates.js`) and in the dashboard block Openstaande taken, `/api/admin/host-tasks`, only `canUpdate`): `HOST_TASKS` (id `NNN-name`, title, explanation, `addedAt`) is the list; `deploy/apps01/pve/servertaken.sh openstaand` runs the open tasks (`HOST_TASK_IDS` + function `hosttask_NNN_name`, files at `TASKS_REF`) and writes `update/status/host-tasks.json` (the app sanitizes that); ticking off by hand is in setting `hostTasks` (`internal`, `liveOnly`). The one fixed command (`HOST_COMMAND`, PVE host as root, `APPS01_SSH=daniel@apps01`) fetches the newest master commit via the GitHub API and pins the run to it (`TASKS_REF`): the list never has to change and the root script still does not follow a branch. **A PR that requires a host task adds a task (see AGENTS.md), never a loose command in chat.** Test: `test/host-tasks.test.js`.
- **Staging environment removed** (decision Daniël 2026-11-25, no migration): the second setup on apps01 (`aquatech-staging`, `deploy/staging/`, `docs/STAGING.md`, server tasks 012/014/015) was removed with server task `016-staging-verwijderen` (`deploy/apps01/remove-staging.sh`: timer, units, containers, network, images and `/opt/apps/aquatech-staging`; the test environment is left alone). Tasks 012/014/015 stay as lapsed ids. Leading lesson from the outage: in a shared Docker network every service name is also a network alias; a new service in the tunnel network therefore never gets the name `aquatech` or `postgres`. The staging bar/noindex code (`AQUATECH_STAGING`), the Dockerfile argument `VUE_MODULES`, the branch `develop` and `develop-sync.yml` are gone too (decision Daniël 2026-11-25).
- **Updating from the app** (`platform/system-update.js` + `system-update-routes.js`, Beheer > Systeem > Updates
  `beheer/updates.js`, no migration): the app rolls out nothing itself (no Docker socket/root). Host script
  `deploy/apps01/update.sh` writes `update/status/` (in the container `:ro`, env `UPDATE_STATUS_DIR`: `status.json`,
  `run.json`, `releases.json` from the new image via `tools/release-info.js`, `maintenance.json`); the app writes
  only `update/request/` (`UPDATE_REQUEST_DIR`: `request.json` = Nu updaten, `policy.json` = automatic on/off,
  `audited.json`). `aquatech-update.path` starts the script immediately. The script does not trust the request (no symlinks,
  version must equal `:latest`), the app sanitizes the status files. Who: `canUpdate` in server.js (own
  account in the live main tenant with `beheer`, with multitenancy only `platform_admin`), password again, 5 per
  quarter hour, audit `update_*`. **Signature** (audit B-03, no migration): `release.yml` signs the pushed image with cosign (keyless, on digest, `id-token: write` only in the job `publish`); `update.sh` (`verify_signature`) checks after fetching the digest against the identity of `release.yml@refs/heads/master` (only if cosign is on the server, server task 011; `.env` `IMAGE_SIGNATURE=auto|required|off`); a failed check stops before maintenance mode and skips that version. Base image and cloudflared are pinned by digest (Renovate updates them). **Maintenance mode**: as long as `maintenance.json` exists (max 30 min) `maintenanceGuard` gives 503 `maintenance` on write requests (except login/logout and the Mollie webhook), header
  `X-Aquatech-Maintenance` (bar via `shared/common.js`), background tasks in `main` skip, `/api/health` reports
  `maintenance`. Tests: `system-update.test.js`, `update-script.test.js` (fake docker). Setting up on the server:
  `deploy/apps01/setup-app-update.sh`.
- **First start**: as long as there is no active admin with an own account
  (`store.countAdmins`), every not-logged-in visitor gets
  `backend/src/paginas/setup.html` (POST `/api/setup`; with an access code that
  code is needed). The last active admin cannot be disabled or
  demoted. After that login is required (`login.html`), unless
  setting `guestAccess` is on and there is no access code.
- **Never secrets in the repo or in chat**: access code and API key only
  in **Beheer → Instellingen** (table `settings` in the database,
  `backend/src/platform/settings.js`). Order: database → env → default; env is
  only a start value. Secrets never go fully to the
  frontend (`view()` gives `set` + last 4 characters of the key).
- **Storage security** (ASVS L2 + GDPR; overview in DOCS.md >
  *Beveiliging en privacy*): secrets (`type: 'secret'` in settings.js)
  encrypted with `vault.js` (AES-256-GCM, AAD `<tenant>:<field>`, master key
  `AQUATECH_MASTER_KEY_FILE` → `AQUATECH_MASTER_KEY` → `/data/master-key`).
  Sessions in table `sessions` (only SHA-256 of the token, fingerprint of
  password hash/access code, `sessionIdleDays`/`sessionMaxDays`).
  Passwords: async scrypt N=2^17 + `passwordProblem` (min. 12),
  rehash on login. First admin requires install code (log,
  `SETUP_CODE`) or access code. Table `audit` (`store.audit`, never secrets
  in `detail`), retention via `app.locals.maintenance` (every hour).
  Backups (`backup.js`, 0.19.0; since SQLite is gone format version 2): all rows from one read transaction as gzip JSON lines (`database/table-rows.js` `exportLines`) + AES-GCM (`vault.derive('back-ups')`; file name stays `.db.enc`; version 1 = SQLite is refused),
  also via `node src/backup.js create` (update.sh does that before every update),
  `/data/backups` or `BACKUP_DIR`, daily via `app.locals.backupIfDue`,
  `backupKeepDays`; `store.purgePlan` wipes plan + history content (GDPR). **Master key fingerprint** (no migration): `vault.fingerprint()` (SHA-256 over an own HKDF key, 96 bit) is in `GET /api/admin/backups` as `keyFingerprint` and in Beheer > Back-ups, to compare a copy in the password vault with; the key itself never goes to the frontend.
  **Backups to Google Drive** (no migration, `platform/drive-backup.js`, Beheer > Systeem > *Back-ups naar Google Drive* in
  `beheer/drive-backup.js`; wish Daniël 2026-11-13: configurable and visible in the app, no host scripts): OAuth2 (`drive.file`,
  offline, `prompt=consent`) with an own Google app per installation (`backupDrive` + secrets `backupDriveClientSecret`/
  `backupDriveRefreshToken`, status in `backupDriveState`; all `internal` + `liveOnly`, only via `/api/admin/backups/drive*`,
  main admins). `runBackup` and the hourly maintenance (`app.locals.driveBackupSync`) call `sync()`: only the newest
  `keepCount` local backups, resumable upload as stream, cleanup by file name (not upload time), one round at a time, after an error
  wait 15 min (manual *Nu uploaden* immediately), 401 = one fresh token, then `needsReconnect`. Changing Google app data is possible
  only after disconnecting. Tests: `createApp({ googleFetch })` + `test/helpers/google-fake.js` (real HTTP server). **A new external storage
  for backups follows this pattern (setting in the app, status + log, never tokens in the output).**
  **Weekly restore test** (no migration, `platform/restore-test.js` + `restore-test-routes.js`, host script `deploy/apps01/restore-test.sh` + systemd `aquatech-restore-test.{service,timer,path}`, server task `002-hersteltest-back-up-inrichten`, Beheer > Systeem > *Hersteltest van de back-up* in `beheer/hersteltest.js`): the script restores the newest `pg_dump` backup (`backups/postgres`) into a throwaway postgres container (same image as production, `--memory 768m`, `--network none`, anonymous storage that disappears with the container, always cleaned up), checks tables, schema version (backup may not be newer than production), row counts per table against production (margin 25% or 20 rows) and sanity queries (organizations, active admin, schema version) and writes `update/status/restore-test.json` (running run + 12 runs history). The app reads that read-only and sanitizes (`sanitizeRun`); setting (on/off, day, time; default Sunday 03:30) and *Nu testen* go via `update/request/restore-test.json` and `restore-test-now.json` (only `canUpdate`, audit `hersteltest_*`; the script does not trust the request folder, no symlinks). The timer runs every half hour and the script decides itself (a missed week is caught up, the first time immediately). Result `geslaagd`/`waarschuwing` (older schema version, deviating counts, missing tables)/`mislukt`; monitoring check `hersteltest` (error on failed, warning on remarks or more than 9 days ago). Tested with a mocked docker: `test/restore-test-script.test.js`. **A check on `pg_restore -l` (pg-backup.sh, restore-test.sh, db-local restore) first captures the output in a variable and decrypts the file separately: `pg_restore -l` stops after the table of contents, openssl gets a closed pipe and `pipefail` therefore rejected every backup larger than the pipe buffer (server task 004).** **App check on the restored data** (server task `005-hersteltest-app-controle`): after the database checks the script starts a throwaway app (`docker run`, same image as the running `aquatech` container, 512 MB, `--read-only`, tmpfs data folder, only the internal network `aquatech-restorenet-<pid>` (`--internal`, no outbound: so no mail, integrations or syncs), master key read-only, `CAPTCHA_DISABLED=1`, `RUN_AS_ROOT=1`) against the throwaway database and runs a node script in it (heredoc in restore-test.sh): `/app/api/auth/status` (not first start), set a throwaway password on an active admin **in the throwaway database**, real login, `api/me`, `api/plans`, `api/quotes`, `api/admin/users`. The outcomes are extra lines in `sanity` (same list in the screen); one failed line = `mislukt`. Container and network are always cleaned up. A new check on the restored app = a line `say(…)` in that script. The Drive test runs in the app (no docker) and starts no app. The Drive copy has its own, separate test (below).
  **Restore test of the Google Drive backup** (no migration, `platform/drive-restore-test.js` + `drive-restore-test-routes.js`, Beheer > Systeem > *Hersteltest Google Drive*; `beheer/hersteltest.js` is one factory (`createPanel`) for both screens, ids `rt-` and `rtd-`): the Drive copies are app backups (`backup.js`) that only the app can fetch (OAuth `drive.file`), so this test runs in the app: `driveBackup.download` (stream to a temp folder in `backupDir`, `.drive-restore-test-*`, always cleaned up) → `openBackup` (temporary schema, inside `asSystem`) → comparison with the active database (tables, schema version, row counts with margin max(20, 25%), sanity: organizations/accounts/schema version > 0; backup newer than the server = failed; Drive backup older than 36 hours = warning). Setting `driveRestoreTest` {enabled, day, time (default Sunday 04:30), runs (12)} (`internal`, `liveOnly`, only via `/api/admin/restore-test-drive`, `canUpdate`, audit `hersteltest_drive_*`); `tick()` in the hourly `runMaintenance` runs it when it is due (the first time immediately, a missed week is caught up), *Nu testen* = `POST …/run` (202, one at a time). Monitoring check `hersteltest-drive`. Tests: `test/drive-restore-test.test.js` (`google-fake.js` knows `alt=media`, `createdNow`, `failDownloads`). **A next source for restoring (like Drive) follows this pattern: fetch to a temp folder, `openBackup`, always clean up.** **App check on the Drive backup** (server task `007-hersteltest-drive-app-controle`, no migration): the app cannot start docker, so after the comparison `platform/drive-restore-app-check.js` puts the downloaded backup ready in `UPDATE_REQUEST_DIR/drive-restore/` (`backup.db.enc`, then `request.json` {id, name}) and waits for `UPDATE_STATUS_DIR/drive-restore-app.json` (same id; 90 s to be picked up, 25 min total; no reaction = warning referring to task 007, not a failure). `aquatech-restore-test-drive.path` starts `deploy/apps01/restore-test-drive.sh` (does not trust the folder: no symlinks, id in uuid form, at most 4 GB): throwaway postgres on an internal network, then a one-off container of the app image with `node src/backup.js restore-into` (`platform/backup-restore-all.js`: migrates, empties all tables, `importLines(…, { deferForeignKeys: true })`; refuses without `AQUATECH_RESTORE_TEST=1`, so never against a real database) and then the same `run_app_check` as the local restore test. **That app check is in `restore-app-check.sh`, which `restore-test.sh` and `restore-test-drive.sh` load with `source` (task 002 installs all three): a new check on the restored app = one line in the node script there.** `mergeAppCheck` (drive-restore-test.js) adds the result: failed app = `mislukt`. Tests: `restore-test-drive-script.test.js` (mocked docker), `drive-restore-app-check.test.js`, `backup-restore-all.test.js`. **Emergency recovery after loss of apps01** (audit 1.33.0 T-01, no migration): `node src/backup.js noodherstel <backup.db.enc>` = `restoreAll({ emergency: true })` (switch `AQUATECH_EMERGENCY_RESTORE=1`, refuses if rows already exist in a table outside the main-tenant row, so never over real data; same import, all or nothing). `db-local.sh restore-app <file>` (host wrapper copies the file from Google Drive to `backups/noodherstel/`; `local-db.sh cmd_restore_app`) sets up the own PostgreSQL (`provision_local_db`, shared with migrate), sets COMPOSE_FILE, runs the restore in a one-off app container and starts the app only after success. Runbook: `deploy/apps01/README.md` (*Noodherstel na verlies van apps01*); master key from the password vault, the Drive connection itself is not available (it was in the lost database). Tests: `backup-restore-all.test.js`, `deploy-localdb.test.js`.
  **Restoring from backup** (1.14.x, no migration, `platform/backup-restore.js` + `backup-restore-routes.js`, Beheer > Systeem > *Terugzetten uit back-up* in `beheer/backup-restore.js`): open the backup read-only (`openBackup`), restore per record or per field (`column` or `column.key`) within `req.tenantId`; register `ENTITIES` determines table, children, overwrite policy (`columns`|`never`, `lockedWhen`) and what never comes back. Preview → password → safety backup (`runBackup`) → one transaction, audit `backup_teruggezet`. **Source Google Drive** (no migration, `platform/drive-restore-source.js`): the backup choice `drive:<file name>` (in all restore routes the field `backup`) fetches the backup via `driveBackup.download` to `.drive-restore-cache-*` in the backup folder, keeps it 15 minutes (`use` with counter, `sweep` every minute, leftovers wiped at start) and then opens it with the same `openBackup`; `DriveError` becomes a readable message. The screen shows Drive backups as a separate group in the choice list; audit names the source. Test: `test/drive-restore-source.test.js`. **A new source for restoring uses the `driveRestoreSource` pattern (fetch, `openBackup`, clean up), never an own read route.** **A new kind of record = one line in `ENTITIES`; never SQL directly outside that register. Full restore stays `pve/db-local.sh restore`.** **Lines separately** (`platform/backup-restore-lines.js`, routes `…/restore/lines/preview|apply`, no migration): quote lines on `id` (totals `QuoteCore.totals`), order lines on `code` (totals `totalsOf` + shipping line, reservation via `stock.releaseOrder`/`reserveOrder`); only a new, not-delivered, not-online order with totals that match the lines and enough stock. A new kind with lines = one line in `LINE_KINDS`.
  CSP in server.js: inline scripts only in login/setup.html (on hash);
  new inline scripts elsewhere do not work. Process drops from root
  to uid 1000 (`dropPrivileges`, `RUN_AS_ROOT=1` skips). Test passwords must
  meet the policy (e.g. `Tuin-Plan-2026!`).
- **Plan recognition** (`backend/src/beregening/plan-analyzer.js`): one Claude API call
  (vision, structured JSON output, fallback "default") that returns scale
  (reference measure in pixels + length in m), areas and elements. The
  frontend (`js/concept.js`) converts to meters and builds the concept. Cost
  bounded with the settings `aiDailyLimit` and `aiHourlyPerIp`; the route is
  behind the login (except with guests on). Tests mock the API (no real calls).
- **Irrigation method** per area: `Hydraulics.methodOf(state, area)` =
  `area.method` → `settings.methods[type]` → `areaTypes[type].defaultMethod`
  (`dripline` | `drippers` | `sprinklers` | `none`). Sprinklers in planting
  have `areaId` and own zone groups (`bed-spray`, `bed-rotator`); drip line
  and drippers are the groups `drip` and `drippers`. `App._syncBedSprinklers`
  places/removes them when the method changes.
- **Local recognition** (`js/localrecog.js`, default): paper model
  (`paperModel`: lightest neutral pixels per cell, 3rd-degree polynomial, iterative
  without dark cells; not for plain white/digital or if >4% lighter than the
  paper) → divide by paper → average without ink pixels
  (`inkFreeBlur`) → color classification (HSV + chroma in `classify`, works on
  pale pencil) → majority filter → closing → components (image edge for
  photos, title block/loose gray without contact with the garden removed) → contour with
  keyhole cut for large holes. Pixel pipeline `areasFromPixels` is testable without
  canvas. Scale via Tesseract.js 5.1.1 (local in `vendor/tesseract/`,
  `nld+eng`, absolute URLs) + `measureLine` (the dimension line must run past the drawing frame `textBox` on both
  sides); readings strong/weak
  (`lengthReadings`), choice in `pickScale`. No measure → `Concept.build` gives
  `gardenWidthPx` and the app asks for the garden width; PDF: `paper` {widthM, ratio
  "1:N"} from `planimport.js`. Labels (`VOCAB` + `matchLabel`, Levenshtein tolerance)
  from 6 OCR rounds (`readText`: digits straight/rotated, text normal/black-white
  straight/rotated, language `nld+eng`) type colored areas or extract enclosed
  line areas (`enclosedRegions`). Reference: pencil photo "De Groenblijver" (no
  dimension line, scale 1:50). Same output format as the AI; on an AI error
  `makeConcept` falls back to local. Unit tests in `backend/test/localrecog.test.js`
  load the frontend code in a vm sandbox.
- **Database** (`backend/src/database/db.js`): PostgreSQL is the only database; without `DATABASE_URL`/`DATABASE_URL_FILE` the app does not start
  (`openDatabase` gives a clear error; SQLite is fully removed, decision Daniël 2026-11-19). Migrations only in `PG_MIGRATIONS`
  (pgschema.js, `schema_version`). Tenant-ready: every table has `tenant_id`, ids are UUIDs.
  `store.js`: users (role `beheerder`|`installateur`|`klant`, kind `account`|`gast`|
  `systeem`), plans (only owner or admin) and `history` (append-only
  history of requests, snapshot without background, changes within 30
  min merged). Identity in `server.js` `identify()`: access code =
  system admin, session cookie with user id = account, with guests on
  otherwise guest per browser (`aquatech_guest`). Module **Beheer**
  (`frontend/beheer/`, `role: 'beheerder'` in modules.js) shows history,
  plans and users. The API is also reachable under `<module>/api/...`
  (modules use relative `api/...`).
- **Production runs on its own PostgreSQL container next to the app** (Supabase was in use first; the switch came from the egress limit
  of the free plan; `deploy/apps01/compose.localdb.yml`, `localdb/local-db.sh`, operated from the Proxmox host with `pve/db-local.sh`:
  `migrate`, `rollback`, `status`, `backup`, `restore`; daily encrypted `pg_dump` via `aquatech-pg-backup.timer`; **every script that
  Daniël runs, runs from the Proxmox host**; Supabase data: schema `aquatech`,
  Session pooler, secret `secrets/database-url` on apps01, stays as fallback). Storage in the database
  counts towards the Supabase limit (free: 500 MB), mind large blobs.
- **PostgreSQL** (0.34.0; SQLite removed 2026-11-19): `DATABASE_URL`/`DATABASE_URL_FILE` →
  `pgdb.js` (synchronous interface `prepare().get/all/run` and `exec` via worker thread +
  `Atomics.wait`, `?` → `$n`), schema in `pgschema.js` (own schema
  `aquatech`, RLS on, `COLLATE "C"`, BIGINT, DEFERRABLE FKs). You write SQL for PostgreSQL; small differences via helpers in db.js
  (`jsonField`, `jsonWithout`, `listTables`, `tableColumns`, `foreignKeys`,
  `deferForeignKeys`, `schemaVersion`). **New migration: only in `PG_MIGRATIONS` (pgschema.js)**; `test/postgres.test.js`
  checks schema version and RLS. Test suite: `TEST_DATABASE_URL` is required (`openDb()` without it throws a clear error; every
  `openDb()` its own schema `aqt_test_*`; a new test schema is a copy of one migrated template schema `aqt_sjabloon_<hash of the migrations>` (`database/test-template.js`, well over six times faster than running all migrations; `test/test-template.test.js` requires the copy to be exactly equal to a migrated schema; `TEST_DB_TEMPLATE=0` migrates for real again; the app itself always migrates for real); CI job `test-postgres`; the job `test` only does `npm audit` and stays as a required check).
  **Restoring from backup** reads the file in a temporary schema `aqt_scratch_*` on the same connection (`openScratch`/`dropScratch` in pgdb.js,
  `importLines` in table-rows.js) and always cleans that up. Locally: `/usr/lib/postgresql/16/bin` is in the sandbox (`pg_ctlcluster 16 main start`,
  set the password of `postgres`, port 5432). Smoke tests in CI start a `postgres:17` container on its own network (`?sslmode=disable`).
- **Multitenant**: tenants in `tenants` (`environment` `live`|`test`,
  `parent_id`, `disabled`); a test environment is its own tenant under a
  live tenant (own plans/history/settings, users of the
  live tenant). Usernames are unique per organization (live tenant +
  test environments, `familyIds` in store.js), not globally; login
  with organization code = tenant slug (`store.loginTenant`, empty = main
  tenant, test code → live tenant), remembered in localStorage `aquatech_org`,
  `login?org=` fills it in. `users.platform_admin` = main admin (only in the
  main tenant, on/off via `platformAdmin` on `/api/platform/tenants/:id/users`,
  changeable only by a main admin; module
  `frontend/hoofdbeheer/`, API `/api/platform/*`); the main tenant cannot be turned off.
  In `server.js` `identify()` sets `req.user` (with `tenant_id` = active
  environment, `home_tenant_id` = own tenant) and `req.tenantId`: data via
  `req.tenantId`, user management via `homeOf()`. Settings per tenant via
  `settingsFor()`. Switching: `POST /api/environment` sets the signed
  cookie `aquatech_env` (`<user>:<tenant>`, checked again every time)
  and the readable `aquatech_env_hint` for `shared/env.js` (test label,
  localStorage suffix). Switcher in `dashboard/account.js`.
- **Test environment without integrations**: when creating a test environment, secrets and settings with
  `liveOnly` in settings.js (webshop, Mollie, mail, Visma, season reminders) do not come along; `invoicing` does, with `autoSend` and
  `shopOrders.enabled` off (`valueForTest`). **A new setting that drives an external system gets `liveOnly: true`.**
- **Audit 1.7.3 resolved** (Excel in the project files `audit-fable/`):
  - *Forgot password / confirm email* (migration 48, `platform/account-tokens.js`, `shop-accounts.js`): one-time links,
    only SHA-256 in `account_tokens`, token in `#t=`; `users.email_verified_at`. Order mail to the account address. **Confirmation required** (attack analysis 1.50.4, AV-02, no migration): `register` starts no session (`pendingVerification`, `checkMailPage`), without mail server or `shopPayment.publicUrl` registering works as before (logged in immediately; decision Daniël 2026-11-30, shop not live yet: at go-live check that mail and web address are set); `needsVerification` refuses login in shop and app (403 `email_unverified`, `refuseUnverified` sends a new link). Emergency switch `SHOP_EMAIL_VERIFICATION=0` (test helper turns it off, `test/shop-email-verification.test.js` on). **A new place that logs a customer in or gives a session checks `shopAccounts.needsVerification`.**
  - *VIES* (`webshop/vies.js`, tests `createApp({ viesFetch })` + `test/helpers/vies-fake.js`): reverse-charging VAT only with the
    approved number of the account and not if VIES calls it invalid; proof in `data.vat.vies`.
  - *Refunding* (`webPayments.refund`, `POST /api/admin/web-orders/:id/refund`, `mollie.createRefund`): key per return or
    cancellation; webhook records `refundedTotal`/`chargedBack`. A full consumer return also credits shipping costs.
  - *Units planner → cart* (migration 49, `stock_items.unit_content`, `convertPlannedQty` in storefront-cart.js).
  - *Address without PDOK*: checkbox `addressManual` at checkout → `address.unverified`. Order limit per account (`orders.countSince`).
  - *Web address*: canonical, sitemap, feeds and links in mails only from `shopPayment.publicUrl` (`publicBaseUrl`), never the Host header.
  - *Session cookie* via https `__Host-aquatech_session` (`sessionCookieName`). Customer links expire (`platform/public-links.js`).
  - *Tenant filter*: `tools/tenant-filter.js` (`npm run tenant-filter`) + `test/tenant-filter.test.js`; exceptions in
    `tools/tenant-filter-baseline.json` (only shorter). PostgreSQL `statement_timeout` 30 s (`PG_STATEMENT_TIMEOUT_MS`).
  - Deliberately left: on account for everyone (W-02, test phase), limits in memory (one container), WooCommerce stock sync
    (being phased out), customer view with live customers of the own organization.
- **Functionally better from the audit**: reservation per order (`data.reservedUntil`, `shopPayment.accountHoldDays`,
  `webOrders.releaseExpired` every hour: on account only the reservation is released, the order stays); description + specifications per
  article (migration 50, `artikelen/item-details.js`, fallback to `shop_products.description` and visible non-variation attributes,
  `data.detailsOf` in storefront-data.js with cache); increasing login delay `loginGuard.wait` (tests: `createApp({ loginDelayMs: 0 })`
  for many failed attempts). A warm shop page costs 0 queries (`queries.test.js`), keep it so.
- **Two-step verification** (migration 51, `beveiliging/totp.js` + `two-factor.js`, `shared/qr-code.js`): secret encrypted
  in `users.totp_secret`, recovery codes only as SHA-256, `totp_last_step` = every code once. Login gives 401
  `totp_required`/`totp_wrong` (field `totp`), count `totp:<user>` in `loginGuard`; shop login refuses such an account. Reset by
  admin: `DELETE /api/admin/users/:id/totp`. **Required for admins and main admins** (attack analysis 1.50.4, AV-01, no migration): middleware after the password gate in server.js (`needsTotpSetup`, `totp_enabled_at` in `USER_COLUMNS`): API 403 `totp_setup_required` except `TOTP_OPEN`, pages to `profiel/?tweestaps=verplicht`, `userForGrant` refuses too. Emergency switch `ADMIN_TOTP_REQUIRED=0` (test helper turns it off, `test/admin-totp-required.test.js` on; throwaway app of the restore test uses it, server task 020). **A new API that Mijn profiel needs to turn on 2FA goes in `TOTP_OPEN`.**
- **Real RLS in PostgreSQL** (`database/tenant-scope.js`, `tenantPolicies` in pgdb.js): role `aquatech_app` + policy
  `aquatech_tenant` per table on `current_setting('aquatech.tenants')`; `identify()` sets the scope (`limitTo(familyIds)`), the
  worker thread does `SET ROLE` per query. **New code that deliberately works across organizations** (background task, audit,
  outsourcing) uses `asSystem(fn)` or `pinSystem()`; listeners on the request stream via `bindStream`. Emergency switch
  `PG_TENANT_RLS=0`; without CREATEROLE only a warning. `test/tenant-rls.test.js`. **Separate runtime role** (attack analysis 1.50.4, AV-11, no migration): with `DATABASE_MIGRATE_URL(_FILE)` the owner migrates at start on its own connection (`openPgAsRuntime` in pgdb.js: migrate, `tenantPolicies`, `grantRuntime`, connection closed) and the app then runs as the role from `DATABASE_URL`: only DML on all tables, policy `aquatech_runtime` (everything, for system work), no DDL, no roles; membership of `aquatech_app` and CONNECT/CREATE on the database is arranged by the server task. Without migrate URL `DATABASE_URL` is the owner (as before). One-off commands that restore everything (`restore-into`, `noodherstel`) use `openDatabase(env, { owner: true })`. Set up on apps01 with server task `021-aparte-databaserol` (`deploy/apps01/runtime-role.sh`, `compose.runtime-role.yml` in `COMPOSE_FILE`, secret `database-url-runtime`; rolling back = removing that file from `COMPOSE_FILE`). **New code that needs DDL or TRUNCATE belongs in a migration or an owner command, never in the running app.** `test/runtime-role.test.js`.
- **Ids are uuid** (migration 97, `UUID_COLUMNS` in pgschema.js): every key and reference to an id is type `uuid`; deliberately kept text are ids from outside (WooCommerce `shop_products.*`/`stock_items.shop_product_id`, Mollie, Visma, `debtors.shop_customer_id`, `invoices.shop_order_id` = `web:<order>`), `client_id`, `request_id`, `step_id`, `material_id`. The migration converts a non-uuid value to `md5('aquatech-uuid:' || value)::uuid` (the same in every column). **New rules**: a new id is `crypto.randomUUID()`; a new id column is in `UUID_COLUMNS` style (type `UUID`, never `''` as "empty", use NULL); never `COALESCE(uuid, 'text')`, `MAX(uuid)`, `LIKE`, `||` or `id > ''` on an id (cast with `::text`, or the nil uuid as start of a cursor); `unnest(?::uuid[])` and `ANY(?::uuid[])` for lists of ids; a text that comes from `data` (jsonb) you compare with `id::text`. `pgdb.js` (`readQuery`/`writeQuery`, also `pg-pool.js`): a value that is not a uuid gives no rows outside a transaction (UPDATE/DELETE: 0 changes), an INSERT with it stays an error; in a transaction and in error handling (`error-report.js`) 22P02 for uuid becomes a 404. Policies (`tenantPolicies`) compare `tenant_id::text`. Tests use valid uuids as fixture (`crypto.randomUUID()` or a fixed constant), never 't1'/'u1'. Test: `test/uuid-migration.test.js`.
- **Load measurement** (no migration, `tools/load-measure.js`, H-08): `TEST_DATABASE_URL=… node --import ./test/helpers/fast-scrypt.js tools/load-measure.js [--pool 0|5] [--schaal klein|middel|groot] [--out file.xlsx]` starts the app with test data and measures per read route p50/p95 and the main-thread delay (`monitorEventLoopDelay`); a high main-thread value = heavy synchronous queries = candidate for `db.async`. `--schaal groot` (`tools/load-scale.js`) copies per table a template row up to tens of thousands of rows (articles, mutations, orders, audit, history, users), because on the small test data the heavy routes do not stand out. Already async: customer list, quotes, invoices, debtors, work orders, search, catalog, `api/kpis`, `api/tasks`, stock list, article choice, order proposal, mutations, webshop products, code conversion, order list, audit log, user list (pattern: an `…Async` variant next to the synchronous function, the SQL in one helper). Since 2026-12-01 also async: backorders, Te picken and the orderpick list (`fulfilment.planAsync`; `rememberBackorders` stays a small synchronous write after the async read) and the history (`listHistoryAsync`). Still synchronous: `/api/tasks` rest, `merge-suggestions`, Past bij. **Pagination** (TE-11, no migration): `/api/admin/users` paginates on the server if `limit` is passed (`q`, `groep` personeel|personeel+gasten|klanten|gasten, `rol`, `offset`; response with `total`; without `limit` everything comes as before); Beheer > Gebruikers asks portions of 200 with *Meer laden* and filters on the server (the history filter shows only the loaded users). `/api/stock/movements` has `limit`/`offset` and gives `total`; the screen loads 1000 at a time (*Meer laden*) and the Excel export first fetches everything. **A new heavy read route uses `db.async` and is measured with this tool.**
- **Database pool** (`database/async-db.js` + `pg-pool.js`): `db.async.get/all/run(sql, ...params)` = Promise, with
  PostgreSQL via `pg.Pool` (`PG_POOL_SIZE`, default 5, 0 = off; keeps `search_path`, `statement_timeout` and the RLS scope per
  connection), with PG_POOL_SIZE=0 synchronous in a Promise. **Single queries only, never a transaction** (refused; transactions
  stay `db.prepare`/`transaction`). Now used for the session of API requests (`store.prefetchSession`) and the
  webshop catalog (`storefrontData.warm`). A slow read query that must not stall the server: via `db.async` (only with an active PostgreSQL pool; with `PG_POOL_SIZE=0` the query runs synchronously and a slow query still blocks the event loop). Supabase:
  keep Session pooler (not 6543), *Pool Size* ≥ `PG_POOL_SIZE` + 2.
- **Deleting**: live tenant via `DELETE /api/platform/tenants/:id`
  with `{ confirm: <slug> }` (`store.deleteTenant`: wipes every table with
  `tenant_id` for the tenant + test environments, read from the schema, with
  `defer_foreign_keys`; references to wiped users elsewhere → NULL).
  An accepted quote is deleted only with `{ confirm: <quote number> }` (409
  `confirm_required`). Backups: `DELETE /api/admin/backups/:name`.
- **Update README** (wish Daniël 2026-11-11): every PR that changes features, modules, settings or the installation/review process updates
  `README.md` (root) in the same PR. The README is the overview for people; the details
  stay in CLAUDE.md, DOCS.md and CHANGELOG.md.
- **Multitenancy switch** (setting `multitenancy`, `platform: true`, Hoofdbeheer > Multitenancy, default off):
  off = everything in the main tenant, no organization code at login, other organizations cannot log in (`inScope` in
  server.js); data model and RLS stay the same. Tests with more organizations: `createApp({ env: { MULTITENANCY: '1' } })`.
- **Test data moves along with every feature** (wish Daniël 2026-10-19): a
  new feature (table, status, integration) gets test data in the same PR in
  `backend/src/platform/test-data.js` (`buildTestData` for the build, `seedFeatures`
  for everything that must go through the real stores: customer links, reactions, work orders,
  webshop). `test/testdata.test.js` fails if a table with `tenant_id` is empty after
  filling (exceptions with reason in `NO_TESTDATA`).
- **Test data** (`backend/src/platform/test-data.js`): `POST
  /api/platform/tenants/:id/testdata` (test tenants only) wipes the environment
  and makes test accounts per role (`<slug>.klant1` etc., one shared
  password, only in the response), gardens (zones via the planner libs in
  a vm sandbox) and quotes (`Core.fromPlan`). Test accounts have
  `tenant_id` = the test environment; user management goes via `usersTenantOf(req)`
  (own tenant if the account lives there, otherwise `homeOf`).
- **Roles**: rights per role in `frontend/shared/roles.js` (UMD,
  also required by the server): `Roles.can(user, right)`; main admin
  (`platform_admin`) has all rights. Server: `requireRight(right)`,
  `/api/me` gives `rights`; dashboard tiles via `right` (and `alt`) in
  modules.js. Installer sees all plans/quotes of the tenant
  (`/api/plans?all=1`), customer only own plans + quotes with
  `quotes.customer_id` = his id and status ≠ concept (`POST
  /api/quotes/:id/respond`). Guest = customer. Migration 6 rebuilds `users`
  (CHECK on role) with `foreignKeysOff: true` in `db.js`.
- **Settings of switched-off modules** (no migration): a module in `modules.js` can have `configuration: { sections, settings, routes }` (Beheer sections from `beheer/indeling.js`, keys from settings.js, API addresses). If the module is off (`isOn(flags, id)`: parts follow `partOf`, beheer/hoofdbeheer always on; effective flags via `moduleFlagsOf(tenantId)` in server.js, outsourcing is off without multitenancy), Beheer hides those sections (`hiddenSections`, menu is rebuilt after saving *Modules aan/uit*), `PUT /api/admin/settings` refuses those keys and a `reset` of them with 409 `module_off` (a patch that turns the module on at the same time counts) and writes to `routes` give 409 `module_off` (a middleware before the routes; reading keeps working). Saved values stay. Season reminders are not sent without portal. **A new module with its own settings or settings API fills in `configuration`; never an own check per route.** In the new stack (Daniël 2026-12-14) the Webshop Beheer screens and Instellingen sections also disappear with module `webshop` (`beheerScreenModules` + the `webshop-` name prefix in navigation.ts/beheer-menu.ts); a module that is off is gone everywhere, and saving Modules reloads the session so it comes back at once.
- **Modules aan/uit met onderdelen (modules on/off with parts)** (no migration, `platform/module-switches.js`, register in `dashboard/modules.js`): a card in Beheer > Modules is a module with `category` (+ `summary`) or a line in `FEATURES` with `category`; a part with its own switch is a module with `partOf` + `ownSwitch` or a `FEATURES` line with `partOf`. `needs` = works only if that module is on. A `FEATURES` line with `setting` ({key} or {key, field}) operates the existing setting (one truth, never a second flag next to it); `mainOnly` = main tenant only. `moduleFlagsOf` (= `moduleSwitches.flagsOf`) gives the flags as they apply, also in `GET /api/config`; saving via `GET|PUT /api/admin/modules` (all or nothing, audit `modules_gewijzigd`). `ALWAYS_ON` is only the list for information. A part closes addresses with `configuration.blocked` (patterns with `*` for one part of the path: 409 `module_off`, also on reading, only if the part itself is off; if the module above is off its own rule applies; `routes` stays "write only"); a background task or a response that the part sends along asks `ModuleTools.isOn(moduleFlagsOf(tenantId), id)`; the frontend hides with `data-feature="<id>"` on the element (the sidebar calls `applyFeatures`, class `feature-off`), or in code with `AquatechModuleTools.featureOn(id)` or `isOn(config.modules, id)`. **A new non-essential function gets a switch (default on) in the same PR and the server follows it with `ModuleTools.isOn(moduleFlagsOf(tenantId), id)`; a switch without effect does not go in.**
- **Role management**: roles per organization in table `roles`
  (migration 18, at the live tenant via `rootOf`; test follows live), store
  `backend/src/platform/roles.js` (`store.roles`: `list`, `rightsFor`, `keysWith`,
  `keysOfKind`, `create/update/remove`, cache 30 s). The table keeps only
  deviations from the default roles in roles.js plus own roles;
  `users.role` is a free key (no CHECK anymore). `identify()` sets
  `user.rights` (`withRights`), `Roles.rightsOf` uses that. Kind
  `medewerker`|`klant` (`Roles.rightsForKind`), `needs` between rights
  (`withNeeds`). Admin has fixed rights and as the only one `beheer`.
  Default role **planner** (`werkorders` + `planning`). Rights `planning`
  (planning module, `/schedule`, `/share`, `/send`) and `uitvoerder`
  (`workorders.staff`). Customer lists via `keysOfKind('klant')`, never
  `role = 'klant'`. API `/api/admin/roles[/:key]`, UI `beheer/rollen.js`.
- **View as customer** (`beveiliging/impersonation.js`, mode
  `klant` in `impersonations`, migration 34): admin (right `beheer`) views
  in a **test environment** (only there, wish Daniël) the app as a customer of
  the own organization; `/api/admin/view-as-customer`, bar at the top via
  `shared/env.js` (hint `…|klant`), audit `klantweergave_*`. The
  support impersonation of the main admin (mode `support`) stays as it was.
- **Plans overview** (`frontend/plannen/`, for everyone): table from
  `/api/plans` (own) or `/api/admin/plans` (admin, `?deleted=1`,
  `historyCount`); summary per plan via `summarize()` on
  `json_remove(data,'$.background')`; timeline via
  `/api/admin/plans/:id/history`. Reuses `beheer/beheer.css`.
- **Quotes** (`frontend/offertes/`, 0.21.0): calculation core `quote-core.js`
  (UMD, also loaded by the server: `sanitize`, `totals`, `fromPlan` with
  BOM + labor norms `LABOR`), storage/routes in `backend/src/verkoop/quotes.js`
  (table `quotes`, migration 5, number `<prefix><year>-0001` per tenant),
  company profile = setting `quoteProfile` (type `object`). PDF via
  print version (`#print`, print CSS), no PDF library. Document +
  signing box/acceptance form shared in `offertes/quote-view.js|.css`.
  **Digital quote**: public page `frontend/openbaar/offerte.html`
  (token in `#t=`, to the server only as header `X-Offerte-Token`; API
  `/api/public/quote[/respond]`); files without login via `PUBLIC_FILES`/
  `isPublicAsset` in server.js (add a new dependency of that page there). Table `quotes`: `share_hash` (SHA-256), `share_token` (vault),
  `acceptance` (JSON proof); with an acceptance PUT gives 409 `locked`.
  Lines can be `optional`/`selected` (`Core.included`, `chooseOptions`).
  Email via `mailer.js` (nodemailer, own SMTP: `mailServer` + secret
  `mailPassword`); tests replace `mailerFor`.
- **Customer choice in the quote** (no migration): search field at the top of the Klant block in `offertes.js` (`searchCustomers`/`pickCustomer`); `GET /api/quote-customers?q=` searches on the server (max 20, active, via `store.listCustomerPage({ activeOnly })`) and gives name, company, email, phone and address; a choice fills `customer.*` and sets `customerId`. A new place that chooses a customer uses this search route, never the whole list.
- **New customer from the quote and reverse-charged VAT** (no migration): button *Nieuwe klant* in `offertes.js` (`openNewCustomer`/`saveNewCustomer`) creates a customer via `POST /api/customers` (address via the postcode lookup, only with right `klanten`; Zakelijk only with `beheer`) and chooses him immediately. The address is text (`AddressLookup.mirror`, hidden field), not an input field. *Btw verlegd*: `data.vatShift` {on, number, status, checkedAt, requestId, name} in the quote; `QuoteCore.vatShifted/totals` (everything 0% VAT, only with number AND status `geldig`: unreachable or not yet checked = normal rate), `applyVatShift` in quotes.js checks the number with VIES (shared `vies` from server.js; number valid and not NL, `ongeldig` = 409 `vat_invalid`, `onbereikbaar` is kept) and always overwrites the proof from the browser. The quote address can be typed freely only if VIES calls the number *valid* (`checkVatShift` runs before the address check, `addressToVerify`; if unreachable PDOK applies, and an address with a Dutch postcode is always checked; new VIES questions max. 20 per minute per user; `data-address-manual` in address-lookup.js). An invoice from such a quote (`fromWorkOrder`) gets 0% VAT and the notice. A foreign customer as a *customer record* is possible since 1.12.8: `sanitizeBusinessProfile(…, { kvkRequired: false })` in `verkoop/customers.js` (webshop registration and Beheer keep KvK required) and `checkForeignVat` leaves the address free if VIES calls the (non-NL) VAT number valid, with the same Dutch-postcode exception. Deliberately left (as with the quote): VIES proves only that the number exists, not that it belongs to this customer; an employee with right `klanten` is trusted. The VIES question also counts for the limit if the rest of the input is rejected afterwards.
- **Payment term per customer** (migration 56 `users.payment_days`, empty = default): `store.cleanPaymentDays` (0-365, `''`/null = default); in the field *Betaaltermijn (dagen)* of the customer card (`PATCH /api/customers/:id`, right `klanten`). The quote has `data.paymentDays` (`QuoteCore.sanitizePaymentDays`): the customer choice fills it in (`/api/quote-customers` gives the customer's term or the default), `withPaymentDays` in quotes.js fills the default (invoice settings `paymentDays`) on an empty value, `acceptance.paymentDays` records it at acceptance. `fromWorkOrder` puts it on the invoice (`data.paymentDays`, `InvoiceCore.sanitize` calculates the due date with it, `paymentText({ days })`). Webshop and loose invoices use the default.
- **Document language per customer** (migration 58 `users.document_language`, `nl`|`en`): texts of customer documents are in `frontend/shared/doc-text.js` (`DocText.text(language, key, values)`, `clean`, `localeOf`; UMD, also loaded by the server; a new text in a customer document goes in both languages in `TEXTS`, test requires the same keys and fill-in fields). The language is on the quote (`data.language`, chosen via the customer choice or the list *Documenttaal*) and on the invoice (`data.language`, from the quote via `fromWorkOrder`); `quote-view.js` (document + `signForm`), `openbaar/offerte.js`, `invoice-pdf.js`, `invoice-mail.js`, the send mail and the confirmation in quotes.js use it. An English document gets the English payment text/mail (`paymentText({ language })`); the configured texts in Facturen > Instellingen are Dutch. A new page that needs `DocText` for the customer loads `shared/doc-text.js` (the public quote page is in `PUBLIC_FILES`). Webshop invoices stay Dutch.
- **Internal note per quote** (no migration): `data.internalNote` (`QuoteCore.sanitize`, 2000 characters), block *Interne notitie* in the editor; `forCustomer` in quotes.js removes it (portal, public link), document/pdf/Excel/mail do not show it. `WorkOrderCore.fromQuote` copies it to `data.internalNote` of the work order (employees only; `customerWorkOrder` and `handoverOf` are whitelists, so it does not leak). **A new customer-facing output channel of a quote or work order never shows `internalNote`.**
- **Discount line on quote and invoice** (no migration): `discountType` (`pct`|`amount`), `discountPct`, `discountAmount` (excl. VAT, never higher than the subtotal, follows the sign on a credit) and `discountNote` (120 characters, is on the document) in `QuoteCore`/`InvoiceCore` (`discountOf`, `discountCaption`; `totals` calculates the fraction over the VAT rates and returns `discountType/Amount/Note`). Carry-over quote → invoice in `fromWorkOrder`, post-calculation (`hasDiscount`; fixed amount not scaled) and Visma (fraction per line). **A new place that shows the discount uses `discountCaption`, never `discountPct` alone.**
- **Work orders** (`frontend/werkorders/`, 0.28.0, right `werkorders`:
  admin + installer): core `workorder-core.js` (UMD, `fromQuote`,
  `zonesFromPlan`, `sanitize`, `progress`), storage/routes
  `backend/src/uitvoering/workorders.js` (table `work_orders`, migration 10, number
  `WO-<year>-0001`). Only from a quote with status `akkoord`; link
  with quote/plan always comes from the quote. Button **Werkorder maken** in
  the quote editor.
- **Planning + appointment link**: module `frontend/planning/` (right
  `werkorders`; 0.40.0: agenda day (installers as columns) / work week /
  month, drag to time → `POST /api/workorders/:id/schedule`; without
  end time a block from planned hours via `Core.fitHours`, 8 h per work day). Work order has `endTime` and `days`
  (work days, `Core.workDays`). Customer link like the digital quote:
  columns `share_*`/`viewed_at`/`sent_*` on `work_orders` (migration 13),
  page `frontend/openbaar/afspraak.html` (header `X-Afspraak-Token`, API
  `/api/public/appointment[/respond]`). Reactions as JSON log in
  `work_orders.appointment`; state calculated in `appointmentOf` (a reaction counts
  only for the same `Core.momentKey`). `workorders.respond(row, …, { via:
  'account', userId })` is also usable for a customer portal.
- **Hours and material use** (`backend/src/uitvoering/worklog.js`, core
  `werkorders/worklog-core.js`, tables `work_order_hours`/`work_order_materials`,
  migration 23): booking per work order (own lines; right `planning` = also
  for colleagues and after Gereed), `client_id` makes POST idempotent (offline
  queue in `worklog.js`), hours sheet `GET /api/worklog` → Excel.
  Stock hooks in via `workLogStore.hook(fn)` → `stock_movement_id`.
- **Post-calculation** (right `nacalculatie`: default admin): core
  `werkorders/costing-core.js` (UMD, `compute`), route `GET
  /api/workorders/:id/costing` in `backend/src/uitvoering/costing.js` (reuses
  `invoices.workOrder/quote/list`, `workLogStore.list`, `stock.saleInfo` with
  `{ withCost: true }`; `costPrice`/`hourlyCost` never to the invoices API or customers), block + Excel in `werkorders/costing-panel.js`. Cost price per
  hour = `quoteProfile.hourlyCost`. No own table.
- **Margin in the quote** (no migration, `QuoteCore.margin` in `frontend/offertes/quote-core.js`, `offertes/offertes-margin.js`, route `GET /api/quote-costs` in `uitvoering/costing.js`): per line and in total (after discount) over the lines with a known cost price (material with article code and purchase price, labor in hours with `quoteProfile.hourlyCost`); the rest is shown as "geen kostprijs" and does not count. Warning below `quoteProfile.minMarginPct` (internal, 0 = none). Only with right `nacalculatie`, falls under the module Nacalculatie, never in document, PDF, mail or public link. **A new place that shows the quote margin uses `QuoteCore.margin`, never an own calculation; purchase prices never go in the quote API.**
- **Deposit on the quote** (V-10, migration 98, `verkoop/deposit-invoices.js`, `QuoteCore.sanitizeDeposit|depositOf|depositSplit`, `InvoiceCore.fromQuoteDeposit`): `data.deposit` {on, type pct|amount, pct, amount} on the quote, the amount is **incl. VAT** and is distributed over the VAT rates of the quote (`depositSplit`, last group = remainder). At acceptance (next to the automatic work order, `onAccepted` in server.js) one deposit invoice is made: a normal invoice with `data.deposit` {quoteId, quoteNumber, amount} (without that field it is not a deposit; never write `deposit: null`), final and by email with payment link; without mail server or address it stays final and unsent with a task *Aanbetalingsfacturen versturen* (`invoices.unsentDeposits`). A unique index (`invoices_deposit_once`: tenant + quote, not credited) keeps it at one. The final invoice (`fromWorkOrder` with `deposits` from `invoices.depositsOf`) subtracts per VAT rate a negative line with `deposit: true`: `InvoiceCore.totals` calculates the discount only over lines without that attribute. Setting `depositInvoice` {enabled} (default on) = module `aanbetaling-automatisch`; routes `GET|POST /api/quotes/:id/deposit-invoice` (right `facturen`). **A new place that makes a final invoice from a quote passes `deposits`; a new customer document shows the deposit via `QuoteCore.depositOf`.**
- **Work order automatically on acceptance** (no migration, `workorders.createForAcceptedQuote`, `onAccepted` in `quotes.js`, wiring `createWorkOrderOnAccept` in server.js): after an acceptance (employee status, customer portal or public link) one work order is made (status `open`, without planning, owner = quote owner) with reservation via `stock.onWorkOrderChange`, audit `werkorder_automatisch_aangemaakt`; never a second one if there is already a work order of the quote; an error leaves the acceptance standing. Setting `autoWorkOrder` {enabled} (default on, per environment, also `AUTO_WORK_ORDER=0` as start value, like the tests) as switch `werkorder-automatisch`. Task *Werkorders in te plannen* in `api/tasks` (right `planning`). Tests that manually make a work order from an accepted quote turn it off with `AUTO_WORK_ORDER: '0'`.
- **Installer start screen**: block *Vandaag* on the dashboard
  (`dashboard/today.js`, right `werkorders`), API `GET /api/my-day`
  (`workorders.day`: every work day via `Core.workDays`, `next`, photo count
  via `ctx.photoCounts`). `werkorders/?id=…#fotos` jumps to the photos.
- **Installation dossier per location** (`backend/src/uitvoering/locations.js`):
  no table; location = address of work order/report via `locationKey`
  (photos.js, `l-<sha256>`). `GET /api/locations[/:key]` (right `werkorders`,
  view *Per locatie* in `klantdossier/`, `?locatie=`) and
  `GET /api/portal/locations/:key` (customer, without amounts/use/internal
  fields; `portaal/locaties.js`). Portal work orders and reports have `location`.
- **Customer portal** (`frontend/portaal/`, 0.37.0, right `portaal`: customer
  only): `backend/src/uitvoering/portal.js`, `GET /api/portal` (plans, quotes,
  work orders, contact) and `/api/portal/workorders/:id` (hand-over dossier via
  `customerWorkOrder`, without hours/instructions/notes). Work order visible
  if `quotes.customer_id` = customer and quote ≠ concept. Optional:
  `ctx.photos.list(tid, woId, { customerOnly })` and `workorders.respond`
  (confirm appointment, `POST .../appointment`).
- **Customers** (module `frontend/klanten/`, right `klanten`: admin + installer, migration 54 `users.address`, 55 index `invoices_customer`): a customer is an
  account with a role of the customer kind (`keysOfKind('klant')`), also without login (`store.createCustomer`, `password_hash` NULL, nobody
  can log in on it). `verkoop/customers.js`: `GET|POST /api/customers` (search `q`, filter `group`, `limit`/`offset`), `GET|PATCH
  /api/customers/:id` (customer card with quotes/work orders/invoices, each only with the corresponding right), `POST .../invite` (seven days
  valid password link of the webshop, `shopAccounts.invite`; main tenant + mail + web address only). Customer group and wholesale are changed
  only by right `beheer`; address always via `requireVerifiedAddress`. Beheer > Gebruikers no longer has those fields (button *Klantkaart*).
- **Photos + customer dossier**: `backend/src/uitvoering/photos.js` (table
  `work_order_photos`, migration 14; image + thumbnail via
  `vault.sealBytes` with AAD `<tenant>:foto:<id>:beeld|mini`, as text in the
  db so they go along in backups/Supabase; server checks JPEG/PNG/WebP
  on content and strips EXIF). Frontend `werkorders/photos.js|.css` (upload,
  camera via `capture`, `PhotoViewer`), module `frontend/klantdossier/`
  (`/api/dossiers[/:key]`, key `a-<customer-id>` or `n-<hash name>`).
  Customer portal: `photos.list(..., { customerOnly: true })` and
  `GET /api/portal/photos/:id`.
- **Color theme**: `frontend/shared/theme.js` (UMD: `sanitize`,
  `problems` = contrast with white, `derive`, `vars`, `css`, `apply`). Setting
  `theme` (`platform: true`, Beheer > Instellingen refuses it), only via
  `GET|PUT /api/admin/theme` (Beheer > Kleuren, right `beheer`, 1.9.3: the organization comes from the session, never from the input; the main-tenant default with multitenancy is changed only by a main admin; Hoofdbeheer
  now has only platform-wide: tenants, main admins, Multitenancy). Main tenant = default for everyone, live tenant
  optional own theme (`themeFor` in server.js, test environment follows
  live tenant). Server delivers `shared/theme.css` (public, after brand.css on
  every page, static empty file for file://), injects it in
  login/setup/password, and public APIs give `theme` (vars). **New colors in CSS always via `--at-*` variables**, never hardcoded.
- **Document layout** (no migration, `verkoop/document-layout.js`, Beheer > Organisatie & gebruikers > Documentopmaak in `beheer/documentopmaak.js`): setting `documentLayout` per organization (`internal` + `notInView`, only via `GET|PUT /api/admin/document-layout`; `POST …/preview` makes a sample PDF, Beheer draws it with pdf.js): logo (PNG data address ≤ 300 kB/2400 px, the browser shrinks and converts), `logoMode` default|custom|none, position, height, header `band`|`plain`, header color (contrast ≥ 4.5 with white) and accent color (empty = theme), font `sans` (Helvetica) | `serif` (Times), company data in the header, company line and own text in the footer, page numbers. The white default logo fits only on a band; with a white header without own logo the company name is text. **Every PDF from the server draws header and footer with `drawHeader`/`drawFooter` and measures text with `pdf.wrap`/`pdf.textWidth` of the document (the font is per document), never with own header code or the loose `wrap`.** `createPdf({ font })`; colors via `paletteOf(layout, themeColors)`. **Printing in the browser** (quote, work slip, customer dossier): `shared/doc-layout.js|.css` puts the document in a wrapper with CSS variables (`--doc-primary|accent|font|logo-height`); the server passes `documentLayout` with `quote-profile` and the public quote. **A new print document in the browser uses `AquatechDocLayout.wrap/logoHtml/footerHtml` and the variables, no own logo or color code.**
- **Password**: own change via `POST /api/account/password`
  (page `backend/src/paginas/password.html`, route `/wachtwoord`, inline script on
  CSP hash). `users.must_change_password` (migration 12): while on
  every page shows the password screen and the API gives 403
  `password_change_required` (except me/health/auth). Default on
  when created by an admin and on a reset (`withMustChange` in server.js);
  tests that log in with such an account pass `mustChangePassword: false`.
- **My profile**: page `frontend/profiel/` (no tile in
  modules.js; link in the user menu of `dashboard/account.js` and
  at the bottom of `shared/sidebar.js`). API `GET/PUT /api/account/profile`
  (`store.updateProfile`), columns `users.email|phone|preferences`
  (migration 15). Preferences only the keys from `PREFERENCES` in store.js
  (`preferencesOf`): `startPage` (dashboard.js redirects on the first time per
  tab) and `mailCopy` (bcc via `copyTo` in quotes/workorders.js).
  Version number is no longer in the header bar, only for admins on the profile.
- **Webshop integration** (prototype WooCommerce): `backend/src/webshop/woocommerce.js`
  (adapter Store API/REST v3, `sanitizeShop`, public https only unless
  `SHOP_ALLOW_INSECURE=1` for tests) and `backend/src/webshop/shop.js` (tables
  `shop_products`/`shop_sync`, migration 11; link to `Catalog.articles`:
  manual code→sku, meta `aquatech_code`, sku = code). Settings
  `shopSource` + secrets `shopConsumerKey`/`shopConsumerSecret` per tenant.
  API `GET /api/catalog` (logged in), `/api/admin/shop[/sync]` (admin).
  Frontend `beregening/js/shopcatalog.js` overlays the prices on the catalog
  (planner + quotes, before `fromPlan`); management in `beheer/webshop.js`.
- **Outsourcing** (module `frontend/uitbesteden/`, right `uitbesteden`:
  admin): `backend/src/uitvoering/outsourcing.js`, table `work_order_offers`
  (migration 17; `tenant_id` = outsourcer, `to_tenant_id` empty = everyone,
  after accepting `receiver_tenant_id` + `received_work_order_id`, no FKs to
  the other organization). Opt-in via setting `outsourcing` {send, receive,
  region}; only between environments of the same kind (live/test). Before
  accepting only `previewOf` (no customer data/instructions), after that
  `handoverOf` → `workorders.createReceived` (work order without quote). The
  outsourcer sees only `execution` (status, planning, steps). Work order API
  gives `outsourcing` (`ctx.outsourcingOf`). **Open offer = request** (audit B-29, no migration): with an offer to everyone, Accept is a request (`request`: `receiver_tenant_id` filled, `received_work_order_id` empty; `isPending`), the outsourcer confirms (`approve` → `createReceived`) or rejects (`reject`, requester goes to `declined`); the preview there shows the neutral title "Werkorder". A targeted offer stays direct. **Offering is bounded** (B-28): 20 per organization per hour (429 `rate_limited`) and one offer mail per recipient per work order (`offeredBefore`).
- **Stock management / Artikelen** (0.59.0; renamed in 1.4.0, module `frontend/artikelen/`, right `voorraad`:
  admin + installer): `backend/src/artikelen/stock.js`, tables `stock_items`
  (code unique per tenant = catalog/BOM code, `on_hand`),
  `stock_movements` (log with `balance`, `source` `gereed`|`handmatig`|
  `verbruik:<id>`) and `stock_reservations` (migration 24; since 96 `work_order_id` or `web_order_id` with real FKs and a CHECK that exactly one is filled: a webshop order never reserves under `order:<id>` anymore). Reserving =
  needed − booked off for open work orders, via `ctx.onChange` in
  workorders.js (after POST/PUT/DELETE). Gereed books off the reservation, unless
  there is use (`syncUsage`, idempotent per use line; from
  `workLogStore.hook` with `{ nested: true }`, because `transaction` does not nest). Block Voorraad on the
  work order: `werkorders/stock-panel.js`, API `/api/stock/workorders/:id`
  (right `werkorders`). Order proposal (migration 30): `reorder_qty`
  (*Bestellen tot*, empty = 2× minimum), `GET /api/stock/reorder`
  (`stock.reorderProposal`), Excel in the browser.
- **Suppliers** (migration 59, `artikelen/suppliers.js`, tab Leveranciers + block per article in `frontend/artikelen/suppliers.js`): `suppliers` (name unique per organization case-insensitive, archive instead of delete once an article hangs on it) and `item_suppliers` (supplier article number, `cost_price` empty = price of the article, `order_qty` = order in multiples, at most one `preferred`). `GET|POST|PATCH|DELETE /api/suppliers`, `GET|PUT /api/stock/items/:id/suppliers` (right `voorraad`); an artikelgroep has none, `stock.removeRow`/`setSubItems` wipe the links. Order proposal per supplier (no migration): `stock.reorderProposal(tenantId, { preferred })` with `suppliers.preferredByItem` rounds to `order_qty`, uses the supplier price and returns `suppliers` (groups); Excel groups per supplier.
- **Artikelgroep display guarded** (Daniël 2026-12-09): an artikelgroep shows *opties* with values (Diameter, Draad) and orderable subartikelen; no merge button (*Samenvoeging ongedaan maken*), no "variabel artikel"/"hoofdartikel". `test/artikelgroep-weergave.test.js` guards that; another display gets a mockup first.
- **Artikelen vocabulary** (renamed in 1.46, migration 103, `RENAMED_COLUMNS` in pgschema.js lets older backups be restored): an *artikelgroep* (`stock_items.is_group`) has *subartikelen* (`group_id`, `sub_values`; API `/sub-items`, code `subItems`, `articleGroup`). Never again "variant", "hoofdartikel", "samengevoegd" or "variabel artikel" in UI, code, database or tests. WooCommerce terms (`parentId`, variations, `shop_products.parent_id`), tenants `parent_id`, category `parentSlug` and GA4 `item_variant` stay as they are (external words).
- **Speaking article codes** (step 2 of 3, migration 104, `artikelen/code-groups.js`, `frontend/shared/article-code.js`, tab *Merken & soorten* `frontend/artikelen/code-groups.js`, decision Daniël 2026-11-26): code = `MERK.SOORT.DIAMETER.DRAADMAAT` (UD.KBI.20.12) or without brand `SOORT.DIAMETER.DRAADMAAT` (KBI.20.12); main group = brand (`main_groups`), subgroup = kind (`sub_groups`, `main_group_id` empty = kind without brand), `stock_items.main_group_id|sub_group_id`. Thread size = BSP in inches as digits (½"=12, ¾"=34, 1"=1, 1¼"=114, 1½"=112, 2"=2), metric = the number itself; diameter and thread size exist only in name and code, never in an own column, and the order of subartikelen (small to large) comes from the code (`ArticleCode.compareCodes`). An artikelgroep gets MERK.SOORT (for a second of the same kind MERK.SOORT-2). An issued code never changes again; a brand or kind with articles keeps its code and is archived. `item_aliases` = old numbers/EAN as search name (unique per environment, also not equal to another article code); `proposeCode` proposes a code and reports whether it is taken. **A new place that builds or reads an article code uses `ArticleCode`, never an own construction; new code that deletes an article also wipes `item_aliases`.** **Article form** (step 2b/2c): `POST|PUT /api/stock/items` take `subGroupId` (brand follows from the kind); an article with a kind keeps its code and kind (409), a new or changed code that is already an old number of another article gives 409 (`aliasTaken` in stock.js). `GET /api/stock` and `/api/stock/articles` return `aliases` (list and choice list search on it); subartikelen are in the choice list and the list small to large via `ArticleCode.compareCodes`. An article without EAN already gets an own Code128 via `Barcode.forItem`. **Converting existing articles** (step 3, no migration, `artikelen/code-conversion.js`, tab *Bestaande omzetten* `frontend/artikelen/convert.js`, sidebar Artikelen > Beheer): `GET /api/stock/code-conversion` proposes per article without kind a kind (words from the name, `pickSubGroup`), diameter (`readDiameter`) and thread size (`readThread`) and marks `klaar`, `geen_soort`, `geen_diameter`, `bezet` or `dubbel`; `POST /api/stock/code-conversion/apply` (at most 1000 lines) converts only what is right in one transaction and reports the rest per line (the server builds the code itself with `ArticleCode.buildCode`, never from the browser); the old code becomes an old number (`item_aliases`, kind `oud`) and `stock.findCode` falls back to such an old number, so codes in existing quotes and work orders keep working. Old numbers are also in the search index of the webshop (`storefront-data.js` delivers `aliases`, `search.js` searches in it) and in `zoek_artikelen` of the MCP server.
- **Artikelen as subpages in the sidebar** (no migration, wish Daniël 2026-11-26, option A): the group `artikelen` in modules.js has per part a module with `partOf` and a #-address (`artikelen/#reserved|counts|texts|media|related|import|units`); `navSection` on the first module of a block sets a subheading (Voorraad, Inhoud, Beheer) in `sidebar.js`. With sidebar (`body.has-nav`) the tab bar is off; without sidebar the tabs stay. Forms and dialogs of Artikelen are in `#v-forms` outside the tabs, so buttons on any page can open them. **A new part of Artikelen = a `tab-<name>` pane, a tab in `TABS`/`TAB_TITLES` and a module line; the sidebar test guards that.**
- **Inkoop in the sidebar** (no migration): group `inkoop` in modules.js with Bestelvoorstel, Inkooporders, Leveranciers and Mutaties as modules with `partOf: 'voorraad'` and a #-address as `href` (`artikelen/#orders`); `currentId` in sidebar.js marks the open tab, `showTab` calls `AquatechNav.refresh()`. A new purchasing line = one module line + a tab in `artikelen/` (`TABS`, `data-purchasing`). Bestelvoorstel is a tab (`loadReorder`).
- **Purchase orders** (migration 61, `artikelen/purchase-orders.js`, tab Inkooporders in `frontend/artikelen/orders.js`): `purchase_orders` (number `IO<year>-0001`, status concept|besteld|deels_ontvangen|ontvangen|geannuleerd) and `purchase_order_lines` (snapshot of code/name/unit/supplier article number, `qty`, `unit_cost`, `received_qty`). `receive` checks everything first and then books via `stock.book` (kind receipt, source `inkoop:<number>`, `unitCost` of the line → FIFO layer); **a storage function that returns an error instead of throwing must not have written anything half inside `transaction`** (validate first). `incomingByItem` (concept + besteld + deels ontvangen) goes as `incoming` into `stock.reorderProposal`, so nothing is ordered twice (also source for the expected quantity for backorders, point 15). `fromProposal` makes one concept per preferred supplier (inside a transaction via `insertOrder`, because `transaction` does not nest). Supplier and article with orders are archived instead of deleted. **Reading in** (migration 64 `purchase_orders.supplier_reference`): `POST /api/purchase-orders/read` (`order-read-route.js`, reader `order-reader.js` with `createApp({ createOrderReader })` for tests, link `order-matching.js`) reads PDF/photo with the AI of the environment (same limits as plan recognition, feature `inkoop_inlezen`) and writes nothing; `POST /api/purchase-orders` with `receiveNow` makes and books everything (all or nothing, `createReceived`), `rememberSkus` keeps supplier numbers (`suppliers.rememberSku`).
- **Automatic order proposals** (migration `purchase_orders.origin` + table `purchase_proposal_dismissals`, `artikelen/purchase-orders.js` `autoPropose`, routes `/api/purchase-orders/proposals[/refresh|approve|dismiss|restore]`, block in tab Bestelvoorstel `frontend/artikelen/proposals.js`): `app.locals.purchaseProposalsAll` (hourly in `runMaintenance` and 30 s after the start, caught per environment) keeps per preferred supplier one concept with `origin = 'voorstel'`; never order without approval (`approve` = `place`). A PUT on a proposal makes it `handmatig` (never touched afterwards, counts as on the way); `incomingByItem(…, { excludeProposals })` prevents proposals from counting themselves as on the way. Setting `purchaseProposals` {enabled} (default on, per environment, deliberately not `liveOnly`: drafts only), `ctx.proposalsEnabled(tenantId)` = setting + module voorraad on; proposal routes and section `bestelvoorstellen` are in `configuration` of the module voorraad. Rejected articles stay skipped until they are above the minimum again. **New code that deletes an article also wipes the dismissals.**
- **Price list with discount and effective date** (migration 122, TAK-0015, `artikelen/supplier-price-list.js`, `frontend/artikelen/price-list.js`): purchase = gross × (1 − discount), discount from `supplier_discount_rules` (article > category) or `suppliers.default_discount_pct`; gross price, discount and moment are on the link (`item_suppliers.gross_price|discount_pct|price_list_at`, `setForItem` keeps them if the article screen does not send them), the manufacturer code is `supplier_sku`. Effective date today or earlier = immediately (`commitLine`: link + `stock.addCostPrice`, sales price follows via `repriceItem`), later = `supplier_price_changes` and hourly `applyDueChanges`. Manually adjusted = article price deviates from the previous list (overwrite only on choice). An unknown code is never linked automatically (`links`/`creates`, new article without webshop and category); lapsed articles are archived only on choice. **New code that deletes an article also wipes `supplier_price_changes` and `supplier_discount_rules`.**
- **Price factor** (migration 65, `artikelen/price-factor.js`, tab Prijsfactor in `frontend/artikelen/price-factor.js`, sidebar Inkoop): `stock_items.price_mode` (`vast` = as always | `factor`) + `price_factor` (own factor, empty = inherit). Sales price (excl. VAT) = purchase price × factor, rounded with `roundPrice` (setting `priceFactors`: `defaultFactor`, `rounding` {mode: cent|0.05|0.10|0.50|1.00|x.95|x.99, direction: dichtstbij|omhoog}, factors per category and supplier; only via `GET|PUT /api/stock/price-factors`, saving right `beheer`). **Order**: article > preferred supplier > deepest category with factor (via the webshop product and `placeIn`) > default. **Automatic, without approval** (Daniël 2026-11-19, no more price proposals): every new purchase price (article form, `cost-prices`, manual receipt, purchase order via `stock.receiptCost`) or changed own factor sets the sales price right away (`stock.repriceItem`); saving the setting (`PUT /api/stock/price-factors`, response `repriced`) and the hourly maintenance (`app.locals.pricesRefreshAll`: catches supplier, category and menu changes) do `priceFactors.repriceAll` (bulk, `stock.applyAutoPrices`). Every change: audit `verkoopprijs_automatisch` {article, old, new, source}. The tab Prijsfactor is only setting + overview. Packagings without own price and business discounts calculate over the outcome. **A new place that changes a purchase price calls `stock.repriceItem` (inside the transaction); sales price from purchase price always via `PriceFactor.priceFrom`/`roundPrice`.** Margin display: `PriceFactor.marginPct` (% of the sales price, `margin` in the article API).
- **Merging loose articles into an artikelgroep** (`backend/src/artikelen/group-suggestions.js` + `stock.mergeSuggestions|mergeIntoGroup`, `frontend/artikelen/merge.js`): no migration. `GET /api/stock/merge-suggestions` (groups on name minus size/color, same unit/VAT/revenue group) and `POST /api/stock/merge { ids, code, name, attributeName, values }` put loose articles under a new artikelgroep; id, code, stock, prices, bookings and reservations stay (references elsewhere go on code). A separate webshop product link lapses (then *In webshop zetten*). Undoing cannot be done automatically.
- **EAN and labels** (migration 62 `stock_items.ean`, unique index `(tenant_id, ean)` where filled): `frontend/shared/barcode.js` (UMD: `cleanEan`, `encodeEan`, `encodeCode128`, `forItem`, `bars`; also loaded by the server), `artikelen/labels.js` (`sanitizeLabelTemplates` = setting `labelTemplates`, `buildLabelPdf`, routes `GET /api/stock/label-templates` and `POST /api/stock/labels`, right `voorraad`). PDF via `createPdf({ pageSize })`, one label per page, no ZPL. Bars min. 0.19 mm (`MIN_MODULE_MM`), otherwise a message. Frontend: block *Etiketten* in `artikelen/labels.js`, editor in Beheer (`#s-labels`, `renderLabelTemplates` in beheer.js). **A new place that prints labels uses `ItemLabels.print(items, template)`; barcodes always via `Barcode`, never an own encoding.**
- **Packagings** (migration 63, `artikelen/packagings.js`, block in `frontend/artikelen/packagings.js`): `item_packagings` (code unique per article, `factor` ≥ 2 base units, `sale_price`/`business_price` empty = factor × unit price, own `ean`, `audience` iedereen|zakelijk|groothandel via `visibleFor`). Stock stays in the base unit. `GET|PUT /api/stock/items/:id/packagings` (list is replaced; EAN unique across articles AND packagings: `eanTaken` in stock.js checks both). Part B (`webshop/web-orders.js`): cart code `CODE@PAL` (`splitCartCode`), `priceCart` gives a line with `code` = cart code, `baseCode`, `stockPer` (= factor), quantity and price per packaging and availability `floor(stock / factor)`; stock in the base unit via `stockQtyOf`/`stockLinesOf` (reserving, booking off, return restock, `web-sales`). A new place that translates order lines to stock uses `stockQtyOf`. The choice of a packaging on the product page follows at point 33. **New code that deletes an article or makes an artikelgroep also wipes `item_packagings`.** **Packaging of packagings** (migration 117, TAK-0010 part 2): `parent_id` + `parent_qty` (nullable); a box of 13 bags has `factor` = factor bag × 13, derived on saving (`resolveNesting`: cycle, unknown child and more than `MAX_LEVELS` = 3 levels refused), so all book-off logic stays in the base unit. Stock (`floor(on_hand / factor)`), cost price (cost price × factor) and breakdown (`breakdownOf`) per packaging are only derived and stored nowhere: a packaging has no own stock, value or article line, an artikelgroep subartikel stays an own article. **A new place that shows stock or value calculates in the base unit and derives packaging figures, never an own storage per packaging.**
- **Temporary price adjustment per article** (TAK-0013, migration 122, `artikelen/item-promo.js`): `stock_items.promo_kind|promo_value|promo_from|promo_until` (value with sign: negative = lower, amount excl. VAT, dates Europe/Amsterdam inclusive); `sale_price` never changes. Only the consumer price follows (`buildCatalog` and `priceCart` via `ItemPromo.applyTo`); a reduction gives `promo` {percent, regularIncl, saveIncl} for the struck-through price and badge (`promoNote` in storefront-pages.js), an increase is invisible. Business always calculates over the gross price (own price and category discount) and is capped at the promo price (`capBusiness`); a packaging with own price does not take part. Subartikelen have their own adjustment. **A new place that shows or calculates a consumer price uses `applyTo`, never `sale_price` directly.**
- **Discounts per product category for business customers** (no migration): setting `categoryDiscounts` {rules [{categorySlug, discountPct}]} (`internal`, only via `GET|PUT /api/admin/category-discounts`, `webshop/category-discounts.js`, Beheer > Webshop > Zakelijke kortingen in `beheer/kortingen.js`); slugs are those of the published webshop menu. **Order**: deepest category with a discount wins (`resolverFor`); an own business price of the article and a packaging with own price go first (no category discount); packaging without price = factor × unit price with the highest of category and (wholesale) customer discount, no tier; wholesale = highest of tier/customer/category (`wholesalePrice(…, categoryDiscount)`, source `categorie`), never summed; consumer never. `buildCatalog(rows, sold, tree, config)` sets `priceBusiness` (after discount), `priceBusinessList`, `categoryDiscountPct` and `discountByCode`; the catalog cache remembers the discounts (`discountKey`). `priceCart` gets the discounts via the injection `categoryDiscountsOf` (server.js, only a catalog if there are lines). Quotes use no business prices. **A new place that shows or calculates a business price uses `priceBusiness`/`priceCart`, never `business_price` or `sale_price` directly; a wholesale price calculates over `priceBusinessList` with `categoryDiscountPct`.** Order lines of a packaging carry `itemName` (article name for reporting in the base unit).
- **Descriptions in bulk** (no migration, `artikelen/item-text-bulk.js`, `item-text-log.js`, tab Teksten > *Alles in één keer schrijven* in `frontend/artikelen/item-texts.js`, routes `/api/stock/item-texts/bulk/todo|run|model` and `/:itemId/restore`, wish Daniël 2026-11-26): per artikelgroep (subartikelen and archive skipped; a merged article gets one text) first `researcher.researchFeatures` (web search, prompt in related-research.js; `validateFeatures` in related-compat.js keeps only attributes with an address from the search results, source sentence and all numbers in that sentence) and then `writer.write` from only the source fields (`buildFacts` with the specifications of Past bij and the attributes, fields with "(volgens fabrikantbron)"). Attributes and log are in `item_specs.specs` (`kenmerken`, `kenmerkenAt`, `textLog` {action nieuw|overschreven|behouden|hersteld, at, model, reason, previous {text, source eigen|webshop}}); an article that has only this gets a row with status `niet_gevonden` and `descOnly` (Past bij then still looks it up and keeps the extra fields in `saveSpecs`). Without an existing description and without a warning (number, unit, claim, link) the text goes live directly (`applyWritten`, SEO fields only if they are empty); with an existing text the AI judges (`verdict` behouden|vervangen) and on replace the previous text is kept and can go back (`restorePrevious`); with a warning it becomes a draft. The bulk run does not count towards `aiDailyLimit`, but has its own daily ceiling (setting `descriptionBulkDailyItems`, default 2000, counted in memory per environment: one container) and an hourly limit of 120 requests; an article in progress is skipped (`inFlight`, status `busy`) and `applyWritten` overwrites only if the existing text is still equal to the `basis` on which the AI judged (otherwise `changed`, nothing overwritten), logs `product_tekst` and `kenmerken_opzoeken` with status `ok` (**never pass the result of a search as the status of the request**: `gevonden`/`niet_gevonden` counted as failed that way, #490). **Background task** (wish Daniël 2026-11-26, no migration, `artikelen/background-jobs.js`): *Alles schrijven* and the Past bij round (look up + link) run as a task on the server (`POST|GET …/bulk/job`, `…/job/stop`; `POST|GET /api/stock/related-ai/job`), not as a loop in the browser: the task keeps running if the window closes and the screen follows it every 3 s (also after returning). One task per kind and environment, state in memory; starting 6 per hour, daily ceilings `descriptionBulkDailyItems` and `relatedAiDailyItems` (1000). `processBatch`/`researchBatch` process one portion for both the portion request and the task. **Resuming after a restart** (no migration): a running task is in the internal setting `backgroundJobs` (`createJobPersistence`: `save` at the start, `clear` in `onFinish`); `app.locals.resumeBackgroundJobs` (server.js, 30 s after startup) restarts saved tasks with what is still due, because the update timer restarts the container at every release. The daily ceilings are in Beheer > Instellingen > AI. **A new long AI round is a task via `createJobs().start`, never a loop in the browser.** **Specs instead of texts** (wish Daniël 2026-11-26, no migration): the bulk run defaults to `mode: 'specs'`: look up attributes (preferred source bosta.com, then the manufacturer; only with address and source sentence) and set with `drafts.applySpecs` as `stock_items.specifications` (own specifications never overwritten, only new names added; marker `specsAt` in `item_specs`); no text is written anymore (`mode: 'texts'` still exists). A description with `textLog.action` nieuw/overschreven is not shown by the shop (`readDetails`, also feed and JSON-LD), the text stays kept. The product page puts the visible specifications as `additionalProperty` in the Product JSON-LD. **A new place that shows the description of an article uses `detailsOf`, never `stock_items.description` directly.** **PDFs on articles** (migration 105, `artikelen/item-documents.js`, part 1 of 3: storage and routes, no screen yet): table `item_documents` (encrypted, AAD `<environment>:artikel-pdf:<id>`, `public` = downloadable on the product page, hash of the received file prevents duplicates). Upload `POST /api/stock/items/:id/documents` (body = the PDF, header `X-Bestandsnaam`, right `voorraad`); the PDF goes through `inspectSlip` (worker thread, rebuilt without annotations, actions and metadata; own limits via the parameters: 10 MB, 40 pages, 5 per article). A really deleted article wipes its PDFs (`stock.removeRow`). **Download on the product page** (part 2a, no migration): `readDetails` gives `documents` per code (only `public`, subartikel + artikelgroep), `detailsSection` shows the block *Downloads* and `GET /artikel-pdf/:id/:name` delivers the PDF as attachment via `documents.file(…, { publicOnly: true })` (archived article = 404). The block in the article form (part 3, `frontend/artikelen/documents.js`, `#d-documents`) manages the PDFs: add, show on product page on/off, remove. **The PDF as source for specifications** (part 2b, no migration, `artikelen/item-pdf-specs.js`, button *Specificaties uit PDF lezen*): `POST /api/stock/items/:id/documents/specs` lets `researchPdfFeatures` read the PDFs of the article (also of an artikelgroep, not of a subartikel) (attachment, no web search; usage `kenmerken_pdf`), `validatePdfFeatures` keeps only attributes with a supplied file as `source`, a source sentence and numbers from that sentence; a PDF attribute goes before a looked-up attribute with the same name, other earlier looked-up attributes stay, and `drafts.applySpecs` adds only new names to the own specifications. Not yet in the bulk run (per article only). **A new AI source for attributes delivers `{ name, value, bron, quote }` and goes through its own validator, never unchecked into `kenmerken`.** **A new place that shows a PDF of an article uses `itemDocuments.file`, never own SQL.** Model for writing: setting `descriptionAiModel` (default Sonnet), looking up attributes with `relatedAiModel`. **A new place that puts an AI text directly live uses `applyWritten` so the previous text is kept.**
- **Article images** (`backend/src/artikelen/item-images.js`, migration 41): table
  `item_images` (encrypted via `vault.sealBytes`, `content_hash` = shared photos,
  `source_url`) + `stock_items.image_id`; one image per article, upload via
  `PUT /api/stock/items/:id/image` (browser shrinks to 1200 px), shop shows it via
  `winkel/artikelfoto/<id>` (catalog value `own:<id>`, `imageOf` in storefront-data.js, takes precedence over
  the address of the webshop product). Taking over from the old webshop: button *Afbeeldingen uit webshop*,
  `POST /api/stock/images-import { after }` in portions of 25, repeatable. Tests: `imageFetch` in
  `createApp`. A new article field in a form with a button row: use `.row.actions`.
- **Sales, webshop and invoices** (Brincr replaced part 1; migration 26):
  `stock_items` has `sale_price`/`vat_rate`/`revenue_group` (Aquatech = source).
  `backend/src/webshop/shop-sync.js`: two-way with WooCommerce REST v3
  (`shopSource.push`/`pushStock`): price + available (stock − reserved)
  back via `/products/batch`, drop of webshop stock vs. `shop_stock_seen`
  = sale (book-off source `webshop`), a price changed only in the webshop
  is taken over; `shop_dirty` + `stock.onDirty` → after 3 s, every 10 min
  `app.locals.shopSyncAll`. Invoices: `backend/src/verkoop/invoices.js` + core
  `facturen/invoice-core.js` (UMD), table `invoices`, right `facturen`
  (admin), setting `invoicing` (prefix, payment term,
  revenue categories group × VAT with ledger account). Concept → final
  (number `<prefix><year>-0001`, locked) → paid; credit = new
  concept with negative lines. Loose sale books off stock (source
  `factuur:<id>`). Export Visma as Excel (`exportRows`). Planned: part 3
  Visma eAccounting API.
- **Articles with subartikelen** (migration 33): artikelgroep
  (`stock_items.is_group`, attributes in `attributes` `[{ name, values }]`)
  without own stock; every combination is a subartikel (normal
  stock article with `group_id` + `sub_values`, own code/price/
  stock). `stock.setSubItems` (API `PUT /api/stock/items/:id/sub-items`)
  creates missing subartikelen; unit/VAT/revenue group/archiving follow
  the artikelgroep. Artikelgroep code on a work order reserves nothing
  (`chooseSubItem`). Choice list `GET /api/stock/articles` +
  `shared/article-picker.js` (work order/quote: article first, then size).
  WooCommerce: variations come along (REST), `shop_product_id` of a subartikel =
  variation id, push via `/products/<id>/variations/batch`,
  `createMissingVariations` + `publish` (button *In webshop zetten*) create
  products/variations from Aquatech.
- **Online payment in the own webshop** (Mollie): setting
  `shopPayment` {online, publicUrl, onAccount, holdHours} + secret
  `mollieApiKey` (main tenant only, Beheer > Webshop > Betalen).
  `webshop/mollie.js` (client, tests via `createApp({ mollieFetch })` and
  `test/helpers/mollie-fake.js`), `webshop/web-payments.js` (start, sync,
  expireUnpaid, optionsFor). An order with `data.payment = 'online'` has
  `data.pay` {status open|betaald|mislukt|verlopen, id, ids, checkoutUrl}; the
  outcome always comes from a lookup at Mollie (webhook `POST
  /winkel/mollie/webhook/<order>/` receives only the id, return
  `?betaald=1` looks up itself); transition to paid once via
  `web-orders.changePay`. Shipping only after payment, confirmation mail only after
  payment, invoice of an online paid order already at payment (final + paid, `onPaid` hook; rounding line in `fromWebOrder` keeps the amount equal), unpaid
  lapses after `holdHours` (`app.locals.webPaymentsExpire`, every hour). Redirect
  to Mollie goes via GET `bestelling/<id>/betalen/` (CSP `form-action
  'self'` blocks a redirect directly from the form).
- **Online payment, audit 1.33.0** (no migration, `webshop/web-payments.js`): an unpaid online order holds the stock for 30 minutes (`data.stockHoldUntil`, `PAY_HOLD_MINUTES`); after that `releaseUnpaidHolds` releases it (`reservationReleasedAt`), the order stays payable until `reservedUntil`. `holdForPayment` (when starting a payment) and `changePay` (paid after release) reserve again; too little stock when starting = no payment (`?betaalfout=2`). Ceiling for guests: 2 open unpaid orders per email address, 3 per visitor. Paid on a cancelled order or a second payment (`pay.duplicates`): no payment hooks, automatic refund, hook `onLatePayment`. Refunding: first record (`status: 'aangevraagd'`), then Mollie, then finish; `reconcileRefunds` reconciles via `mollie.listRefunds`. `onPaid(hook, { key })` = step that is retried on an error (`catchUpPaid`, must be able to run twice); without key it runs once. **A new step after a payment that must not be lost gets a key; a new refund goes via `webPayments.refund`, never directly `mollie.createRefund`.** Deliberately left: registering in the shop reports that an email address already has an account (B-30, decision Daniël 2026-11-23: a neutral answer is only possible if new customers confirm their mail first). **Shop routes (audit T-19, B-31, B-39)**: `attachToUser` takes the guest returns of the order along; the withdraw route goes via `orderAccessOf` + `returns.get`. `inspectSlip` runs at most two checks at once (otherwise `busy` → 429) and there is a limit per order per minute. In `POST /afrekenen` attempt limit and captcha come before the calculation; `action=update` has its own generous limit (`totalsLimiter`). The ceiling per email address for guests counts only orders that still hold stock. **A new heavy step in a public route comes after the limit and the captcha.** **Wiring (server.js)**: the steps `factuur` and `bevestiging` have a key (retry via `catchUpPaid`); `onHookFailed` → audit `webshop_betaalstap_mislukt`; `onLatePayment` → audit `webshop_betaling_teruggestort`, mail `sendLatePayment` and Monitoring `webshop-terugbetalen` (`lateRefundsNeeded`, closes by itself); `app.locals.webPaymentsRelease` every 5 minutes. **A new step after a payment gets a key and must be able to run twice without damage.**
- **Shipping methods** (no migration, setting `shopShipping` in `webshop/shipping.js`): `CARRIERS` = `dpd`, `pallet`, `eigen` (each `{ enabled, label, zones [{country, name, freeFrom, tiers}] }`, DPD is on by default, pallet and own transport only if they are deliberately turned on), `pickup` (*Afhalen in Nunspeet*, €0, `ophalen`) and `defaultWeightGrams` at the top level. Checkout shows a choice list (`<select name="shippingMethod">`, delivery first, pickup last); `Shipping.defaultMethod` never preselects pickup as long as a delivery method is possible. The cost comes as shipping line (`shipping.priceExcl` + VAT 21%, invoice line *Verzendkosten (label)*). Only `dpd` has a tracking code. **Code that distinguishes delivery from pickup tests on `method !== 'ophalen'` (or `Shipping.CARRIERS`), never on `'dpd'`.** The DPD label follows with the DPD integration.
- **Delivery method and delivery time per article** (1.18, migration 74, `webshop/delivery-rules.js` + `delivery-times.js`): rules `{ method, minQty, maxQty }` (dpd|eigen|pallet, quantity in the base unit) on the article (`stock_items.delivery_rules`, a subartikel inherits from the artikelgroep) and per category (setting `deliveryRules`, `internal`, only via `/api/admin/delivery-rules`, Beheer > Webshop > Levermethodes); order article > artikelgroep > deepest category > no restriction. `priceCart` gives `delivery.blocked` (`blockedMethods`: a method is allowed if it is permitted or heavier than everything the article permits; **a mixed cart goes with the heaviest method (pallet)**, no refusal or splitting; no rule that fits at all = everything blocked except pickup); pickup falls outside the rules. Pallet and own transport can have a quantity tier `qtyTiers` per country (takes precedence over the weight classes). Delivery time: per method `leadDays` {min,max} (or null = unknown) + `dayType` `calendar`|`working` in `shopShipping` (default DPD 1-2 calendar days, pallet 3-5 working days, own 5-10 working days, pickup 0); an own delivery time of the article (`lead_days_min/max`) goes before everything; not in stock = expected date of an open purchase order, otherwise `item_suppliers.lead_days`, plus the method time; otherwise **"Levertijd op aanvraag"**. Always indicative (external parties), no promise in terms or mail; `data.shipping.eta` is a snapshot on the order. Order lines do not contain the rules. **A new place that shows delivery options uses `shippingQuote` (with `cart.delivery`), never `Shipping.optionsFor` without `blocked`.** Deliberately left: automatic splitting of a mixed cart and delivery time per shipment for backorders (phase 2 of the spec `levermethode/spec-levermethode-levertijd.docx`).
- **Ordering as guest** (no migration, `webshop/guest-orders.js`, setting `shopPayment.guestCheckout`, default on, Beheer > Webshop > Betalen): checkout without account via the login wall (*Bestellen zonder account*, `afrekenen/?gast=1`, hidden field `guest=ja`; `refreshTotals` in storefront-checkout.js sends `guest` along). `payments.guestCheckoutAllowed` = online payment works (key + web address) AND not turned off. **A guest is always a consumer** (never business prices, reverse-charge VAT, VIES, wholesale or dropshipping: those need an account; `place` forces that with `user.guest`), **always pays online** (never on account; `paymentOptionsOf` gives `['online']` for `GUEST_VIEWER`) and for stock the same `priceCart.ok` applies (no backorder ordering). The order has `user_id` NULL and `data.guest` {hash = SHA-256 of the token, sealed = the token encrypted with `vault` (AAD `<tenant>:gastbestelling:<id>`) for the mails}; `shapeFull` gives only `guest: true`, hash and sealed never come out of `guestAccessOf`/the API. **Access**: `createGuestOrders` (`newAccess`, `hasAccess`, `grantedToken`, `linkOf`); the browser remembers the token in cookie `aquatech_gastbestelling` (httpOnly, Lax, over https `__Host-`, at most five orders); the mail contains `…/bestelling/<id>/?k=<token>`, which `GET /bestelling/:id` exchanges for a cookie and redirects to the address without token (Referrer-Policy no-referrer; the token is thus never in the address bar, Referer or GA `page_location`). A link expires like other customer links (`platform/public-links.js`: 180 days after placing or 90 after the last change). All order routes (`bestelling/:id`, `betalen`, `factuur.pdf`, `retour`, `retour/:id/intrekken`) go via `orderAccessOf` (own account or guest token); without access a guest order gives a neutral page without data (pay in another browser), an unknown order without login goes to login. **A new route on an order uses `orderAccessOf`, never `orders.getForUser` alone.** Limits: 3 guest orders per email address per hour (`orders.countGuestSince`), 10 per visitor per hour (`guestOrderLimiter`), captcha action `checkout`. Mails: `guestLinkOf` (only in the mail to the customer, never in the notification to the company; link only with the web address from Beheer). Return as guest: `returns.request/withdraw` with `{ guestOrderId }` (only that order). **Account after the order** (only offered and accepted once the order is paid online): `POST /bestelling/:id/account` (password only; name and email address of the order, via `accounts.register`, so the same limit of 5 per hour and the same check for an existing address) links only THIS order (`orders.attachToUser`, audit `webshop_gastbestelling_gekoppeld`); never linked to an existing account by email address (the address is not confirmed). GA: `checkout_guest` (only the choice, no second `begin_checkout`) and `checkout_type` `gast`|`account` on `purchase`. **Payment reminder also for guests** (decision Daniël 2026-11-18, no checkbox): after an hour one mail with the guest link to the (unconfirmed) address entered at checkout, via `reminderAllowed` (max. 1 per order and 1 per address per 24 hours, also across guests and accounts; an account still requires a confirmed, equal address). Known and deliberate: someone can thus make another address receive an unrequested mail; limited by the captcha action `checkout`, the guest limits (3 per address and 10 per visitor per hour) and the reminder limit, and the mail says that doing nothing is enough. Deliberately left: no "lost link" form (the own browser keeps the cookie; otherwise contact us), no guest order without online payment.
- **Delivery address** (no migration): webshop order `data.address` = delivery address (shipping/packing slip), `data.billingAddress` = invoice address, `data.deliverySame`; the form sends `deliveryForm=1` and without `deliverySame=ja` "different" applies (`deliverySameOf`; a call without `deliveryForm` = equal). Fields `delivery*` (PDOK check per address, `deliveryUnverified`), `billingCountry`. `fromWebOrder` puts the invoice address on the invoice. Quote: `data.delivery` {same, address}; work order/order from a quote uses this later (items 7/8). **A new place that ships an order or makes a packing slip uses `address`, an invoice `billingAddress || address`.**
- **Planner ↔ webshop** (no migration): `GET /api/config` gives `shop` (`{ ordering }` or `null`, main tenant only with `storefront` on); planner (`beregening/index.html`, `data-shop-link`) and sidebar (`shared/sidebar.js`) show the link back to `/` with it. Button *Alles in winkelwagen* in the BOM (`app.js` `_cartForm`) posts `q:<code>` to `POST /winkelwagen/planner` (storefront.js; `plannedLinesFrom` + `setCartLines` in storefront-cart.js): price, VAT, subartikelen, stock and wholesale terms come from `priceCart`, the plan quantity *replaces* the quantity in the cart, unknown codes go as `?plan=&niet=` to the cart page. A new place that sends material to the cart uses this address.
- **Button to Beheer in the shop header** (no migration): `viewer.isStaff` (shop-accounts.js, = account that is not a customer) → `staff` in `renderWith`; `layout()` shows `.shop-admin` (header) and *Naar het beheer* (mobile menu) to `${root}app/`. Guest/customer/visitor never; pages for staff are `private, no-store`. A new shop-header button for logged-in users follows this pattern (role on the server, not with CSS).
- **Vindbaarheid voor zoekmachines en AI (findability)** (`webshop/seo.js`, no migration): pure functions for JSON-LD (`Store`, `WebSite`, `Product`/`Offer`, `BreadcrumbList`, `FAQPage` from the Beheer page `veelgestelde-vragen`), `robots.txt`, `sitemap.xml`, `llms.txt` and `productfeed.xml` (Merchant Center); routes in `storefront.js` (only with shop on), `layout()` in storefront-pages.js sets canonical/OpenGraph via `seoHead`. A page without `canonicalPath` gets `noindex`; **a new public page that belongs in search results therefore passes a `canonicalPath`** (and goes in `sitemapEntriesOf`). Web address: `shopPayment.publicUrl`, otherwise the host of the request (`publicBaseUrl`). Prices in JSON-LD/feed are always consumer prices incl. VAT.
- **Google Analytics (GA4) in the webshop** (no migration, `webshop/shop-analytics.js` + `storefront-analytics.js` (asset `analytiek.js`), Beheer > Webshop > Google Analytics): setting `shopAnalytics` {enabled, measurementId} (`liveOnly`, main tenant only, `sanitizeAnalytics`: only a valid `G-…` ID, otherwise empty). **Without an active ID (off or invalid) nothing is in the page and the CSP stays the same**; with ID `layout()` puts data attributes on `<body>` (`analyticsAttributes`: ID, customer group, privacy address, `data-internal` for employees, `data-shop-events`), loads `analytiek.js` and the link *Cookie-instellingen* comes in the footer. `cspWith` adds only `https://www.googletagmanager.com` to `script-src` and `*.google-analytics.com`/`*.analytics.google.com` to `connect-src`; no inline scripts are added. A preview (`?voorbeeld=1`) does not measure. The script **loads nothing from Google before Accepteren** (Consent Mode v2: everything `denied`, on Accepteren only `analytics_storage` granted, advertising storage never, `allow_google_signals: false`); choice in localStorage `aquatech_shop_consent`; Weigeren or withdrawing sets `ga-disable-<id>` and wipes `_ga*` cookies. Events: the server prepares them per page (view_item_list, view_search_results, search_no_results, view_item, view_cart, planner_to_cart, begin_checkout, checkout_login_wall, checkout_error (only the kind of error, never the text), purchase on the thank-you page with order number as transaction_id); the script measures clicks itself (select_item, add_to_cart, remove_from_cart, add_shipping_info, add_payment_info) and prevents a double purchase via localStorage. Never name, email or address in an event; `item_id` = article code. A new page with events passes `events` to `layout()` (builders in shop-analytics.js). Not yet built from the purchase-funnel proposal: sign_up/login, Core Web Vitals and the own server-side funnel counter. Tests: `test/shop-analytics.test.js` (the script runs in a vm sandbox with a mocked DOM).
- **Invisible captcha** (no migration, `beveiliging/captcha.js` + `shared/captcha.js`, Beheer > Toegang & beveiliging > *Onzichtbare captcha*): Google reCAPTCHA v3. Setting `captcha` {enabled, siteKey, minScore, onUnreachable} + secret `captchaSecret` (both `liveOnly`, per environment; the login page uses the main tenant, submitting a drawing the organization of `?org`, the shop the main tenant). `createCaptcha({ settingsFor, fetchImpl, disabled, report })` → `activeOf`/`publicOf` (only the site key goes to the browser), `check(tenantId, { token, action, remoteIp })` (token required and one-time, the action must be equal, score ≥ `minScore`), `checkSecret`. In server.js: `captchaGate(req, tenantId, action, token)` does the check + audit log `captcha_geweigerd` (never the token) and gives status 400 `captcha_failed` or 503 `captcha_unavailable`. **Without active captcha everything does nothing: no field, no script, the CSP stays the same.** Active captcha: `captchaFields(action)` in storefront-pages.js (hidden field `captchaToken` with `data-site-key`/`data-captcha-action` + the Google notice, because the attribute is hidden), `shared/captcha.js` (loads Google only at the first use of a form and asks a fresh token right before sending; `data-captcha-skip` on a button that needs no token), the login page gets `<meta name="aquatech-captcha">` and an extended CSP (`sendAuthPage`), the public planner via `publicPlannerCaptcha`, the shop via `captchaKeyOf` in storefront.js. Actions are in `ACTIONS`. **Google unreachable or secret refused**: `onUnreachable` `allow` (default; limits and login blocking stay) or `block`, always a warning in Monitoring (key `captcha`, closes on recovery). A client error (adblocker) gives **no** free pass: the form leaves with an empty token and the server refuses with a clear message. Emergency switch for a wrong key that blocks login: environment `CAPTCHA_DISABLED=1`. **A new public form gets an action in `ACTIONS`, `captchaGate` after the limit and before the work, and (shop) `captchaFields`.** Tests: `createApp({ captchaFetch })` + `test/helpers/captcha-fake.js`.
- **Address via postcode** (PDOK Locatieserver): `backend/src/platform/address-lookup.js`
  (server fetches, 24 h cache, tests via `createApp({ addressFetch })`), routes
  `GET /api/address-lookup` (login) and `GET /winkel/adres/`; the browser never calls
  PDOK directly. Shared frontend component `shared/address-lookup.js`:
  put `data-address-lookup` on an address field and load the script; the shop uses
  `AddressLookup.attach` in `storefront-checkout.js`. New address fields always like this. Since 1.5.6 the address field itself is read-only (only postcode/house number/addition can be entered) and the server checks every changed address with `createAddressGuard`/`requireVerifiedAddress` (must be exactly PDOK; an unchanged older address stays valid); a new route that stores an address gets that middleware. Tests use `test/helpers/pdok-fake.js` (`addressFetch`).
- **Checkout without button**: country/VAT number/shipping method update the total in the background (`storefront-checkout.js`, `refreshTotals`, parts `data-shipping-options` + `.checkout-summary` are replaced); the button *Totaal bijwerken* is only the fallback without script. New input that affects the total: pass it along in `refreshTotals`.
- **Wholesale window** (`webshop/wholesale.js` + `storefront-wholesale-pages.js`, migration 44): `/winkel/groothandel/`
  for customers with `users.wholesale` (only with customer group `zakelijk`, fixed discount `wholesale_discount` 0-50%; Beheer >
  Gebruikers). Quick order list, pasting code + quantity (`parseOrderList`) and reordering all post to the same address
  (field `action`, so relative links stay right). Per article `order_pack_size`, `order_min_qty` (multiple of the unit) and
  `price_tiers`; **mind**: `min_qty` is the minimum stock, not the minimum purchase. Unit price = business price minus the highest of
  tier and customer discount (not summed). Terms apply only to wholesale customers (`priceCart(..., { wholesale })`;
  `packProblem` blocks checkout). Cart cookie: 60 lines, 9999 pieces, 3600 characters (`addCartLines`).
- **Category tree and menu** (`webshop/category-tree.js|.json`, no migration): the layout of aquatechshop.nl (main category → up to five levels) with intro and image (`assets/cat-*.webp`, local). A product hangs by *name* on the deepest fitting category (`placeIn`; the webshop delivers only flat names); unknown names stay loose categories, only a main category named = *Overig*, `hidden` = only via the address (Beregening oud). `catalog.categories[]` has `children`/`parentSlug`/`depth`/`count` (incl. subcategories); `groups[].categories` are the top ones. Menu: headings without link, flyout per level (`nav-fly`, CSS), small screen nested `details`. Pages `groep/<slug>/` and `categorie/<slug>/` share `browsePage` (sidebar, price filter, blocks, sorting, 24 per page). Editable in Beheer > Webshop-inhoud > Menu: content key `menu` in `shop_content` (concept/live/previous, `normalizeTree` in shop-content.js, `treeOf` in `createStorefrontData`, editor `beheer/webshop-menu.js`); the four headings (`group`) are fixed, renaming keeps the layout via `match`. The default tree (JSON) applies as long as nothing is published.
- **Backorders and partial deliveries** (no migration, `webshop/fulfilment.js`): everything is in `web_orders.data`: per line `shippedQty` (in the unit of the order line), `shipments` [{id, at, by, lines [{index, qty}], tracking}], `allowPartial` (*Deellevering toestaan*, default on; `POST .../allow-partial`), `backorderSince` (an order from a quote with a shortage, or after a partial delivery) and `backorderReadyAt` (deliverable again after a receipt, cleared on shipping). Status stays `nieuw` until everything is delivered (then `verzonden`, invoice and shipping mail as always: one invoice per order, only at the last shipment); after a partial delivery cancelling is no longer possible. The delivery state is **calculated, not stored** (`fulfilment.plan(tenantId, orders)`, four queries per 200 articles): physical stock minus reservations of work orders, distributed over the open orders first-ordered-first-delivered (reservations with `web_order_id` and `created_at` of the order); per line `ready`/`backorder`/`expected` (expected date from `besteld`/`deels_ontvangen` purchase orders, covered in the same FIFO order); `canShip` = everything deliverable, or a part with `allowPartial`. `webOrders.ship(tenantId, id, lines|null, user, { trackingCode, ignoreStock })` / `POST /api/admin/web-orders/:id/ship` is the API for partial delivery AND for the later orderpick app: `lines` [{index, qty}] with less than deliverable leaves the difference on backorder (reservation shrinks via `stock.issueOrderPart`), `ignoreStock` may exceed the stock state. `GET .../backorders` (tab Backorders, Excel in the browser), Te picken shows only what is possible now (`waitingForStock` the rest), the packing slip gets columns ordered/earlier/now/backorder + expected (`hasBackorderColumns`, texts `packing.*` in DocText), `onPartialShipped` sends the mail. After a receipt (`afterReceive` in the purchase-order routes) `markBackorderReady` marks orders that can go again. **A new place that wants to know what of an order is still to be delivered uses `remainingOf`/`withFulfilment`, never `line.qty` alone.** `listToPick`/`listBackorders` set `backorderSince` once (a small write from a read route, deliberately: that also remembers a shortage from a count difference). **Per line in backorder with reason** (TAK-0023, no migration): in the order detail (`webshop-bestellingen/bestellingen.js`) every open order has per line *Te leveren nu* (default the deliverable quantity); less than the remainder asks a reason (`BACKORDER_REASONS` in web-orders.js: `onvoldoende_voorraad` or `voorraad_klopte_niet`). `ship(…, { reasons: [{ index, reason, actualStock }] })` / `POST …/ship` with `reasons`: with `voorraad_klopte_niet` `ship` first books in the same transaction a stock correction (`stock.book`, kind `correctie`, source `bestelling:<number>`) to the actual quantity, then the shipment; an error afterwards rolls everything back (`shipError`). Every reason goes in `data.backorderLog` (who, when, line, quantity in backorder, reason, stock before/after) and shows as Backorder history in the detail. An order with `backorderSince` shows the pill *Backorder*. The packing slip of a shipment (`POST …/:id/packing-slip` with `shipmentId`) is called *Nalevering bij bestelling …* for the second and later shipment and shows only the lines of that shipment (`orderForShipment` sets `followUp`). **Order proposal**: `webOrders.backorderDemand` (read only, no write, so also inside a transaction) gives per article the open backorder quantity with the order numbers (orders with a lapsed reservation do not count); `stock.reorderProposal(…, { backorders })` puts `backorder` at the line and orders above the minimum at least backorder minus on the way. Below the minimum the backorder is already counted (the reservation is in `available`), so it does not count twice there. Invoicing is unchanged. Deliberately left: ordering without stock in the shop (backorders now arise from quote orders, count differences and partial shipping) and an invoice per shipment.
- **Order at the supplier from a customer order** (TAK-0022, migration 121, `artikelen/supplier-fulfilment.js`, `delivery-address.js`, block in `frontend/webshop-bestellingen/leveranciersbestelling.js`): `stock_items.supplier_delivers` (checkbox in the Leveranciers block, `PUT /api/stock/items/:id/supplier-delivers`); `webOrders.onPlaced` (after the transaction; also `notifyPlaced` after a quote order) puts per supplier one concept purchase order ready (`createForCustomerOrder`: `web_order_id`, origin `klantorder`, unique index per customer order and supplier, supplier = `preferredByItem`, supplier article number otherwise the internal code), delivery address customer (for pickup our warehouse), `delivery_kind|delivery_to`. Never send automatically: `POST /api/purchase-orders/:id/approve-send` = `place` + `purchaseOrderMail.send` (bcc to the company address; without mail server 409 and the concept stays). `POST …/:id/tracking` keeps the tracking code of the supplier and mails the customer (`sendSupplierTracking`, once per code) only with delivery address customer. An order with `web_order_id` outside the warehouse does not count in `incomingByItem`. Overview: `GET /api/purchase-orders/customer-orders[?webOrderId=]` (tab Backorders and the order detail). **A new place that makes a customer-order purchase uses `createForCustomerOrder`, and sending always goes via approve-send.** Deliberately left: the label *Volgcode* for own shipping is generic but the own tracking code stays DPD-specific (no carrier choice); recognizing track & trace from the supplier's mail and a filter on supplier are still missing.
- **Dropshipping with own packing slip** (migration 69 `web_order_slips`, `webshop/order-slips.js`, no DPD): checkout fields `dropshipping=ja` + `dropshipProofEmail` (not for pickup) → `data.dropshipping` {proofEmail, slip}; the customer uploads the PDF after ordering via `POST /bestelling/:id/pakbon` (raw `application/pdf`, ≤ 2 MB, ≤ 10 pages, `inspectSlip` rebuilds it in a worker thread with pdf-lib, without annotations/actions, encrypted per order). `pickable` requires the packing slip; `packing-slips.js` `pdfFor` (async) puts via `assemblePdf` the customer packing slip in place of ours. The shipping mail also goes to `proofEmail`. **A new place that shows or prints a packing slip of an order uses `pdfFor`, never `packingSlipsPdf` directly.** The proof of delivery itself comes with the DPD integration.
- **Orderpick, part 1: role and API** (no migration, `webshop/orderpick.js`, `shipping-labels.js`): default role **picker** with only the right `orderpick` (admin has it too; installer does not); routes under `/api/orderpick` (`requireRight('orderpick')`, `no-store`): `GET /orders` (orders to pick via `orders.listToPick`, **without prices, address or customer name**), `GET /orders/:id` (lines by warehouse location, `scanCodes` = EAN and code of the article, for a packaging line the EAN of the packaging and the cart code, `shipmentCount`, `label`), `POST /orders/:id/pick` {lines [{index, qty}], shipmentCount} = `webOrders.ship` with `expectedShipments` (other shipments meanwhile → 409 `changed`; never `ignoreStock`, never "everything"), `POST …/shipments/:sid/packing-slip` (`pdfFor(…, { shipmentId })`: quantities of that shipment via `orderForShipment`, earlier shipments counted along) and `POST …/shipments/:sid/label`. The pick response does not contain the order itself. Warehouse location and EAN are the existing `stock_items.location|ean` and `item_packagings.ean`. **DPD label**: `createApp({ shippingLabelProviders: { dpd } })` with `{ configured(tenantId), create(tenantId, { order, shipment }) → { pdf, trackingCode } }`; without integration 409 `label_not_configured` and `label.available = false`; per shipment the label is made once (`shipment.label` via `recordShipmentLabel`, afterwards 409 `label_exists`, concurrent 409 `label_busy`; a reprint must be offered by the integration itself); a returned tracking code goes via `orders.setTracking` to the order. **A new orderpick route gets the same `requireRight` gate and never gives the picker prices or addresses.** Deliberately left: an order has one tracking code (`shipping.tracking`, at the last shipment the first label code if there is none yet); the codes of all shipments are in `shipments[].label.trackingCode`, but only the first goes to the customer. A label that was not recorded (database error) is only in the memory of the server (`unrecordedLabels`, does not expire, gone after a restart; the tracking code is in the log).
- **Orderpick, part 2: the screen** (no migration, `frontend/orderpick/`, module `orderpick` in modules.js, group Magazijn, right `orderpick`): `orderpick-core.js` (UMD, tested in `test/orderpick-core.test.js`: `findLine`, `clampQuantity`, `initialStates`, `nextOpenLine`, `summarize`, `canFinish`, `pickBody`) and `orderpick.js` (DOM). Flow: list → order (lines in the order the server gives: location, not-deliverable at the bottom) → per line one scan, quantity preset to the deliverable quantity, OK or *Niet aanwezig* (line drops out of the call: the quantity goes on backorder) → *Order gepickt* = `POST …/pick` with `{ lines, shipmentCount }` and an `Idempotency-Key` → packing slip and label as blob (button becomes a link, because phones block a new tab after a wait). Scan: Enter of a keyboard scanner in `#op-scan`, or the camera with `BarcodeDetector` (only where the browser has it); good = green + short vibration + tone, unknown or already handled = red + vibrating. A line without EAN and code may use *Bevestig zonder scan*. Progress per user in localStorage (`aquatech_orderpick_progress:<user>@<environment>`, only for the same order and the same number of shipments, 24 hours) and *Net gepickt* (`…_recent`, for the packing slip or label afterwards; the server does not remember the shipment id for the picker). A 409 `changed` or `not_pickable` wipes the progress and refreshes the list. Alignment checked at 1440 and 375 px (no horizontal scroll).
- **Orderpick, part 3: offline** (no migration): `offlineAllowed` also allows the right `orderpick`; `CACHEABLE` has `api/orderpick/orders` and `…/orders/:id` (without prices/addresses, `loadList` fetches the first 30 in advance via `AquatechOffline.prefetch`), `QUEUEABLE` only `POST …/orders/:id/pick`, `orderpick/` is in `PRECACHE_PAGES`. Without connection the pick gives 202 `{ queued, id }`: the page keeps `…_queued` (orderId, number, queue id), hides that order from the list and shows *Wacht op verbinding*. No merge key (every pick stands on its own; the queue uses its own `Idempotency-Key`). When sending, `synced` comes with the pick outcome: then the order goes to *Net gepickt* (packing slip and label stay online); a rejected pick (409 `changed`) stays in the offline panel with the choice discard/retry, discarding puts the order back. A `queued` line whose queue id no longer exists is cleaned up when the list loads. Packing slip and label are deliberately not offline.
- **DPD integration** (no migration, `webshop/dpd.js` + `dpd-routes.js`, Beheer > Koppelingen > *DPD verzendlabels* `beheer/dpd.js`): Shipper Webservice REST (login V2_1 `getAuth`, token 24 hours in memory, ShipmentService V3_5 `storeOrders`, A6 PDF, tracking code = `parcelLabelNumber`); test = `wsshippertest.dpd.nl` (labels there are not valid), live = `wsshipper.dpd.nl`. Settings `dpd` (Delis ID, depot 4 digits, sender, `test` default on) and secret `dpdPassword` (both `internal` + `liveOnly`, main tenant only, only via `GET|PUT /api/admin/dpd` and `POST …/test`; the password never goes back). `createDpd` fits the hook of `shipping-labels.js` (`createApp({ dpdFetch })`; `shippingLabelProviders` overrides); an error with `readable: true` goes with its message to the picker. Weight per shipment = ordered weight in proportion (max. 31.5 kg), product B2B for customer group zakelijk otherwise B2C, one parcel per shipment. Tests: `dpd.test.js`, `helpers/dpd-fake.js`. **A new carrier is a provider with `configured`/`create` in the same hook, never a call from orderpick.js.** Not yet: proof of delivery for dropshipping, return labels, parcel shop, ZPL.
- **Goods receipt in the orderpick app** (no migration, `artikelen/goods-receipt.js`, `frontend/orderpick/receiving-core.js` + `receiving.js`, tab *Ontvangen* on `orderpick/` (`#ontvangst`, `?ontvangst=<purchase order>`), module `ontvangst` (`partOf: 'voorraad'`, right `orderpick`)): routes `GET /api/orderpick/receipts[/lookup?code=|/:id]` and `POST …/:id/receive` under the same gate as orderpick (right `orderpick`, `no-store`), without prices or amounts. Only orders with status `besteld`/`deels_ontvangen`; `lookup` searches on order number or supplier reference, otherwise on article (EAN, code, supplier number) with a quantity still open. Booking goes via `purchaseOrders.receive` (all or nothing, `stock.book`, FIFO layer with the purchase price of the line); then `webOrders.markBackorderReady` (response `releasedOrders`). Every line reports `seen` (the earlier received quantity the screen knew): if that deviates 409 `changed`, so a repeated tap or second screen never books twice; more than is open requires `allowOver: true` (otherwise 409 `over_received`). The route `/api/orderpick/receipts` is in `configuration.routes` of the module voorraad (off = 409 `module_off` on writing). Deliberately not offline (no `QUEUEABLE`). The input field of the quantity is not redrawn while typing (otherwise a tap on OK drops out). **A new place that books purchase receipt uses `purchaseOrders.receive`, never `stock.book` itself.**
- **Stock count** (migration 87, `artikelen/stock-counts.js`, tables `stock_counts`/`stock_count_lines`/`stock_count_entries`, spec in the project files `voorraadtelling/spec-voorraadtelling.md`): frozen count list per reference date (only `stock_managed`, no artikelgroepen; price per unit = weighted average of the FIFO layers with price, otherwise purchase price, otherwise unknown: never guess). Management `/api/stock-counts` (right `voorraad`; closing with password, 5 per quarter hour), counting blind under `/api/orderpick/counts` (right `orderpick`, never expected quantity or price). Difference = counted − state at the counting moment (`expected_qty` + mutations since freezing until `counted_at`); closing books via `stock.book` (kind `telling`, source `telling:<number>`), all or nothing, uncounted lines ask `open: nul|ongewijzigd`, lines in recount `acceptRecounts`. An article with count lines is archived instead of deleted. **A new place that corrects stock on the basis of a count uses this count, never `stock.move` with `telling` per article.** Management screen: tab *Telling* in `frontend/artikelen/counts.js` (`window.ArtikelenCounts`, Excel with summary/lines/entries via the report route). Counting in the orderpick app (`frontend/orderpick/counting-core.js` + `counting.js`, mode *Tellen* next to Picken and Ontvangen, `#tellen`): choose location, scan or tap, quantity empty in advance (an empty input is not 0; *Niets aanwezig (0)* is a separate button), every entry with its own `clientId` (on a failed send the same key, so never double); the screen never knows an expected quantity or price (test guards that). **Offline counting** (no migration): `CACHEABLE` has `api/orderpick/counts/open` and the lines per location (`…/lines?location=`, `loadList` fetches all locations in advance), `QUEUEABLE` the entry `POST …/counts/:id/lines/:lineId/count` (own `clientId`, so never double); without connection 202 `{ queued, id }` comes, the line already counts as counted (`queued`, kept in `aquatech_orderpick_counts_queued:<user>@<environment>`) and on `synced` (or discarding) the line gets its real state. Closing, recounting and management stay online. **PDFs** (`artikelen/stock-count-pdf.js`, `GET /api/stock-counts/:id/telstaat.pdf[?alleen=verschillen]` and `…/telformulier.pdf[?locatie=]`, right `voorraad`, audit `voorraadtelling_telstaat|telformulier`): `createPdf` + `drawHeader`/`drawFooter` with the layout of the organization (`documentOptionsOf` in server.js); the count statement shows expected (at the counting moment), counted, difference and value, the count form is blind (per location a sheet, only article, unit and an empty box; test guards that no amount or expected quantity is in it). Buttons at the count in `artikelen/counts.js`.
- **Freight in the cost price** (TAK-0018, migration 118, `artikelen/freight.js`, tab *Vracht* in `frontend/artikelen/freight.js`, setting `freightSettings` {defaultPct, units with loading meters}): freight is per `stock_layers` row (`freight_unit_cost`, `freight_amount`, `freight_source` geschat|handmatig|factuur); cost price on book-off, `stockValue` and count averages = purchase price + freight. Rule per article > artikelgroep > second category > main category > default percentage (`resolveRule`); `allocate` distributes an amount (percentage rules first, rest to loading meters, otherwise purchase value, total exact). A freight invoice (`freight_invoices` + `freight_invoice_layers`) updates only the remaining stock; a new receipt gets an estimate from the previous layer. **Layer freight is changed only via `stock.setLayerFreight`; sales prices do not follow freight automatically.** Test: `test/freight.test.js`. **Receipt slip** (TAK-0020, migration 119): a receipt without purchase order (`createReceived`) is a `purchase_orders` row with `origin` `ontvangst`; the freight on the slip (`freight`) goes via `freight.applyManual` (source handmatig, in the same transaction) to the layers with source `inkoop:<number>`; `POST /api/purchase-orders/:id/freight-invoices` books a freight invoice on those layers (replaces the slip amount). Test: `test/receipt-freight.test.js`. **Document at the slip** (TAK-0021, migration 120, `artikelen/order-documents.js`): the read PDF document is stored encrypted in `purchase_order_documents` (AAD `<environment>:order-pdf:<id>`, `inspectSlip`); the reader gives `ean`, `freightAmount` and with `kind: 'freight'` a freight invoice; linking is sure on supplier number, code, EAN and old number, **never automatically on description** (`sure` false); `read-invoice` compares without writing, `apply-invoice` applies confirmed prices via `stock.reviseLayerCost` (sold keeps its cost price). Test: `test/order-document-invoice.test.js`.
- **Purchase prices, FIFO and margin reporting** (migration 45): `artikelen/stock-costs.js`
  (price history `stock_cost_prices`, layers `stock_layers`, cost lines `stock_cost_entries`); every mutation via
  `stock.book` goes along the layers (oldest first, return at the price of the book-off via `costBasis`,
  unknown price stays empty, never guess). New code that changes stock must go via `book`, never
  `on_hand` directly. Reporting `webshop/web-sales.js` (`web_sale_lines`, supplemented at every report
  via `sync`, `GET /api/admin/webshop-report`), tab Rapportage in `webshop-bestellingen/`.
- **Debtors, webshop orders, PDF and mail** (migration 27):
  `debtors.js` (table `debtors`, `ensure` on final, `match_key`),
  `shop-orders.js` (WooCommerce orders with status from
  `invoicing.shopOrders` → invoice with `shop_order_id`, unique; every 10 min after
  shop sync), `pdf.js` (own PDF writer, no library) +
  `invoice-pdf.js`, `invoice-mail.js` (`send`/`autoSend`, PDF as attachment,
  `invoicing.autoSend`). Routes `/api/invoices/:id/pdf|mail|send`,
  `/api/invoices/shop-orders/sync`, `/api/debtors[/:id]`.
- **Own assortment in the planner**: `/api/catalog` gives
  `assortment` (catalog codes that exist as non-archived stock article or linked webshop product). Not empty → `Catalog.setAssortment`
  (via `shopcatalog.js`): planner chooses only available articles
  (`C.available`/`C.pick`/`C.typeAvailable`, pipes filtered in `C.pipes`,
  rotator head via `autoRotatorModel`); `BOM.build` puts the rest
  in `rows.missing` (not in BOM/quote). Empty = default catalog.
  New article codes in bom.js always via `add()` (and `pick()` where possible).
- **Visma eAccounting** (`backend/src/verkoop/visma.js`, migration 28):
  OAuth2 per environment (refresh token = secret `vismaRefreshToken`, choices in
  `visma`; both `internal`: only via `/api/visma/*`, right `facturen`).
  App registration also per environment (`vismaApp` + `vismaClientSecret`, both
  `internal` + `liveOnly`, form in Facturen → Visma, `GET|PUT /api/visma/app`,
  right `facturen`; `app(tenantId)` in visma.js): every organization has its own
  integration, nothing is platform-wide anymore. Invoice
  → sales invoice, debtor → customer (number = debtor number), line →
  Visma article per revenue category. Automatic only with `visma.autoSync`
  (default off) via `invoices.onFinalized` + `app.locals.vismaAll`, from
  `visma.since`. Tests: mocked Visma via `createApp({ vismaFetch })`.
  Field names of the Visma API not yet tested against the real sandbox.
  Overview + log (migration 52, `verkoop/visma-log.js`): `describeConnection` (scopes in plain language, `visma.scopes` from the token response) in `GET /api/visma` (`overview`); table `visma_log` (`vismaLog.record(tenantId, …)` via `visma.note`, repeated error = counter `repeat_count`, read action max 1× per 30 min, retention `auditRetentionDays`), `GET /api/visma/log` with keyset cursor. **Every new Visma action writes a log line (short, never tokens/secrets) and gets `origin` (handmatig/automatisch).**
  Redirect URI (audit T-15): no fixed default; empty = web address of the environment (`shopPayment.publicUrl`) + `app/api/visma/callback` (`redirectFrom`, `defaultRedirectOf`), without both connecting is refused; a filled-in address that does not end in `/app/api/visma/callback` is 400.
  Controls (no migration): `visma.paused` + `visma.parts` {invoices, credits, customers} via `PUT /api/visma/controls`; `pendingFilter(tenantId, …)` applies to sync and status (customers off = only already linked debtors); `disconnect` (async) revokes the refresh token via `/connect/revocation` (best effort, `revoked`). **A new part that writes to Visma gets its own key in `CONTROL_PARTS` and respects `paused`.**
- **Submit drawing + review** (`backend/src/beregening/drawings.js`):
  button *Direct een tekening maken* on login.html → `beregening/?tekenen&org=`
  (`isPublicPlanner` in server.js: page only with `?tekenen`, code of
  beregening/ + some shared files public; `ANON` in app.js: no
  server storage, own localStorage key). Submitting: `POST
  /api/public/drawing` (setting `drawingRequests`, limit per IP and per
  tenant, honeypot `website`, `store.submitDrawing` makes a guest with
  contact details as owner). Plans: `review_status` concept |
  ter_controle | goedgekeurd (migration 20), `POST /api/plans/:id/review-request`
  (customer) and `/review` {approve|reopen} (right `plannen.goedkeuren`). Customer
  changes an approved plan → ter_controle. Quote with `planId` only from an
  approved plan (409 `plan_not_approved`, `ctx.planReviewOf`).
- **Email**: form in Beheer → Instellingen (`#s-mail`), API
  `/api/admin/mail[/test]` (alias of `/api/quote-mail`, in quotes.js).
  `mailServer.mode` `smtp` | `connector` (Exchange Online on IP: no
  auth, `requireTLS`). WAN IP via `backend/src/platform/wan-ip.js` (ipify etc., IPv4, 1 h
  cache, `WAN_IP` takes precedence), route `GET /api/admin/wan-ip`.
- **Reports** (`backend/src/uitvoering/service-requests.js`, tables
  `service_requests` + `service_request_photos`, migration 25): customer reports in
  the portal a malfunction/maintenance with photos (`/api/portal/requests…`,
  right `portaal`, photos via `vault.sealBytes` AAD
  `<tenant>:melding-foto:<id>:…`); employees in module `frontend/meldingen/`
  (right `werkorders`, `/api/service-requests…`). Converting via
  `workorders.createReceived` (work order without quote); the customer sees a
  work order if `quotes.customer_id` **or** `service_requests.customer_id` =
  customer (`OF_CUSTOMER` in workorders.js, `portal.ownRow`, `photos.customerOwns`).
- **Paying an invoice online in the customer portal** (migration 84 `invoice_payments`, `verkoop/invoice-payments.js`, block Facturen in `frontend/portaal/`): reuses the Mollie settings of the webshop (`configOf`: key + web address, so main tenant only; without those there is no button). Routes in `uitvoering/portal.js` (right `portaal`): `GET /api/portal/invoices/:id/pdf`, `POST …/pay` (same payment page as long as the attempt is open) and `POST …/check` (return `portaal/?betaald=<id>`); only invoices with `customer_id` = the customer, no concept or credit. Public webhook `POST /api/public/invoice-payment/:id/webhook` receives only the payment id; the outcome comes from `mollie.getPayment` (metadata `invoiceId` and amount must match), the transition to paid is one conditional update and sets the invoice via `invoices.setPaid` to paid (visible in debtors, audit `factuur_betaald_online`, hook `onPaid`). **A new place that lets the customer pay an invoice uses `invoicePayments.start`, never an own Mollie call.** **Payment link in the invoice mail** (no migration): `invoicePayments.linkFor` gives a stateless link `GET /api/public/invoice-pay/:id/:signature` (HMAC with `vault.derive('factuur-betaallink')`, `publicLinkCheck`: 404 on a wrong signature, 410 expired via `linkExpired`; `verkoop/invoice-pay-routes.js`, limit per visitor, no-store/no-referrer); the route starts a payment via `start` and redirects, the return (`?teruggekeerd=1`) looks up Mollie. Online invoice paying is hard-limited to the main tenant (`mainTenantId`, audit T-03); a payment on a credited invoice → audit `factuur_betaald_na_creditering` + Monitoring `factuurbetaling-na-creditering`. `invoice-mail.js` sets `{betaallink}` and a line under `{betaling}` (`mail.payOnline`); without online paying no link. **Crediting and setting paid (audit T-02, B-19)**: `finalizeTx` refuses a credit invoice that together with the earlier final credits goes above the invoice amount or the invoiced quantity per article code (`creditProblem`, row lock on the original); `credit()` gives only the remainder. **A new place that makes a credit invoice may use `invoices.create`, but finalizing always goes via `invoices.finalize` (the boundary is there).** `setPaid` refuses setting back an online paid invoice without `confirmOnline` (409 `confirm_required`); the route writes `factuur_betaald`/`factuur_onbetaald`. A payment on a credited invoice reports via `invoicePayments.onPaidAfterCredit`.
- **Season reminders** (`backend/src/uitvoering/season-reminders.js`,
  table `season_reminders_sent`, migration 31): setting `seasonReminders`
  {enabled, portalUrl, items [{key, title, month, day, text}]} in Beheer →
  Instellingen. Every hour (`app.locals.seasonRemindersAll`) mails via the
  tenant mail server to customers who live in that environment (test = test accounts
  only; disabled tenants skipped) with email + work order, once
  per key per year (up to 21 days after the date). Portal: `reminders`
  (60 days), button opens the report form as maintenance
  (`portaal/?herinnering=<key>`), unsubscribing via preference `seasonReminders`.
- **Fixed AI outcome + learning** (`backend/src/beregening/recognitions.js`, table
  `plan_recognitions`, migration 22): `/api/plan/analyze` keeps per environment
  under SHA-256 of the image + model + `PROMPT_VERSION` (plan-analyzer.js)
  and gives the same drawing afterwards from storage (`recognition.cached`, no
  cost/daily limit); `fresh: true` = again. Learning: the browser counts per
  color/texture cell (`featureKey`, `FEATURE_VERSION`) which type was there
  (`LocalRecognizer.learn`) after an AI recognition or approval and sends only
  counts (`POST /api/plan/learn`); `GET /api/plan/learned` adds up,
  `classMap` uses a cell before the fixed rules. Different cell grid =
  raise `FEATURE_VERSION` (in localrecog.js and recognitions.js). Fixed test on
  Daniël's example plan `test/fixtures/tuinontwerp-voorbeeld.png`.
- **Sprinkler library**: `beregening/js/sprinklerlib.js` (UMD,
  `window.SprinklerLib`; every page/sandbox loads it before catalog.js) with
  housings (`mount`, `regBar`) and nozzles (`group`, `arcs`, `rMin`,
  `matched`, `perf` [{bar, r, q l/h}]). `Catalog.setLibrary(own)` derives
  `rotatorModels`, range per sprinkler type and articles; sprinkler has
  `body` + `model` (nozzle key, MP keys as before). Calculating via
  `C.nozzleOf`/`headRange`/`fitHead`/`headPr`/`headMinBar`/`sprinklerFlowLph`.
  Own rules per environment in table `sprinkler_library` (migration 29,
  `backend/src/beregening/sprinklers.js`, only deviations from the default), Excel via
  Beheer → Sproeiers (`beheer/sproeiers.js`). Automatic placing: cost weighting
  `WEIGHTS` in planner.js (green = 85–130% of the average, dry/wet
  surrounding via `dry`/`wet`), type `auto` = `Planner.bestPlace` per lawn.
- **Magic wand** (`js/autotrace.js`) and PDF import (`vendor/pdf.min.js`, pdf.js
  3.11.174 with `isEvalSupported: false`) work fully in the browser.
- **Speed/navigation**: `shared/common.js` in the `<head>` of every
  page (before sidebar.js): `getJson('api/me'|'api/config')` shares one request
  per page, `excel()` loads ExcelJS only on export (no exceljs script tag
  in pages, test guards that), `origin()` = back button to the origin
  (referrer), `onReturn()` = reload after bfcache. Files with `?v=<version>`
  get `private, max-age=31536000, immutable` (`staticHeaders`). Start page:
  server sets `<meta name="aquatech-start">` on the dashboard (`startPageOf`).
  Links to an item always direct (`?id=`), never via an overview.
- **Pagination of lists** (no migration, `shared/pager.js` + `shared/pager.css`, decision Daniël 2026-11-27: all tables pagination): every `table.grid` with more than 25 rows automatically gets a bar above and below (25/50/100/300/Alles, one kept choice `aquatech_artikelen_paginagrootte`); rows outside the page get `pager-off` (when printing they are there). A row with class `sub-item` or `data-pager-join` stays with the row above; `data-no-pager` turns it off for a table that draws in portions itself and then uses `AquatechPager.attach` (article list, Past bij). **A page with lists loads `shared/pager.css` and `shared/pager.js` (test guards that); a new list is a `table.grid` and gets it automatically. "Select all" and other actions on the visible rows use `AquatechPager.shownIds(table)`, never the whole list.**
- **Queries**: per request one query for session+user+tenant
  (`store.findSessionWithUser`), tenant remembered per request
  (`withRequestCache`, AsyncLocalStorage), static files 30 s without
  session query (`auth.isAuthenticatedForAsset`). No `SELECT *` when
  large columns are not needed; overviews via `jsonDigest` (db.js); no query
  per line. `test/queries.test.js` guards that.
- **News** (`frontend/nieuws/`, for everyone): messages (table
  `news`, migration 19, `backend/src/platform/news.js`, right `nieuws` = post,
  audience `medewerkers`|`iedereen`, optional mail to colleagues) and the
  version log in plain language `frontend/nieuws/releases.js` (items with
  `for: [rights]`). **The News part of the fragment in `changes/` goes to the top of releases.js at release**
  (test requires that). `api/me` gives `news` (number new, cache 30 s);
  seen state in preferences `newsSeenAt`/`seenRelease` (`POST /api/news/seen`).
- **Offline/PWA**: `frontend/sw.js` (registered by
  `shared/common.js`, also manifest), rules in `shared/offline-core.js`
  (UMD, tested), page API + panel `shared/offline.js|.css`. Data only
  for the list `CACHEABLE` and an own account with `werkorders`; wiped on
  logout/other user. **Making a write offline-capable**: header via
  `AquatechOffline.headers({ key, label, base, patch })`, handle 202 `{ queued }`;
  server: `Idempotency-Key` works generically (`idempotency.js`),
  conflict check with `ifBaseOf(req)` → 409 `conflict`. A new GET that must
  work offline: in `CACHEABLE`. A new page offline: `PRECACHE_PAGES` in sw.js.
  A new write in the queue: also in `QUEUEABLE` (offline-core). A
  sent item carries `X-Aquatech-Owner` (`<user>@<tenant>`, `AquatechCommon.ownerOf`);
  the server refuses another owner (409 `owner_mismatch`, 0.69.0).
  Locally kept data (planner concept, fallback queue) keep their
  owner and are only shown/sent to that user.
- **Error messages + debug mode** (`platform/error-report.js`): every 500 gets an error code (`errorId`, also in the log
  `[fout <code>]`). Setting `debugMode` (per environment, Beheer > Instellingen > Foutopsporing): on + right `beheer` → error responses
  (400+) get `debug` (cause, database code, place in `src/`, call chain; secrets via `redact` removed) and header
  `X-Aquatech-Debug`; `shared/common.js` then shows `shared/debug-panel.js`. `catchAsync` on app and webshop router: async routes
  no longer need their own `wrapAsync`. **An own error response after a `catch` keeps the cause with `withCause(res, error)`**;
  never put `error.message` of an internal error directly in `message` (only for deliberately readable errors, like SMTP).
  Webshop errors: `respondShopError(res, error, next)` from woocommerce.js (`SourceError` = readable, with `cause`; rest → 500).
  Frontend: a fallback message for a status without `message` always via `AquatechCommon.statusMessage(status)`, never `HTTP ${status}` (test guards that); a network error already gets a readable message from the fetch helper in common.js.
  Mail errors: message always via `mailFailure(error)` from mailer.js (+ `withCause`), never `error.message` of nodemailer.
  Webshop: `MollieError` (readable, with `cause`); for invoices for webshop orders only an `InvoiceStepError` literally at the order, other errors → log + "interne fout"; an error outcome that can go as JSON to the browser gets the cause non-enumerable (`withHiddenCause` from error-report.js).
  A new readable error with an underlying cause: `new Error(message, { cause: error })` or `new SourceError(…, status, error)`.
- **AI connector / MCP server** (`backend/src/mcp/`, migration 57 `oauth_grants`): `POST /app/mcp` (stateless, JSON,
  `mcp-server.js`), tools in `mcp-tools.js` (`zoek_klant`, `maak_klant`, `zoek_artikelen`, `maak_concept_offerte`: concept only,
  prices from stock, doubt as `line.note` which `forCustomer` omits). OAuth 2.1 in `oauth-server.js` (metadata, registration
  with signed client id, `/oauth/authorize|token|revoke`, consent screen `paginas/koppelen.html`) and `oauth-grants.js`
  (tokens `aqt_<kind>_<tenant>.<secret>`, only SHA-256, rotation). Setting `aiConnector` per environment; `userForGrant` in
  server.js checks every request again (account, password fingerprint, environment, connector on, not a customer: internal only, wish Daniël). **A new tool** gets
  a scope in `SCOPES` (with the rights of the role), a limit and audit on writing, and writes at most a concept.
  Concept work order (scope `werkorders.concept`, tool `maak_concept_werkorder`, no migration): `ctx.createWorkOrder` = `workorders.createReceived` (status `open`, not scheduled, no executor) + `stock.onWorkOrderChange` (reservation); customer and work address come from the customer card, material only with an existing article code, `internalNote` reports the origin; unclear = `terugvragen`. **Every MCP write tool keeps this pattern: only what is visible and correctable in the app.**
  Booking hours and material (scope `werkregistratie.boeken`, tools `boek_uren` and `boek_materiaal`, no migration): `workLogStore.addHours/addMaterial` with `actor` = `forUser` = the user himself (never a colleague), work order by number via `mcpLookups.workOrderByNumber`; finished work order only with right `planning`, equal booking within 10 minutes asks back (`ookAlsHetDubbelLijkt`), material only with an existing article code and only positive (return in the app); stock follows via the existing hook, audit `uren_geboekt`/`materiaal_geboekt` with `via: 'ai-koppeling'`.
  Reports as Excel (scope `rapporten.excel`, tool `maak_rapport_excel`, no migration): kinds `urenstaat` (`workLogStore.period`, with `planning` everyone otherwise only own lines, max. 400 days), `openstaande_facturen` (`mcpLookups.openInvoiceRows`, right `facturen`) and `voorraadlijst` (right `voorraad`); own xlsx writer `mcp/xlsx-writer.js` (zip with zlib, formula-like text gets an apostrophe); the file waits 15 min in memory (`mcp/mcp-downloads.js`, per user + environment, 10 pieces, 50 MB) and is fetched via `GET /app/api/mcp-download/<token>` behind the session (other user/environment 404). **A new MCP report = a kind in `REPORT_RIGHTS` with its right and sheets via `buildWorkbook`; never CSV, never a link that works without login.**
  Plan from a drawing (scope `plannen.concept`, tools `plan_maken` and `plan_details`, no migration, right `plannen`): an image cannot go through MCP, so the AI app reads the drawing itself and passes areas (`lawn|bed|hedge|planter|wet|dry`) with vertices in meters; `beregening/plan-builder.js` checks that (limits in `LIMITS`), loads the DOM-free planner core (`geometry/sprinklerlib/catalog/planner/hydraulics/bom/concept`) in its own vm sandbox per build with the assortment, the prices (`catalogOf` from `registerShopRoutes`) and the own sprinkler library of the environment, places the sprinklers (`Planner.bestPlace/autoPlace`), divides zones and calculates the BOM: deterministic, no AI cost, the calculation runs in a worker thread (`plan-runner.js`, 20 s limit; lawns together max. 5000 m²). Without pressure and flow `plan_maken` asks back (`ookMetAannames` to continue; assumptions are in the report). Kept via `store.savePlan` as concept of the user (adjusting = calling again with `planId`, own plans only or with `plannen.alle`); report with `aandachtspunten` (also if the assortment has no sprinklers). Limit 10 plans per hour, audit `plan_via_ai`. **A new planner calculation via MCP uses `plan-builder.js`, never an own copy of the calculation core.**
  Converting a plan (tool `plan_omzetten`, scope `plannen.concept` + `offertes.concept` or `werkorders.concept`, no migration): `plan-builder.js` `quoteLinesFromPlan` (same sandbox, `QuoteCore.fromPlan`, broken areas skipped; also runs in the worker thread, `ctx.planLines`). Quote via `ctx.createDraft` (concept only; `planId` only if the plan is `goedgekeurd`, otherwise loose + `let_op_plan`), work order via `ctx.createWorkOrder` (steps from labor lines, material only with an existing article code without subartikelen, the rest in `nietOpDeWerkorder`). Without customer `terugvragen` (`ookMetOpenPunten` to continue). Audit `offerte_concept_via_ai`/`werkorder_concept_via_ai` with `via: 'plan'`.
  Read functions (`mcp/mcp-lookups.js`, no migration): `klant_details`, `prijs_voor_klant` (`webOrders.priceCart` with the customer group; scope is a list, all needed), `status_opvragen` (per kind the right of the module, `DOCUMENT_RIGHTS`) and `openstaande_debiteuren` (scope `facturen.lezen`). A read tool gives no internal fields (`note`, `internalNote`, cost price) and shows per part only what the role may.
- **Monitoring and notifications** (1.16, migration 72 `monitor_incidents`, `platform/monitoring.js` + `monitoring-notify.js` + `monitoring-checks.js` + `monitoring-routes.js`, Beheer > Systeem > Bewaking in `beheer/bewaking.js`): `createMonitor` keeps incidents (at most one open per tenant + check, unique index) and sends notification (mail via `mailerFor`, webhook and heartbeat only to public https addresses via netguard/pinned-fetch) on opening, reminder (`reminderHours`), severity up and recovery; a notification error goes in `notify_error`, never as a new incident. Setting `monitoring` (`internal`, `liveOnly`, only via `/api/admin/monitoring`; thresholds and `heartbeatUrl` only with `canUpdate`). Platform checks (database, disk, backup, update, runtime, server errors via `errorCounter` in error-report.js, Drive) are under the main tenant with scope `platform`; tenant checks (mail, Mollie, Visma, webshop, AI) per environment. `main` calls `app.locals.monitorRun` every 5 minutes (not during maintenance mode, first 2 minutes after the start skipped). Expensive external checks (mail verify, Mollie) at most 1× per hour. **A new integration gets a check in `createMonitoringChecks` (or reports directly with `monitor.report(tenantId, key, { ok, severity, message })`); notifications never contain secrets (`redact`).** Heartbeat: after every round a GET on `heartbeatUrl`, `/fail` behind it on an open platform error.
- **Minified frontend in the release image** (no migration, `hub/backend/tools/minify-frontend.js`, test `test/minify-frontend.test.js`): the separate Docker build step `frontend-build` shrinks all own `.js`/`.css` of `frontend/` with esbuild (devDependency; a native binary, **only in the build step**: the rule *no native npm modules* applies to the runtime image, which does not contain esbuild). `vendor/` and `.min.` files stay equal; names and `?v=` addresses stay equal. Tests and local runs use the readable source. The backend is not minified.
- Health: `GET /api/health` (version from `package.json`).

## Checklist voor elke nieuwe feature (without Daniël asking for it)

Database, navigation and security rules (PR #45, #46, #47) apply by default to all new code. Check them yourself before the PR and briefly state in the PR description how they are met.

**Documentation**: update `README.md` (root) if the PR changes features, modules, settings, installation or the review process; a fragment `changes/<name>.md` (notes for CHANGELOG and News) for every change in `hub/`.

**Queries** (every query is a round trip to the database):
- No `SELECT *`/`t.*`: only the columns that are needed; large columns
  (`data`, images, blobs) not in overviews, use `jsonDigest`.
- No query per line (N+1): one query with `IN (...)`/JOIN or a map in advance.
- Fetching a few rows (cart, one article)? Then no `LEFT JOIN (SELECT … GROUP BY)` over
  the whole environment, but per row via the index (e.g. `(SELECT SUM(r.qty) FROM stock_reservations r
  WHERE r.tenant_id = i.tenant_id AND r.item_id = i.id)`); the grouping fits whole lists.
- A new `WHERE`/`ORDER BY` on a growing table gets an index with
  `tenant_id` first (migration in `PG_MIGRATIONS`).
- Do not query user/tenant again per request (`req.user`,
  `withRequestCache`). Extend `test/queries.test.js` for new routes.

**Alignment of screens** (wish Daniël 2026-11-11, "this must be the standard"): every PR that touches a screen delivers neat
alignment: one grid, cards in a row of equal height without empty gaps, form fields on one line with the label above the
field and a short help text. Use the shared classes in `frontend/shared/layout.css` (`.form-grid` with `.full`/`.span-2`/`.cols-4`,
`.card-grid` + `.card`, `.form-actions`), no own margins per screen. Check the alignment at 1440 and 375 px before the PR
(decision Daniël 2026-11-11: no more screenshots in the PR or the project files, that costs too many tokens; the alignment must
still be logically right, check it with the DOM/CSS or a targeted measurement instead of with images).

**Navigation and loading** (frontend):
- Links to an item direct (`?id=…`), never via an overview; back button
  via `origin()` from `shared/common.js`.
- `api/me`/`api/config` only via `getJson` (one request per page);
  independent requests in parallel (`Promise.all`), fetch the item itself while
  the login check runs. After returning refresh with `onReturn()`.
- Scripts/CSS with `?v=<version>`; heavy libraries only load on use
  (like `excel()`). No confirmation question if nothing is lost.

**Security** (ASVS L2 + GDPR):
- Tenant isolation: every query filters on `tenant_id = req.tenantId`
  (user management via `homeOf`/`usersTenantOf`); look up ids from the URL always
  together with the tenant, never on id alone.
- Rights on the server with `requireRight(right)` (rights in
  `shared/roles.js`, `Roles.can`); the frontend only hides. A customer sees
  only own data (`customer_id`), never hours/notes/internal fields.
- Limits per visitor via `clientKey(req)` (auth.js: IPv4 address or
  IPv6 /64, based on `remoteIp`/CF-Connecting-IP behind the tunnel; 1.6.5)
  and `createRateLimiter`; every public or expensive endpoint gets one.
  `remoteIp` only for the audit log/storing the address.
- Outgoing connections to hosts entered by a tenant always via
  `netguard.publicAddress` (no SSRF to the own network).
- Writing `/api` requests: do not circumvent the `Sec-Fetch-Site` check;
  new body routes get their own `express.json({ limit })`.
- Uploads: check type on content (not on name/MIME), limit size,
  strip metadata (`inspectImage` does JPEG, PNG and WebP), store via
  `vault.sealBytes`. Frequently requested images via
  `platform/image-cache.js` (wipe on delete). Public links: store token only
  as SHA-256, send via a header (not in the URL query).
- Secrets as `type: 'secret'` in settings.js, never in logs, `audit` detail
  or frontend. Sanitize input server-side (`sanitize`), parameters always
  via `?`, never paste text into SQL.
- Tests for every new route: other tenant → 404, missing right → 403.
- A new query on a table with `tenant_id` filters on `tenant_id`; `test/tenant-filter.test.js` fails otherwise
  (real exception: reason in the PR and `node tools/tenant-filter.js --update`).
- Links to the shop in mails and SEO always via `publicBaseUrl` (web address from Beheer), never from `req.headers.host`.

## Meldingen van gebruikers (user reports)
Reports (bugs and wishes, code TAK-xxx) do not come from the admin but from colleagues who phrase things functionally and sometimes vaguely. Before building, these rules apply:
- **Translate first, then build:** turn every report into a technical task and walk the decision ladder. A wish is a problem, not a design: solve it within the existing structure, not literally as asked.
- **Does it exist already?** Then that goes back as a reaction to the report (where and how it works) and the report is rejected with that reason. Nothing is built.
- **Reject or proceed:** conflicts with the project rules (price rules, security, SaaS hold, Vue, own bookkeeping/CRM/HR, promoting pickup) = reject with reason, or put to the admin. If it touches a migration, a core file or a new module, a short spec comes first.
- **Small and targeted:** no rebuild or refactor because of a report. One report, or a bundle of related reports, per PR.
- **A bug always with a test:** first a test that shows the bug, then the fix.
- **Visual:** a new screen or other look first gets mockup options on the report; build after approval.
- **Public repo:** in PRs, commits and code only `Melding: TAK-xxxx`, never names, customer data or screenshots.
- **Hooks:** the hard bans (no new dependency, never `releases.js`) stay enforced by the guard hooks.

## Beslisladder vóór nieuwe code (decision ladder, against overbuilding, decision Daniël 2026-11-27)
Walk this ladder before writing new code and stop at the first step that solves it:
1. **Must it exist?** Does the task really ask for it? If not: do not build and say so.
2. **Does it exist in the codebase already?** Search first (map in `AGENTS.md`, `map` scout) and reuse or extend; no second copy.
3. **Can the standard library do it?** No own helper for what is built in.
4. **Can the platform or browser do it natively?** (database, HTML/CSS, Web APIs) No script for what CSS or the database can do.
5. **Can an already installed dependency do it?** Use what is there.
6. **Only then a minimal new change**, as small and simple as possible. No new dependency without a clear reason, which goes in the PR description.

Simplicity is not code golf: names, comments and readability stay per the code style. No speculative options, abstractions or settings "for later".

A new dependency in `hub/backend/package.json` gives a warning from the guardrail (`.claude/hooks/rules.mjs`, rule `nieuwe-dependency`).

## Codestijl (code style, wish Daniël 2026-10-22, applies to all code)

Daniël reads the code himself; he must be able to see what something is without searching.
`test/codestyle.test.js` (with `tools/codestyle.js`, `npm run codestyle`)
guards the first two rules for every own `.js` file (backend `src/`,
`test/`, `tools/` and `frontend/`, without `vendor/`).

- **Clear names.** Variables, parameters and functions say what is in them
  or what they do: `row`, `workOrder`, `tenantId`, `formatPrice`, not
  `r`, `wo`, `t`, `fmt`. No one-letter names, except `i`/`j` as
  counter, `x`/`y` as coordinate, `_` for an unused parameter and `$`
  as querySelector helper. No cryptic abbreviations either (`q`, `tx`, `el`,
  `cb`, `tmp`, `str`); common terms are allowed (`req`/`res` in Express, `id`,
  `url`, `db`, `pdf`). Sort functions: `(left, right) =>`. Errors:
  `catch (error)`. Namespaces/modules (`App`, `Catalog`, `Core`, `Roles`)
  stay as they are.
- **Every function a comment block** (`/** ... */`, English since 2026-12-13; existing Dutch ones stay until the file is touched) directly
  above it: what the function does (one or two sentences), per parameter
  `@param {type} name explanation` and `@returns {type} explanation` if something
  comes back. Applies to function declarations, `const name = (…) => …`,
  methods and functions in an assigned/returned object; loose
  callbacks as argument (`.map((row) => …)`, `addEventListener`) and short
  functions in an object on one line do not.
  A file starts with a short header comment: what is in it.
- **Folder structure**: one folder per module under `frontend/`, shared code in
  `frontend/shared/`. Backend per topic under `backend/src/`: `database/`,
  `beveiliging/`, `platform/` (store, settings, roles, mail, news), `beregening/`,
  `verkoop/`, `webshop/`, `uitvoering/`, `artikelen/`, `paginas/` (HTML that the server fills); in the root of `src/` only the commands
  `server.js`, `backup.js` and `paths.js`
  (`FRONTEND_DIR`, `PAGES_DIR`: never count `'..'` to the frontend yourself).
  File names in kebab-case (`invoice-pdf.js`). A new backend file
  belongs in the folder of its topic; a new topic gets its own folder.
  No loose files (screenshots, exports) in the root of the repo; those
  belong in the project files.
- `tools/codestyle-baseline.json` lists the files that have not yet been
  cleaned up; that list only gets shorter. A new file must comply immediately. If you touch a file from the list substantially, clean it up
  and remove it from the list.
- Cleaning up never changes behavior: only names and comments.
- Tests: shared helper code in `backend/test/helpers/` (`http-client.js`:
  `createClient`, `listen(app)` → `{ server, base }`, `createLogin(base,
  { password })` → `as(username, org)`; `png.js`). No own copy of
  a test client or server start in a test file. All tests comply
  with the code style since 0.68.4.

## Typecontrole (type checking, stepwise, decision Daniël 2026-11-29)

No rewrite: `// @ts-check` + JSDoc in the plain JavaScript, `tsc --noEmit` as the check (`typescript` and `@types/*` only devDependency, no build step). `tsconfig.json` is deliberately not strict (`noImplicitAny` off); `checkJs` is off, a file takes part with `// @ts-check` directly under the header comment (if only a JSDoc block of the first function is above, then at the top of the file).
- **New backend file = immediately `// @ts-check` and without type errors.** `tools/typecheck-baseline.json` lists the files that do not take part yet; that list only gets shorter. If you touch such a file substantially, put it on the pragma, fix the errors and remove it from the list. `test/typecheck.test.js` (in `npm test`, so also in CI without a separate workflow step) guards the pragma, `tsc` and the data model; locally `npm run typecheck`.
- **Data model**: `src/database/row-types.js` is generated from the schema (`npm run row-types`, `tools/generate-row-types.js`; never edit by hand, run again after every migration). Per table a `@typedef` as the app reads the row (BIGINT/NUMERIC = number, timestamp/jsonb = text, boolean = 1/0). Use `@param {Partial<import("../database/row-types").StockItemsRow>} row` (with `&` for extra columns from a JOIN), so a wrong column name gives an error.
- **Outcomes that can be an error** you type as one object with optional fields (`{ value?: X, error?: string, field?: string }`), not as a union of two shapes: the code reads `result.error` before `result.value`.
- **Express request**: `src/express-types.d.ts` adds `req.tenantId`, `req.user` etc.; if you put a new field on `req` in server.js, add it there too. A middleware in JSDoc is `import("express").RequestHandler`, not `Function`.
- Order of the rollout: data model and core storage (done) → API routes (done) → the rest; the list in the baseline decides what still has to be done (now mostly `server.js`, `store.js` and the `storefront-*` files, whose browser scripts need DOM types).

## Harde regels (hard rules)

- **Structure check** (Daniël 2026-11-29): run `/structuurcheck` at every big milestone (e.g. a release with migrations, a new module or before go-live), and raise structural improvements (type checking, architecture, tests, management) yourself as the project grows.
- **All URLs in the frontend relative** (`css/app.css`, never `/css/...`),
  so the app also works under a path prefix behind a reverse proxy. No CDNs:
  vendor files locally in `frontend/<module>/vendor/` (test checks this for all pages).
- Frontend uses plain `<script>` tags (no ES modules), so
  `index.html` also works via `file://`.
- No native npm modules (multi-arch: aarch64 + amd64, image is built on the host).
- UI text, changelog and user-facing docs in **Dutch**; code comments, internal docs and instruction files in English (see *Language policy*).
- Exports: **Excel (.xlsx), no CSV**, unless explicitly asked otherwise.
- No model names/IDs in commits, PRs, code or docs.
- **Webshop not live yet**: do not let it be indexed (no web address in Beheer > Webshop > Betalen, no release of robots/sitemap) until Daniël reports go-live; the findability functions (see *Vindbaarheid*) do stay. No hidden text for bots (cloaking).
- **AI keys**: every tenant uses its own AI key; never the Claude subscription or a setup token for AI functions in the app (the Claude reviews in CI are the only exception).
- Prices in `frontend/beregening/js/catalog.js` are indicative placeholders.
- **No `SELECT *` or `t.*`** in the backend; `test/queries.test.js` checks that.
- **Never `pkill -f`** in the cloud sandbox; stop a test server with
  `kill $(lsof -ti tcp:3300)`.

## Lokaal draaien en testen (running and testing locally)

```sh
cd hub/backend && npm install
DATABASE_URL=postgres://… DATA_DIR=/tmp/bp PORT=3300 node src/server.js   # http://localhost:3300/app/ -> create first admin
TEST_DATABASE_URL=postgres://… npm test                                   # node --test against PostgreSQL
```

Docker is not available in the cloud sandbox; CI (`ci.yml`) builds and
smoke-tests the image for amd64 and arm64. Playwright/Chromium is ready
(`$(npm root -g)/playwright`, browsers in `/opt/pw-browsers`).

## Graphify (code graph for threads, decision Daniël 2026-12-11)
Exception to "no third-party tools": Graphify (`graphifyy`, pinned version in `.claude/hooks/graphify-start.sh`) builds a knowledge graph of the code. It runs only as a session aid (SessionStart hook, ~25 s, no model, no key; the install fetches uv and graphifyy from PyPI, pinned version, no hash check; the hook skips CI (`GITHUB_ACTIONS`)); it is not in the image or the app.
- `graphify def NAME`, `graphify callers NAME`, `graphify importers FILE`, `graphify outline FILE`, `graphify query "question"` give file:line without broad greps. A `graph-miss` or empty answer: fall back to `rg`.
- **Scope** (Daniël 2026-12-16): the graph leaves out frozen `hub/` except `hub/backend/src/webshop`, `platform/host-tasks.js` and the shop tests (`.claude/graphifyignore-hub.txt` → `hub/.graphifyignore`, ignored by git). `GRAPHIFY_HUB=1` before the SessionStart hook puts all of `hub/` back (use when porting old behaviour). Graph ~19% smaller (44.3 → 35.9 MB json).
- `graphify-out/` is in `.gitignore` and never committed (9.7 MB per version, rebuilds in ~12 s). After big changes: `graphify update .`.
- **Steering**: `.claude/hooks/graphify-guard.sh` (PreToolUse on Bash|Grep and Read|Glob, plus SessionStart `compact`) gives a hint with the graph hits on a search (`graphify hook-guard`). Only a hint, never blocks and runs next to `guard.mjs` (a deny wins there); silent without graph or in CI. Test: `.claude/hooks/graphify-guard.test.mjs`. No `graphify claude install` (it writes an absolute path and its own CLAUDE.md section).
- **Docs**: `.md` is structurally in the graph (without model); `graphify section "<heading>"` prints one section instead of the whole file (works only on real headings `#`, not on bold bullets). Paid extraction (`graphify extract`) only after Daniël's OK.
- **Measurement** (2026-12-11, `graphify/meting-2026-12-11.xlsx` in the project files): ≈95% less context output over 7 representative search tasks; `importers` is a tie.
