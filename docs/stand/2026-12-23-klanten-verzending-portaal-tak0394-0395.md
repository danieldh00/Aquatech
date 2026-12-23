# Customers, integrations, shipping and portal (TAK-0394, TAK-0395)

1. **What is there:** the findings of the code review of 2026-12-23 on customers, privacy, archive, AI connection, mail and
   Visma (TAK-0394) and on shipping, portal and dashboard (TAK-0395), each checked first and each with a test that failed
   before. Also the day of a moment just after midnight in the open tasks, packing slip and purchase order export.
   Details in `docs/features/` of each part. Follow-up from the browser test: the button Foto's keeps the photo card in view while the
   work order is still loading.
2. **Builder's choices:** hours, material and photos go with a work order that is removed for good; customer notes, price
   agreements, project lists and draft orders block removing a customer. Attachments are limited to what Microsoft documents
   for one request instead of asking for an extra mailbox permission. "Werkorder maken" asks to save first instead of
   saving silently, because a changed answer is mailed.
3. **What not:** no change for `McpLookups::day()`, `ShipmentText::date()` (both only get dates without a time) and `QuotePdf` (already converts).
   The day of a moment on the wholesale page and in `VerzendingView` is done in the PRs that change those files.
   Customers erased before this change keep what was left in free text; no migration cleans that. A drawing kept to measure
   the recognition of plans (only with that setting on) is not removed by erasing.
4. **After the release:** nothing on the server, no migration.
