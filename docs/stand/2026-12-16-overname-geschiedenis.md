# Takeover: plan history, AI usage, audit log (TAK-0098 part 3)

- Done: `historie:import-oud` (Settings/Console) with `LegacyHistoryImport`; runs once at container start after staff and plans, so live gets it at the next start without servertaak. Same ids, a rerun adds nothing.
- Choices: plan history rows without plan or with an unknown action are skipped (counted); audit events keep the old name as `oud.<action>`; AI usage drops status/duration/detail (no columns here).
- Follows (TAK-0098): own units, missing stock layer, purchase order documents, backfill of PO line supplier name/note.
