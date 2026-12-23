# Shop payments, orders and invoices (TAK-0387, TAK-0382)

1. **What is there:** TAK-0387: all 12 findings of the code review of 2026-12-23 on shop payments and orders, each checked
   first and all confirmed. Details in `docs/features/webshop-orders.md`, `webshop-returns.md`, `manual-sales-order.md`,
   `quote-to-order.md` and `customers.md`.
2. **Builder's choices:** an order with any shipment is not cancelled but returned; a refund Mollie does not answer about
   stays requested instead of failed.
3. **TAK-0382:** all 18 findings on invoices, each with a test. Details in `docs/features/invoices.md`. Orders made from a
   quote are now in prices excl. VAT, like the quote; the customer pages keep showing a private customer prices incl. VAT.
4. **What not:** a partial return of an order whose invoice is mostly settled by a deposit can still be more than that
   invoice; the credit note then stays a draft for a person to check.
5. **After the release:** nothing on the server; migration 0662 only replaces an index.
