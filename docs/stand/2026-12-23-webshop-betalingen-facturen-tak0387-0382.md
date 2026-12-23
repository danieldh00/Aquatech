# Shop payments, orders and invoices (TAK-0387, TAK-0382)

1. **What is there:** TAK-0387: all 12 findings of the code review of 2026-12-23 on shop payments and orders, each checked
   first and all confirmed. Details in `docs/features/webshop-orders.md`, `webshop-returns.md`, `manual-sales-order.md`,
   `quote-to-order.md` and `customers.md`.
2. **Builder's choices:** an order with any shipment is not cancelled but returned; a refund Mollie does not answer about
   stays requested instead of failed.
3. **Still to come in this PR:** TAK-0382 (invoices), after TAK-0380/0381 are on develop.
