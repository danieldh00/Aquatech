# Bestelling bij leverancier voor klantorder
A customer order for an article the supplier delivers directly creates a draft supplier order with the customer's delivery address.
Where: backend/app/Domains/Purchasing/CustomerOrders/, frontend/src/components/purchasing/SupplierOrderPanel.vue
ADR: 0128
The Backorders tab also lists supplier orders for customer orders with status and filters (TAK-0094).
An order the supplier delivers straight to the customer is finished with "Geleverd bij klant" (status ontvangen, no stock, no cost price; TAK-0532). The delivery date a customer sees is never in the past.
Parcels and the link for the supplier: supplier-track-trace.md. Delivery address per order: delivery-locations.md.
