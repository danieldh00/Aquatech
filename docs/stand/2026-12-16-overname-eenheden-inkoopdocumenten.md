# Takeover: own units, PO documents, PO line fields (TAK-0098 part 4)

- Done: own units from old `stock_units` (once more on live via `units_retried_at`); PO supplier PDFs and line manufacturer name/note via `LegacyPurchaseOrderExtras` in `inkoop:import-oud --auto` (once, waits for LEGACY_MASTER_KEY_FILE for the PDFs). Live gets it at the next start, no servertaak.
- Stock layers 44 | 43: by design only open layers come over (ADR 0037); not changed.
- TAK-0098 is complete after this PR and the earlier parts (counts PR 956, category rules, history).
