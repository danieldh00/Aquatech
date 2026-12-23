# Planner, article import/export and backups (TAK-0384, TAK-0385, TAK-0386)

1. **What is there:** all findings of the code review of 2026-12-23 in these three areas, each with a test. Details per
   feature in `docs/features/irrigation-planner.md`, `article-import-export.md`, `composed-products.md`, `backups.md` and
   `monitoring.md`.
2. **What not:** point-in-time recovery on apps01 still goes back to last night only: one base backup is a choice for disk
   space (TAK-0186), so the documentation was corrected instead.
3. **Builder's choices:** a save on a changed plan is refused (409) and the user picks; a WAL gap is refused unless
   `WAL_GAP=toestaan`; the upload limit is 12 MB because a photo travels as base64.
4. **After the release:** host task 043 (PVE) and VPS task 009 with the fixed commands: both restart the stack once. Until
   then Bewaking does not see the host status. The registry clean-up now recognises signatures without a suffix: run its
   workflow with `dry_run` first.
5. **Found while testing in the browser:** over HTTP/3 the browser never gets the early 413 of nginx, so the app itself
   refuses a request above 12 MB before sending; a planner save without an answer is recognised at the next save.
