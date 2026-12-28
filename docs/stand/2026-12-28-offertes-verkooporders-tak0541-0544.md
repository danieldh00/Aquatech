# Follow up quotes and sales orders at the office (Melding: TAK-0541, TAK-0544)

## What is there
- TAK-0541: improvements V-010, 011, 023, 024, 051, 052, 081, 085 and 109. Details in `docs/features/quote-follow-up.md`, `quotes.md` and `quote-public-link.md`.
- TAK-0544: improvements V-014, 070, 071, 072, 073 and 099, plus the list part of V-015. Details in `docs/features/webshop-orders.md`, `order-changes.md` and `manual-sales-order.md`.

## Choices
- Another country on an order is refused when the VAT or the shipping cost would change: cancel and enter a new order. Everything else of the address can change, also on a paid order.
- A label, packing slip, planned shipment or purchase order with the old address is only reported: the app does not change what is already at a carrier or supplier.
- The mail about a cancelled order is ticked by default; the mail about a lapsed online order always goes.
- The dashboard task for unpaid orders leaves out shop orders, because those lapse by themselves within hours.

## Not in this PR
- The payment reminder for sales orders (rest of V-015) and mails that failed (V-018): TAK-0540.

## For the owner
Nothing.
