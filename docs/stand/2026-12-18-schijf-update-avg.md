# Disk space, safe updates, GDPR erase over all domains (TAK-0186, TAK-0187, TAK-0188)

1. **What is there:** backups and the restore test check free space first and skip (`overgeslagen`) instead of filling
   the disk; servertaak 0010 frees space with a fixed retention and keeps it with a daily timer; Bewaking warns below
   25% free on the host and on a failed or skipped scheduled backup. Updates of production make (or reuse) a backup and
   run the new image's migrations on a throw-away copy first; failure stops before anything changes. Disaster recovery:
   `0009 --noodherstel <file>` + runbook `docs/noodherstel-nieuwe-stack.md`. GDPR erase/export covers quotes, work
   orders, service requests, plans, webshop and invoices, with a convention test for new tables.
2. **What not yet:** the runbook was not yet walked through on a real throw-away VM (covered by the weekly restore test
   and the 0009 test; table in the runbook for the yearly practice). The dry run copies schema `hub` only: a future migration
   that reads the old app's schema `aquatech` would fail on the copy and stop the update (none does today; for such a
   release set `MIGRATION_DRYRUN=off` for that one update).
3. **Builder choices (ADR 0158):** dry run only for production (`DB_MODE=bestaand`) and not on a first install; a backup
   younger than an hour is reused; failed dry run marks the images failed so the timer does not make a backup every
   quarter hour; 0010 deletes only old copies in fixed numbers and never runs a host-wide Docker prune.
4. **Manual work for the owner:** run the fixed servertaken command (task 033): it shows what goes, frees the space and
   installs the timer. Put `app_key` of hub-prod in the password vault next to the master key (`docs/sleutelbeleid.md`).
