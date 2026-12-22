---
titel: Veiliger updaten en herstellen op de VPS
---

## Nieuws
- [beheer] Op de VPS maakt een update nu eerst een back-up en probeert de databasewijzigingen op een kopie; gaat dat mis, dan verandert er niets.
- [beheer] Na gegevensverlies op de VPS kan de database terug tot het laatste WAL-bestand op Google Drive, niet alleen tot de back-up van de nacht ervoor.
- [beheer] De wekelijkse hersteltest thuis loopt niet meer vast op de limiet van 60 aanvragen per minuut en test met de versie die in productie draait.
- [beheer] Een kopie van productie op de ontwikkelomgeving kan geen echte mail meer versturen; inlogsessies en tokens uit productie worden altijd gewist.

## Changelog
Melding: TAK-0329, TAK-0330 (audit 1.101.2).

- `0002-stack-bijwerken.sh`: pre-update backup + migration dry run for every stack with backups (`DB_MODE=bestaand`, `hub-prod`, or `BACKUP_HOME` in `.env`), was only `DB_MODE=bestaand`.
- `0001-stack-aanmaken.sh`: a new stack follows channel `master` (no `stable` tag is published), so disaster recovery of `hub-prod` can pull images.
- `0009-back-ups-beheren.sh --noodherstel-wal <folder>`: scripted restore from base backup + WAL for `DB_MODE=eigen`, with rollback to the kept data. Fix: the decrypted backup stayed in `<stack>/.herstel-*` after a restore (EXIT trap used function locals).
- `0022-hersteltest-proxmox.sh`: waits and retries on 429 (`Retry-After`), runs the migrations with the image of the build production reports (`production.build` in `GET /api/backups/latest`), cosign-verified and pulled by digest, never a stale local copy. `lib.sh`: shared `cosign_digest` and `install_cosign`.
- `0021-wal-archief-vps.sh --diagnose`: fingerprint of the master key.
- `compose.yaml` passes `MAIL_SETTINGS_WIN`; `compose.uitgang-dicht.yaml` switches the copied mail settings off; `0017` sets `MAIL_SETTINGS_WIN=false`, always wipes `oauth_grants`, `shop_sessions` and the settings `healthApi`/`backupPullApi`, and deletes the copy after use; `0020` skips copied token hashes and deletes archive + key.
- Host task 039 puts the servertaken of hub-prod on the fixed commit. Docs: noodherstel runbook, `docs/vps-develop.md`, ADR 0166 corrected.
