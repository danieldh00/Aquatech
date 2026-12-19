# Old schema dropped, host scripts rebuilt for the new stack (TAK-0204, TAK-0205)

## Wat er staat
- Servertaak 0014 (host task 035): verified encrypted final dump of schema `aquatech`, then `DROP SCHEMA aquatech CASCADE` in one transaction; refuses on dependent objects or open sessions of the old roles. Test: `ops/servertaken/tests/0014.test.sh`.
- `pg-backup.sh`, `wal/pitr-restore.sh`, `wal/wal-setup.sh` work without the old app; `servertaken.sh` has `status`, `update`, `migraties`, `pitr-test`, `pitr-herstel` for hub-prod. Old-app scripts, units and tests removed. ADR 0160.
- `.claude/hooks` has no `hub/` rules left.

## Wat nog niet
- The compose files in `deploy/apps01/` still describe the old service `aquatech` (profile `oude-app`, off); harmless, removed when the server moves to the VPS.
- `ops/servertaken/0006` and `0002` comments still mention `update.sh` as historical reference.

## Handwerk voor de eigenaar
- Run the fixed command `aquatech-servertaken` on the Proxmox host once after the merge (host task 035; needs 034 done). It ends with a PITR trial restore.
