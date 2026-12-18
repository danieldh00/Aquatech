# ADR 0157: Queue for long work, trusted proxy headers and CORS

**Status:** valid · **Decided by:** the builder (TAK-0189, TAK-0190, 2026-12-18, audit new stack 1.96.8 findings S-02, S-07,
S-09, T-07, T-08) under Daniël's standing rule "don't wait, pick the advised option" · **Extends:** ADR 0019 (mail via
the queue), ADR 0115 (Google Drive copy), ADR 0116 (Bewaking)

## Why
- One database queue worker with `retry_after` 90 s ran jobs of up to 3600 s (Drive check/fetch): such a job was handed
  out a second time while it still ran, and a long job held up password and order mails.
- The scheduler ran the hourly Drive copy, the Drive check and `visma:sync` in its own process, in sequence: a slow
  round delayed Bewaking and the heartbeat.
- Laravel trusted every X-Forwarded-* header of the web container, and nginx passed the client's X-Forwarded-Host
  (and -Port/-Prefix) on: a forged header could change the host of generated links.
- The default CORS config answered every origin on `/api/*`.

## Decision
- **Two queue connections on the same `jobs` table.** `database` (retry_after 90 s) for mail and short jobs;
  `database_long` (queue `long`, retry_after 3900 s) for Drive copy/check/fetch, AI lookups and Visma rounds
  (`App\Support\Queue\LongQueue`). The `queue` container runs one worker per connection (entrypoint), so no compose
  or server task change is needed. Every queued class sets `$tries` and `$timeout` below retry_after of its
  connection; `QueuedJobConventionsTest` enforces this.
- **Failure handling stays central**: every failed job lands in `failed_jobs`, in the Logboek (`LogFailedJob`) and in
  Bewaking. A class adds its own `failed()` only when it leaves state behind (lookup rounds, reminders, returns); a
  `failed()` that only logs again is not added.
- **Drive jobs are `ShouldBeUnique`** (lock = timeout); the scheduler only dispatches them (Drive check only when due),
  `visma:sync` runs in the background. The scheduler process itself never waits on long work.
- **Proxy headers:** Laravel trusts only X-Forwarded-For and X-Forwarded-Proto (both set by nginx); host, port and
  prefix always come from the request. nginx no longer passes a client X-Forwarded-Host, -Port or -Prefix on.
  `TRUSTED_PROXIES` in compose = the private Docker ranges instead of `*` (takes effect with the next ops checkout).
- **CORS only for the AI connection** (`api/mcp`, `api/oauth/*`: bearer tokens, credentials off, any origin). Every
  other API address answers without CORS headers.
- **Composer advisories**: patch updates within the same major (Symfony 7.4.27, serializer 8.1.15, Guzzle 8.8.1);
  `composer audit --locked` runs in CI (separate workflow PR).

## Rejected
- Redis/Horizon (out of scope of the melding; one more service to run).
- A separate compose service for the long worker: needs a server task and an ops checkout; the entrypoint does the
  same with the image that rolls out by itself.
- Symfony 8 for all components: major upgrade without need; the advisories are fixed in 7.4.27.
