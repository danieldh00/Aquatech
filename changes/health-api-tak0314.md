---
titel: Beveiligde health-API voor de statusmonitor
---

## Nieuws
- [beheer] Beheer > Systeem > Bewaking heeft een kaart Health-API: maak daar een token aan voor de statusmonitor van het dashboard. Het token wordt één keer getoond; de app bewaart alleen een vingerafdruk (hash).
- De mobiele app controleert op een nieuwe versie via een adres waarvoor je ingelogd moet zijn.

## Changelog
- New secured health API, contract v1 (Melding: TAK-0314, ADR 0163): `GET /health` and `GET /health/logs` with a bearer token (SHA-256 hash only, `hash_equals`, 60/min, empty 401), checks database, queue, scheduler heartbeat, disk and open Bewaking errors; urgent log store `health_log_entries` (migration 0651) filled by a Monolog handler, scrubbed, pruned to 30 days / 5,000 entries.
- Token screen: card Health-API in Beheer > Systeem > Bewaking (`GET|POST /api/admin/health-token`).
- The public `GET /api/health` is gone: the mobile app reads `GET /api/release` (signed in), the fixed server command `php artisan health:version`, the smoke tests `/health` with secret `HEALTH_API_TOKEN`.
