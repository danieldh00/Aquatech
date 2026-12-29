# Bewaking en meldingen
The app checks itself (database, disk, backups, mail, integrations) and notifies admins by mail or webhook, with incident history.
Where: frontend/src/views/BewakingView.vue, backend/app/Domains/Monitoring/
ADR: 0116

Check `koppelingen-opgeruimd` (Melding: TAK-0199): counts the links that migration 0646 cleaned before adding foreign keys (a link to a work order, web order, quote or plan that no longer existed). Every cleaned row is kept in the table `fk_orphans` (whole row of a deleted reservation, old value of an emptied link) so it can be traced and put back by hand. Warning for 14 days after the cleaning, then an information line; none = ok.

Check `containers` (Melding: TAK-0311): the update timer (servertaak 0002, every 15 minutes) writes the restart count and out-of-memory flag of every compose service into status.json (`containers`, lib.sh `container_health_json`); the app cannot see Docker itself. A restart since the previous round is a warning, one after out of memory an error; the next round without a new restart closes it. A container recreated by an update starts at 0 again, which is no restart.

Scheduler order (Melding: TAK-0311): the `bewaking` round is the first schedule in routes/console.php, so a slow round in the same minute never delays the checks and the heartbeat (ScheduleOrderTest).

Health API (Melding: TAK-0314): the card **Health-API (statusmonitor)** on this screen makes or replaces the bearer token of `/health` and `/health/logs` for the owner's dashboard; open Bewaking errors make `/health` `degraded`. See docs/features/health-api.md.

Check `wachtrij`: a job that waits longer than the threshold is an error. A job on the queue for long work may wait longer while that worker is busy (a Drive copy takes up to an hour); it is reported once nothing there has been picked up within retry_after (Melding: TAK-0337).

Host status (Melding: TAK-0386): the checks run in the `scheduler` container, which mounts `update/status` read-only in both compose files (guard: `ops/servertaken/tests/compose-bewaking.test.sh`, smoke test). Without that mount every host check (disk, containers, WAL, backup schedule) was skipped without a word.

Check `wal-archief` on the shared database server (apps01, no `wal.json`): reads `wal-archive.json` and `pitr-test.json`, handed on every 15 minutes by servertaak 0009 `--timer`. Archiving off or failing, a status older than 60 minutes, no base backup for 36 hours or a failed trial restore = fout; no trial for 9 days = waarschuwing.

History: `next` is an opaque cursor (moment and id), so incidents of the same second are not skipped at a page border.
Backups (Melding: TAK-0527): `hersteltest` judges the last run of every kind (dump, chain, base + WAL), so a failed dump test is not hidden by the test after it. `fysieke-back-up` is an error when servertaak 0009 has not reported for 150 minutes (a backup may take two hours) and a warning when the last full backup is older than 8 days; disk figures of a silent task are not used. `wal-archief` warns when the newest base backup is older than 9 days.
Check `mail` warns from 30 days before the Microsoft 365 secret ends (Melding: TAK-0527).
Check `database-grootte` (Melding: TAK-0539): the size of the database and its largest tables, with a warning when a table over 50 MB grew by more than half within a month.
Check `serverbestanden` (Melding: TAK-0539): a warning when the files in the checkout on the server are older than the app that runs there (`opsBehind` in status.json, `ops_behind` in lib.sh). The way out is `aquatech-servertaken bijwerken`. A server that follows `develop` never warns.
Check `voorraad-klopt` (Melding: TAK-0543), once a day: the stock against its movements, against its purchase layers, and reservations of closed orders and work orders. A warning names at most ten articles per kind; nothing is corrected automatically. Where: `Stock/StockConsistency.php`.
Check `microsoft-inloggen` (Melding: TAK-0574): warns from 30 days before the client secret for signing in with Microsoft ends; an unknown day only shows on the screen itself. Skipped when the link is not set up.
