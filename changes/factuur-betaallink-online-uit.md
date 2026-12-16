---
titel: Geen betaallink in de factuurmail als online betalen uit staat
---

## Nieuws
- [facturen] Staat "Online betalen" uit bij Webshop > Betalen, dan krijgt de factuurmail geen betaallink meer en weigert een oude link netjes. Zo krijgt een klant nooit een link die niet werkt.

## Changelog
Melding: TAK-0127. `InvoicePayments::enabled` vraagt nu ook `PaymentOptions::onlineOn()` (zoals `configOf(...).online` in de oude app); geldt voor mail, betaallink en portaal. Test in `InvoicePaymentsTest`.
