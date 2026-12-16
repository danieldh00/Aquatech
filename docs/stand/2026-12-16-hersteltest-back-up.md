# Weekly restore test of the back-up (TAK-0059)

## What is built

- Servertaak `0007-hersteltest-back-up.sh hub-prod [--installeren]` (`ops/servertaken/`). It restores the newest `hub-*.dump.enc` into a throw-away postgres (same image as production, memory limit, internal network without outbound access, storage that disappears with the container), compares tables, migration count and row counts with production (margin 25% or 20 rows), checks users and migration history, and starts a throw-away app (`php artisan migrate:status`) on the restored database. A failing HMAC, a wrong key, restore errors, an unhealthy production database, a dump older than a week or an app that does not start give `mislukt`. Deviations (older migration state, missing tables, row counts, a missing `.hmac`, a dump older than 36 hours) give `waarschuwing`.
- The result is `hersteltest.json` in `/opt/aquatech-hub/hub-prod/backups` (root:82, 0640): the folder servertaak 0005 already mounts read-only in the app. Servertaak 0005 leaves that file alone (it only mirrors dump names).
- `--installeren` sets `hub-hersteltest.timer` (Sunday 03:30, Persistent) and runs once.
- App: `Backups\RestoreTest` reads and sanitizes the file (never trusts it: size limit, no symlink, known states only, timestamps and counts validated). `GET /api/admin/backups` has a new field `restore_test` (null when it never ran). Beheer > Systeem > Back-ups has a card "Hersteltest van de back-up" with the state, the last run and the checks.
- Monitoring: new check `hersteltest` (hourly): error on `mislukt`, warning on `waarschuwing`, warning when the last result is older than 9 days, skipped while the task never ran.
- Tests: `ops/servertaken/tests/0007.test.sh` (fake docker, real openssl), `BackupsTest` (3 new), `MonitoringTest` (counts), `BackupsView.spec.ts`.

## For Daniël

Run the fixed servertaken command once after the merge; it applies 0007 with `--installeren`. The first result appears in Beheer > Systeem > Back-ups.

## Not built

- A "Nu testen" button (needs a request file the host script trusts; the weekly timer and a manual `systemctl start hub-hersteltest.service` cover it).
- A row-level app check beyond `migrate:status` (login as admin on the restored data); the old app's test did that.
