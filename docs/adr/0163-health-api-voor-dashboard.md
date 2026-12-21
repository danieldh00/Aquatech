# ADR 0163: Secured health API for the owner's dashboard

Status: accepted (2026-12-21). Melding: TAK-0314. Replaces the public `GET /api/health` (TAK-0183).

## Context
The owner's dashboard checks every application every 15 minutes and turns urgent log entries into tickets, through a
fixed contract (v1): `GET /health` and `GET /health/logs` with a bearer token. The app had a public `/api/health`
(`ok`, `version`, `maintenance`) that the mobile app, the update watcher and the smoke tests read, and urgent errors
only in the Logboek.

## Decision
1. `/health` and `/health/logs` on the public origin; nginx hands them to `/api/health` and `/api/health/logs`
   (`backend/app/Domains/Monitoring/Health`). The old public answer at `/api/health` is gone: that address is the same
   secured endpoint.
2. Token: 32 random bytes as hex, made in Beheer > Systeem > Bewaking (card Health-API, right `beheer`), shown once.
   Only its SHA-256 hash is stored (setting `healthApi`), compared with `hash_equals`. A copy of the hash on the storage
   volume, kept in step with the setting, lets the API answer while the database is down.
3. Limit: 60 calls a minute per client in the file cache (storage volume), not the database cache, for the same reason.
   Calls with the right token and all other calls have separate buckets (the client IP comes from `CF-Connecting-IP`
   via nginx), so junk calls cannot use up the dashboard's limit. 401 is empty and the same for every cause.
4. Checks: database (`select 1`), queue (oldest waiting job, backlog), scheduler heartbeat (written every minute), free
   disk on storage (Bewaking thresholds), open Bewaking errors (covers mail, payments, Visma, DPD, back-ups without
   calling outside services). Always HTTP 200; `down` only for the database and an almost full disk.
5. Logs: a Monolog handler (tap on the `single`, `daily` and `stderr` channels) copies `error` and higher into
   `health_log_entries` (migration 0651, RLS), scrubbed first; `seq` is the cursor. Pruned hourly to 30 days and 5,000
   entries. Default `min_level` is `critical`.
6. The mobile app reads the release from `GET /api/release` (signed in only); the fixed server command from
   `php artisan health:version`; the smoke tests from `/health` with secret `HEALTH_API_TOKEN`.

## Consequences
- The release number is no longer public. The smoke tests skip the version wait until `HEALTH_API_TOKEN` is set and
  the workflow passes it on (separate workflow PR).
- Unhandled exceptions are logged at `error`, so the dashboard sees them only with `min_level=error`.
- Certificate expiry is not checked: TLS ends at Cloudflare, the app cannot see the certificate.
