# 0141: Goods receipt in the orderpick app

Status: accepted (2026-12-13)

## Context
The old orderpick app had a mode Ontvangen: the warehouse picks an ordered purchase order (or scans the order number, the supplier reference or an article), scans the articles and books the receipt, without seeing prices. The new stack had receiving only in Inkoop (right `voorraad`, with prices).

## Decision
- `GoodsReceipts` in the domain Purchasing, routes `GET /api/orderpick/receipts`, `…/lookup?code=`, `…/{order}` and `POST …/{order}/receive` under right `orderpick` and modules `orderpick` and `ontvangst`. Answers carry no prices or amounts. A scan finds first an order number or supplier reference, then an article (EAN, code or supplier number) with a quantity still open; at most 20 orders.
- Booking is the existing `PurchaseOrders::receive` (all or nothing, FIFO layer with the line's cost, `seen` guards a repeated tap with 409 `changed`, more than open needs `allow_over`). No second booking path.
- Warehouse location comes from the stock through `StockGateway::locations`; the EAN through `ArticleDirectory::idsByEan`. Purchasing reads neither table itself.
- Releasing backorders after a receipt (old `markBackorderReady`) is not needed: what is ready is calculated from the stock (ADR 0055).
- Screens `/orderpick/ontvangen` and `/orderpick/ontvangen/:id` with the mode tabs Picken, Ontvangen, Tellen (`OrderpickModes`); progress is kept on the device for a day.

## Consequences
Additive only, no migration. Receiving stays online (as in the old app).
