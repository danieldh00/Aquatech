# Parity of invoice documents old vs new (2026-12-13)

Compared the old pure invoice functions (`hub/frontend/facturen/invoice-core.js` `fromWorkOrder`, `fromQuoteDeposit`,
`exportRows`; `hub/frontend/facturen/facturen.js` export; `hub/backend/src/verkoop/visma.js` `invoiceBody`) with the new
stack. Fixed:
- Deposit invoice and deposit deduction lines: revenue group `overig` (was `producten`: other ledger account).
- Bookkeeping Excel export: the four sheets of the old export again (only the revenue lines before).
- Visma: discount fraction per row positive on a credit invoice (was negative).

Checked equal (no change): hours on a work-order invoice rounded up to the quarter hour, "Meerwerk" lines for booked
material not on the quote, quote margin per line and total, Visma header fields.

Not taken over: the `Werkorder` column of the old `Facturen` sheet (the Invoices domain does not read work orders).
