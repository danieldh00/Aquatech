# Parity of the invoice mail old vs new (2026-12-13)

Golden test: `scripts/omzetting/pariteit/factuurmail.mjs` runs the old sender (`hub/backend/src/verkoop/invoice-mail.js`
`draft`) on 120 seeded invoices (nl/en, invoice/credit, open/paid, own and default texts, with and without IBAN and
customer name) and writes `backend/tests/Fixtures/Pariteit/factuurmail.json`. `tests/Feature/Pariteit/FactuurmailTest.php`
requires `InvoiceSender::draft` to propose the same recipient, subject and text, character for character.

Differences found and fixed (all in `InvoiceSender::values`/`draft`, which also feed the payment reminders):
- English document got the Dutch configured subject and text; now the English default, as in the old app.
- `{soort_klein}` was "de factuur"; old "factuur".
- `{betaling}` was empty for a credit note and a paid invoice; old "Het bedrag verrekenen wij met u." / "Deze factuur
  is al voldaan, dank u wel." (and English).
- `{klant}` was empty without contact and name; old "klant" / "customer".
- `{datum}`/`{vervaldatum}` were 05-03-2026; old 5-3-2026 (nl) and 05/03/2026 (en).
- `{bedrag}` ignored the language; old "€1,234.50" in English, and a non-breaking space after "€" in Dutch.

Also: the English invoice PDF now formats amounts the English way, like the old PDF (`invoice-pdf.js` `eur`). The PDF
keeps a normal space after "€" in Dutch (same look).

Not covered: the pay link line (text constants are equal; the link itself depends on the Mollie setup).
