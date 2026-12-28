# ADR 0128: Let the supplier deliver a customer order

**Status:** valid · **Decided by:** the builder (advised option, ADR 0018), 2026-12-13 · **Adds to:** ADR 0035 (purchasing), ADR 0046 (webshop orders)

## Context
Melding TAK-0022 (old app): some articles are delivered by the supplier straight to the customer. For a webshop order with such an article a purchase order at that supplier must be ready, with the delivery address of the customer, to be mailed as a PDF, and the tracking code of the supplier must reach the customer. The new stack did not have this yet.

## Decision
As in the old app, inside the Purchasing domain.
- **Checkbox on the article**: `articles.supplier_delivers` (migration 0170, *Laten leveren door leverancier*), not on an article group. `PurchasePrices::supplierDeliversAmong` gives the articles that take part.
- **Preparing**: event `WebOrderPlaced` (after the transaction of `OrderPlacer`, not for a repeated request) → listener `PrepareSupplierOrders` (queue) → `CustomerOrderSupply::generate`. Per supplier (preferred supplier, else the first link) one concept purchase order with origin `klantorder`, `web_order_id` and the open quantity per line (`PurchasingOrderSource`, interface `CustomerOrderSource`). An advisory lock and a unique index (tenant, customer order, supplier, not cancelled; migration 0275) keep it at one. Pickup = delivery to the own warehouse. An article without a supplier is skipped and reported. Preparing again is possible from the webshop order (`POST /api/purchasing/customer-orders/generate`); an existing order stays.
- **Delivery address**: `delivery_kind` klant | magazijn | anders + `delivery_to` (jsonb), only to be changed while the order is a concept (`PUT …/orders/{id}/delivery`). Magazijn = the address of the company profile.
- **Never sent by itself**: `POST …/orders/{id}/send` (limit 30 per 10 minutes) orders a concept for a customer order and mails it in one step (*Goedkeuren en versturen*); an ordinary order is only mailed when it is ordered or partly received. Sending again asks for `resend`. At most three recipients; bcc to the company address only for a customer order. The PDF (`PurchaseOrderPdf`, header and footer through `DocumentFrames`) is only made when sending; it can also be downloaded (`GET …/pdf`).
- **Language**: PDF and mail to the supplier in Dutch, English or German (`suppliers.language`, migration 0141, field *Taal van de inkooporder* of the supplier; fixed texts, units, amounts and dates in `PurchaseOrderLanguage`). Empty = automatic: Dutch in the Netherlands, else English (the default of the old app); Dutch chosen on purpose stays Dutch (migration 0142 makes the column nullable and turns the old default `nl` into automatic). The mail to the customer (tracking code) stays Dutch.
- **Tracking code**: `POST …/orders/{id}/tracking` keeps the code and mails the customer once per code (the last mailed code is in `tracking_mailed_code`, migration 0277, so clearing and typing it again does not mail again), only when the supplier delivers to the customer.
- **Stock**: an order with `web_order_id` that does not arrive in the warehouse does not count as incoming (`PurchaseOrders::incomingUnits`, `ShopIncomingDeliveries::expectedOn`).
- **Finishing** (TAK-0532): an order that goes straight to the customer or to another address is never received, because its goods do not come into the warehouse (`receive` answers 409 `status`). *Geleverd bij klant* (`POST …/orders/{id}/delivered`, only while `besteld`) finishes it: every line counts as received, status `ontvangen` with `closed_at`, without stock and without a cost price.
- **Takeover**: `inkoop:import-oud` brings along `web_order_id`, delivery address, tracking code and mail status; a customer order without an order becomes `handmatig`. `artikelen:import-oud` brings the checkbox along.

## Consequences
- A finished order keeps its place in the unique index, so preparing again never makes a second order for the same customer order.
- An order from a quote (ADR 0129) also prepares supplier orders through the same event.
- Recognising track & trace in the mail of the supplier and a filter on supplier are still missing.

## Changelog
- New stack, Melding: TAK-0022 (ADR 0128): migrations 0141 (`suppliers.language`), 0170 (`articles.supplier_delivers`) and 0275 (`purchase_orders.web_order_id|delivery_kind|delivery_to|tracking_*|mail_sent_*`, origin `klantorder`); event `WebOrderPlaced` + listener `PrepareSupplierOrders`; routes `/api/purchasing/customer-orders[/generate]`, `/api/purchasing/orders/{id}/pdf|mail|send|delivery|tracking`; screens: checkbox on the article, panel on the purchase order, block Leveranciersbestellingen in the webshop order.
- Melding: TAK-0532: *Geleverd bij klant*; the consequence "receiving is not blocked" was never true and is removed.
