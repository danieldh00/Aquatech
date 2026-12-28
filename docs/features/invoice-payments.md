# Online betalen en betalingsherinneringen
Customers pay an invoice online through a payment link in the mail or portal; overdue invoices get automatic reminder mails.
Where: backend/app/Domains/Invoices/Payments/, frontend/src/views/facturen/BetalingsherinneringenCard.vue, backend/app/Domains/Invoices/invoice-payments-routes.php, backend/app/Domains/Invoices/Reminders/
ADR: 0053
Mollie may still call the old app's webhook address (`/app/api/public/invoice-payment/{id}/webhook`); nginx hands it to the same Laravel webhook, which takes over a payment it has no row for once Mollie confirms it is for that invoice. Every hour `facturen-betalingen-afstemmen` asks Mollie about the last 7 days (open attempts and unknown payments of our invoices) and records `factuurbetalingen_afgestemd` in the audit log when it changed something (TAK-0124).
Online paying needs the part `factuur-online-betalen`, "Online betalen" on in Koppelingen > Betalen (Mollie), a Mollie key and a public address; otherwise no pay link in the mail and the link refuses (TAK-0127).
- Which invoices get a reminder, and pausing one: docs/features/invoices.md, *Paid on time* (Melding: TAK-0540).
