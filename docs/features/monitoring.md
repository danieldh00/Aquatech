# Bewaking en meldingen
The app checks itself (database, disk, backups, mail, integrations) and notifies admins by mail or webhook, with incident history.
Where: frontend/src/views/BewakingView.vue, backend/app/Domains/Monitoring/
ADR: 0116

Check `koppelingen-opgeruimd` (Melding: TAK-0199): counts the links that migration 0646 cleaned before adding foreign keys (a link to a work order, web order, quote or plan that no longer existed). Every cleaned row is kept in the table `fk_orphans` (whole row of a deleted reservation, old value of an emptied link) so it can be traced and put back by hand. Warning for 14 days after the cleaning, then an information line; none = ok.

Check `containers` (Melding: TAK-0311): the update timer (servertaak 0002, every 15 minutes) writes the restart count and out-of-memory flag of every compose service into status.json (`containers`, lib.sh `container_health_json`); the app cannot see Docker itself. A restart since the previous round is a warning, one after out of memory an error; the next round without a new restart closes it. A container recreated by an update starts at 0 again, which is no restart.

Scheduler order (Melding: TAK-0311): the `bewaking` round is the first schedule in routes/console.php, so a slow round in the same minute never delays the checks and the heartbeat (ScheduleOrderTest).

Health API (Melding: TAK-0314): the card **Health-API (statusmonitor)** on this screen makes or replaces the bearer token of `/health` and `/health/logs` for the owner's dashboard; open Bewaking errors make `/health` `degraded`. See docs/features/health-api.md.

Check `wachtrij`: a job that waits longer than the threshold is an error. A job on the queue for long work may wait longer while that worker is busy (a Drive copy takes up to an hour); it is reported once nothing there has been picked up within retry_after (Melding: TAK-0337).
