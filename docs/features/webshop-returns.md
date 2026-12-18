# Retouren
Customers request a return; staff approve it, restock and credit it, and the money is refunded through Mollie.
Where: frontend/src/views/webshop/RetourenView.vue, backend/app/Domains/Webshop/Returns/, backend/app/Domains/Webshop/Refunds/
ADR: 0057, 0058

Excel export: GET /api/webshop/returns/export (one row per returned line, same status filter, button on the Retouren list).
