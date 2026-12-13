# 0140: Bulk packing slips and the invoice of an order on account

Status: accepted (2026-12-13)

## Context
Two more functions of the old shop: printing the packing slips of several orders at once before picking (Te picken, with a "printed" mark), and an invoice for an order on account at shipping (the new stack only invoiced orders paid online, so an order on account never got one). The old app also let the beheerder set the status and make the invoice by hand.

## Decision
- **Bulk packing slips.** `POST /api/orderpick/packing-slips {ids}` (right `orderpick`, at most 100) returns one PDF: per order the address, order number and the open lines that can go now, in warehouse order with location (`PrePickSlips`). All or nothing: an order that cannot be picked, waits for stock, or is a dropshipping order (its own customer slip is printed from the pick screen; the stack has no PDF merger) refuses the whole set (409 `slips_refused`). `web_orders.packing_slip_printed_at` (migration 0526) remembers the print; Te picken shows the pill "Pakbon afgedrukt" and has checkboxes with the button "Pakbonnen maken".
- **Invoice at shipping.** `OrderShipped` triggers `InvoiceShippedWebOrder`: an order on account that is completely shipped gets a final, open invoice with the totals of the order. An order paid online keeps its invoice from the payment. `GET|POST /api/webshop/orders/{order}/invoice` (right `facturen`) show the invoice and make it by hand when it is missing; the order detail has the block.
- **Status by hand.** Not rebuilt: the stack has the statuses nieuw, verzonden, geannuleerd (ADR 0046); shipping goes through the pick (also from the order detail, with the stock correction reasons), tracking per shipment and cancelling exist. "Afgerond" was dropped on purpose.

## Consequences
Additive migration only. Mailing the invoice at shipping follows the existing invoice sending (manual from Facturen); no new mail path.
