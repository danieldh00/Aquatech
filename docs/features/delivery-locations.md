# Bezorglocaties
The own places where suppliers deliver: chosen per purchase order, with a fixed one per supplier; the address is on the PDF and in the mail.
Where: backend/app/Domains/Purchasing/DeliveryLocations/, frontend/src/views/BezorglocatiesView.vue, frontend/src/components/purchasing/SupplierOrderPanel.vue
Melding: TAK-0651

- Order of choice: the order itself, the supplier's fixed location, the default location, and without locations the address of the company profile.
- "Extra werkdagen" are added (Monday to Friday, no holidays) to the day the customer sees; the customer never sees the location.
- All locations count as the one stock: receiving books it as before. A location that is removed is archived, so old orders keep their address.
