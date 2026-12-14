# Status: invoicing orders on account per shipment

Melding: TAK-0045 (part 1).

**What stands**
- An order on account is invoiced per shipment, only for the shipped quantities (`WebOrderInvoicer::invoiceShipments`). Shipping costs go on the first invoice. The new event `ShipmentCreated` (every shipment, also partial) triggers it; `OrderShipped` still covers orders without shipment rows.
- Migration 0415: `invoices.web_order_shipment_id`; the unique index per order now only covers invoices without a shipment, a new unique index allows one invoice per shipment. No invoice line can be invoiced twice.
- Prepaid orders keep their one invoice at payment (paid); shipments never create another invoice for them.
- Finalized webshop invoices are mailed through the existing invoicing setting "automatisch versturen" (`InvoiceSender::autoSend`); drafts are never sent.
- `GET /api/webshop/orders/{id}/invoice` also returns `invoices` (all invoices of the order).

**Not yet (next slices of TAK-0045)**
- Setting "Automatisch factureren" per customer (off = concept).
- List/marker "Nog niet gefactureerd" after 30 days.
- Showing all invoices and the open amount on the order screen.

**Choices**: a plain uuid column without foreign key (shipments live in another domain). Reference gets " (levering N)" when an order has more than one shipment.
