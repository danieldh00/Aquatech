# Phased-out articles (TAK-0589)

- Built: checkbox "Uitlopend" per article and sub-article with bulk edit, filter and warnings; no purchase proposals; no orders or quotes above the free stock; label in the shop; archiving and restoring by the app; 301 for what is gone. How it works: `docs/features/phase-out-articles.md`, choices: ADR 0187.
- Checked for two things at once with real parallel processes on one database (three selling, picking and cancelling, one booking stock, one settling, all without a pause, two runs of 15 seconds): no deadlock, no order above the stock, no negative stock, and in the end exactly the sold-out articles were in the archive.
- Migration 0682 adds two columns with a default; nothing changes for existing articles.
- Owner: nothing to do.
