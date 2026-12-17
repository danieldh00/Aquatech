# Stand 2026-12-17: backup schedule, restore and full-system restore test
Melding: TAK-0182 · ADR 0156

Done: servertaak 0009 (weekly full + daily incremental physical backups with PostgreSQL 17, full restore with safety backup and rollback, read-only source schema for single records), servertaak 0007 rewritten (full system in separate containers without internet, timed steps, history of 52 runs), host task 032 installs both. App: schedule, back-up now, test now, restore sources (server, chains, uploads in pieces, Google Drive fetch in the queue), full restore (password + TERUGZETTEN), record restore (search, compare, restore with lines), restore test steps/history in screen and Excel, Bewaking warns on a skipped test.

Open: run host task 032 on the server (servertaken list in the app); first real full restore and restore test on production hardware to measure time-to-live; layout of the new cards checked only by DOM/CSS reasoning, not with Playwright.
