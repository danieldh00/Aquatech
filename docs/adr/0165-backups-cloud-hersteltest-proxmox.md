# ADR 0165: Back-ups in the cloud, restore test on the home Proxmox

Status: accepted (2026-12-21), builds on ADR 0114, 0115, 0156, 0164. Decision of Daniël, 2026-12-21: after the move to
one VPS the server keeps at most one day of back-ups locally, everything older lives in the cloud, and the restore test
runs on his own Proxmox environment instead of on the production machine.

## Context
On apps01 everything is local: nightly dumps (7 kept, `0010`), a weekly full + daily incremental physical chain (`0009`),
WAL archiving, and a weekly full-system restore test (`0007`) that starts a second copy of the whole stack next to
production (1.5 to 2.5 GB extra memory, a lot of disk). The Google Drive copy (ADR 0115) already uploads the nightly
dumps with their `.hmac` and prunes by `keep_days`. A single 4 GB VPS has no room for the restore test, and local copies
on the machine that fails do not protect against losing that machine.

## Decision
1. **Cloud = the existing Google Drive copy.** It holds the nightly encrypted dump + `.hmac` of the last `keep_days` days
   (default as set in the app, newest 3 always stay). No second storage service, no new dependency.
2. **Local = one day.** On the VPS `KEEP_HUB_DUMPS=1` (new `.env` setting read by `0010`; today fixed at 7). The dump of
   last night is the buffer between making it and the Drive upload; a failed upload stays visible in Bewaking
   (`fysieke-back-up`, Drive check).
3. **Physical chain and WAL are not used on the VPS** (`BACKUP_CHAIN=off` in `.env`; `0009` then only runs the dump
   and the restore requests). Recovery point is the last nightly dump (at most 24 h of data); the TransIP snapshot of the
   subscription is the second layer for a whole-machine loss. If a smaller recovery point is needed later, WAL shipping to
   the cloud is a separate decision. **This is a step back from point-in-time recovery on apps01: confirmed by Daniël
   before it is built (decision card).**
4. **The restore test runs on the Proxmox** (a small VM with Docker, no inbound connection from the internet): a new
   task `0016-hersteltest-proxmox.sh` PULLS the newest dump from the production app, restores it into a throwaway
   `hub-hersteltest` project with the production images (compose.hersteltest.yaml, internal networks only), runs the same
   smoke checks as `0007` and reports the outcome back. Nothing connects from the VPS to the home network.
5. **Pull API** (same pattern as the health API, ADR 0163): `GET /api/backups/latest` (newest dump + `.hmac`, streamed
   from the read-only `/backups` mount) and `POST /api/backups/restore-test-result` (the `hersteltest.json` document),
   both with a dedicated bearer token made in Beheer > Systeem > Back-ups (shown once, SHA-256 hash stored, 60 calls a
   minute). The token can do nothing else. The result lands in the same place `0007` writes today, so the Hersteltest
   tab, the Excel export and the Bewaking check `hersteltest` keep working; a missing result for more than 9 days warns.
6. **The master key must be on the Proxmox** to decrypt the dump (key policy, `docs/sleutelbeleid.md`: the Proxmox host
   is already a listed place, 2FA required). The key is never sent through the API and never in a backup.
7. `0007` stays for apps01 as long as it runs there; on the VPS its unit is not installed.

## Consequences
- Production no longer needs the headroom of a second stack: one 4 GB VPS is enough (ADR 0164).
- Restoring after losing the VPS needs the Drive copy plus the master key from the vault, as in the noodherstel runbook.
- If the home connection or Proxmox is down, the test is late (the 9-day warning), not production.
- Build order, one PR: (a) `KEEP_HUB_DUMPS`/`BACKUP_CHAIN` in `0010`/`0009` with tests; (b) token + the two API routes
  with tests (401/403/422, tenancy, rate limit); (c) `0016` + `compose.hersteltest.yaml` reuse + Proxmox runbook;
  (d) feature doc `docs/features/backups.md` and the Beheer text.
