# Facturen
Staff make, check, finalise, mail and credit invoices (also deposit invoices) and export them to Excel.
Where: frontend/src/views/facturen/, backend/app/Domains/Invoices/
ADR: 0050, 0052
## Amounts, credits and export (TAK-0382)
- The invoice of an order made from a quote is in prices excl. VAT with the VAT once per rate, also for a private customer, so quote, order, payment and invoice are the same amount.
- `is_deposit` (Af: aanbetaling) survives saving a draft; a line typed by hand never becomes a settled deposit.
- Partial credits together are exactly the invoice: the last one gets the remainder (VAT cents, fixed discount). A fixed discount is credited in proportion.
- A return credits every final invoice of the order it touches (one per delivery or addition), one credit note per invoice (migration 0662). A line added later is credited on its own additional invoice, never on the original with the same article code. When nothing of an invoice is left, its settled deposit is credited too.
- The invoice of an addition to a paid order is dated today. A payment reminder asks what is still open after a partial credit. A fully credited invoice is no longer open or overdue.
- "Markeren als geëxporteerd" works after downloading the Excel and marks only what was in that file (`X-Exported-At`, `exported_at`).
- A second online payment on a paid invoice is logged (audit `factuur_dubbel_betaald`): refund it by hand.
- Screen: a line with a price but no description is refused, not dropped; opening an online paid invoice again asks first; leaving with unsaved input asks first (also on a work order).
- "Btw verlegd" shows on a draft while `reverse_charge_allowed` (approved foreign VAT number of the customer) is true, also after reopening (Melding: TAK-0434). Lines of the draft keep their real rate, so it is back when the choice goes off; `Invoice::vatRateOf` gives 0 where it is read and finalising writes 0 (Melding: TAK-0435).
- Debtors: two customers with the same name each get their own debtor.
## Open amount and drafts (Melding: TAK-0523)
- `OpenAmount` is the one definition of what is still open on an invoice: its total minus its final credit notes, never below zero (an invoice with a negative total keeps that total). List, debtors, KPI's, reminders, mail text, QR code, Mollie, AI connector and its Excel report all use it. A mail about an invoice with nothing left asks for no payment.
- A draft carries `version` (`InvoiceBook::version`). A save with an older version gives 409 `changed_elsewhere`; the screen offers "Opnieuw laden". So Meerwerk that was added while the draft was open is not lost.
- "Definitief maken" asks what to do when the invoice date is not today: today (the payment term counts from now) or keep it. The phone number of the customer survives saving.
- A price correction on a credit note books no stock. An article at the invoiced price is never credited for more pieces than were invoiced, also under another description. A settled deposit can never be credited for more than is left of it.
## Paid on time (Melding: TAK-0540)
- Reminders only go out for an invoice the customer has: mailed (`sent_at`) or given on paper (`handed_over_at`, checkbox "Op papier aan de klant gegeven"). `Invoice::undelivered()` is the one definition; the list filter "Nog niet verstuurd" (`status=niet_verstuurd`, also in the address of the screen) uses it.
- An invoice that was mailed or handed over late gets its first reminder at the earliest three days later.
- "Geen herinnering tot" (`no_reminder_until`, at most a year ahead) moves the start of the reminders of one invoice. Both go through `PUT /api/invoices/{id}/follow-up` (right `facturen.bewerken`, audit `factuur_opvolging`).
- "Betaald op …" in the selection bar marks every selected open invoice as paid on one date, one request per invoice, and reports what was skipped.
- A deposit invoice that goes along with an order confirmation counts as mailed once that mail is sent.
