# Key policy for the master key (H-12, step 1)

The master key (`secrets/master-key` in `/opt/apps/aquatech` on apps01, uid 1000, mode 400) encrypts the database dumps of the nightly backup (`pg-backup.sh`), the servertaak backups (`ops/servertaken/back-up-lib.sh`) and the final dump of the old schema `aquatech` (servertaak 0014). **Without the key all of these are unreadable.**

## Where copies live
| Place | Purpose | Who |
|---|---|---|
| `secrets/master-key` on apps01 | used by the backup scripts | only uid 1000 and root |
| Password vault | recovery after losing the server | Daniël and at least one second, trusted person (see the incident runbook) |
| `app_key` of the new stack (`/opt/aquatech-hub/hub-prod/secrets/app_key`) | Laravel encrypts stored secrets and sessions with it; without this key they are unreadable after an emergency restore (`docs/noodherstel-nieuwe-stack.md`) | password vault, same people as the master key |
| Nowhere else | not in the repo, chat, `.env`, mail or Drive | |

Compare `sha256sum secrets/master-key` with the copy in the vault after every change (via a server task, never a loose command).

## New stack: which keys exist
| Key | Where | What breaks on loss |
|---|---|---|
| `app_key` (Laravel) | `secrets/app_key` | stored secrets and sessions unreadable; password vault |
| `db_app_password`, `db_migrate_password` | `secrets/` | only reset (new passwords in database and secrets, then restart) |
| backup key (HMAC and encryption of dumps) | derived from the master key | a dump without `.hmac` or with another key is not restored |

The old `legacy_master_key` was removed with the old app (servertaak 0013, Melding: TAK-0201). Replacing `app_key` needs a re-encryption step (not built yet): treat a leak as in the steps below.

## Rules
- The key is never in the same backup as the data it protects. Backups on Google Drive are encrypted; the key is not.
- Check for every new backup method that it does not copy the key along with the data.
- Access to the Proxmox host, apps01 and the vault only with two-factor authentication.

## Half-yearly check
Every half year, and after every change of a key: open Beheer > Systeem > Back-ups > Overzicht, card "Sleutels voor herstel", and compare both fingerprints (12 characters) with those noted in the vault next to the keys. The card shows how a key becomes a fingerprint; the keys themselves never leave the server or the vault.
The weekly restore test at home (servertaak 0022) proves the app key for real: put the key from the vault on that VM once with `0022-hersteltest-proxmox.sh --app-sleutel-zetten`.

## On a suspected leak
1. Establish what leaked (copy, data folder, laptop, backup) and record time and source.
2. Treat it as a data breach: report within 72 hours, see `docs/incidentdraaiboek.md`.
3. As long as there is no re-encryption tool (step 2) the key cannot be replaced safely. Measures now: replace all external secrets (Mollie key, mail password/Graph secret, reconnect Visma, AI keys, reconnect Google Drive), have passwords changed, and consider the old backups exposed.
4. Test restoring with the copy from the vault (restore test `ops/servertaken/0007-hersteltest-back-up.sh`, or `0009-back-ups-beheren.sh --noodherstel` on a throwaway VM, see `docs/noodherstel-nieuwe-stack.md`) at least once a year.

## Step 2 (not built yet)
A key version as prefix in every encrypted field and a re-encryption command that moves everything over in one transaction, tested with the restore test. Only build it when the VPS move is planned or on a real leak.
