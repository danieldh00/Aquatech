# Achtergrondtaken (wachtrij en scheduler)
Mail and other work runs in the background on the database queue; long work has its own worker so mail never waits, and the scheduler never runs long work itself.
Where: backend/config/queue.php (`database`, `database_long`), backend/app/Support/Queue/LongQueue.php, backend/routes/console.php, ops/docker/app/entrypoint.sh (role `queue`: two workers), backend/tests/Feature/Fundament/QueuedJobConventionsTest.php
ADR: 0019, 0157

Every queued class sets `$tries` and `$timeout` below retry_after of its connection (test). Long work (Drive copy/check/fetch, AI lookups, Visma rounds, the scheduled Mollie and GO! rounds) goes on `LongQueue::connection()`. Drive jobs and scheduled rounds are unique. A new scheduled round that calls an outside service is a job on that queue or a command with `runInBackground` (ScheduleOrderTest); only Bewaking calls out from the scheduler itself, because it must also report a queue that stands still. A failed job lands in failed_jobs, the Logboek and Bewaking.
