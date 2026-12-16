---
titel: Betalingen uit de oude app worden herkend
---

## Nieuws
- [facturen] Een Mollie-betaling die in de oude app was gestart en bij de overstap nog openstond, wordt alsnog aan de juiste bestelling of factuur gekoppeld.

## Changelog
`MollieGateway` en `MollieInvoiceGateway` lezen naast `metadata.order_id` / `invoice_id` ook `orderId` / `invoiceId` van de oude app (Melding: TAK-0111). Idempotency-Key, locale en refund-metadata niet aangepast.
