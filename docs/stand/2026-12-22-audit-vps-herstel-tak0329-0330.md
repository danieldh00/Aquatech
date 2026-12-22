# Audit 1.101.2: safe updates and restore on the VPS, safe production copy (Melding: TAK-0329, TAK-0330)

1. **What is there:** the four high findings of the audit of 1.101.2 and their related points.
   - 0002 makes the pre-update backup and migration dry run on every stack with backups (also `DB_MODE=eigen` with `BACKUP_HOME`).
   - 0001 gives a new stack channel `master`; `stable` is not published.
   - 0009 `--noodherstel-wal <folder>`: restore from base backup + WAL with rollback; the leak of the decrypted backup after a restore is fixed.
   - 0022: retries on 429, tests with the signed image of the production build (`production.build` in the pull API).
   - Production copy on develop: `MAIL_SETTINGS_WIN` passed and off, tokens/grants/sessions always wiped, copy files deleted after use. ADR 0166 text corrected.
   - Host task 039 `039-servertaken-audit-herstel` puts the servertaken of hub-prod (apps01) on the fixed commit.
2. **What not yet:** a fixed starter for the VPS and the Drive check before 0010 prunes (TAK-0335); the WAL restore is tested with a fake Docker only, the first real run is the practice run below; 0017/0020 have no end-to-end test (guards and static checks only).
3. **Choices of the builder:** closed egress also switches the mail settings off in the compose file, so the running develop copy is covered at its next update without a new copy; 0022 falls back to `master` when production reports no build, never to an unsigned or local image (`IMAGE_SIGNATURE=off` is the explicit way out); the WAL restore keeps the old data in a volume instead of deleting it.
4. **Manual work for the owner:** run the fixed command on the Proxmox host (task 039). On the VPS and the home VM: move the checkout to the merge commit (0001 with the new SHA, then `0002 --force`; on the home VM `git checkout` + `0022 --installeren`, which installs cosign). Practise `--noodherstel-wal` once on a throw-away VM and note it in `docs/noodherstel-nieuwe-stack.md`.
