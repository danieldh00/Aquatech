# Audit findings in invoices, returns and quotes (TAK-0523, TAK-0524)

**Done**
- TAK-0523: D-004, D-014, D-015, D-025, D-026, D-027, D-042, D-048, D-102, D-103, D-118, D-133, D-137, D-163, D-164, D-207, D-336.
- TAK-0524: D-010, D-016, D-017, D-064, D-065, D-100, D-136, D-138, D-155, D-156, D-157, D-158.
- Every fix has a test that failed on the old code. No migration.
- `docs/WERKWIJZE.md` follows the project instructions of 2026-12-28 again.

**Choices**
- One definition of the open amount (`OpenAmount`); ADR 0119 is adjusted for the KPI.
- Changing at the same time: a fingerprint of the content instead of `updated_at`, because a link, a mail or a payment also touches the row. A caller without a fingerprint saves as before.
- Leaving a quote waits for the save; the question comes only when saving is impossible.

**Not done**
- A discounted quote order in several deliveries keeps the whole discount on one invoice; a return on another delivery is credited without discount first (`docs/features/webshop-returns.md`).

**Work for the owner**
- None.
