# Backorders
Lists customer order lines waiting for stock with the expected delivery date.
Where: frontend/src/views/voorraad/BackordersView.vue, backend/app/Domains/Orderpick/BackorderEntry.php, backend/app/Domains/Webshop/Orders/OrderBackorders.php
ADR: 0055
An order placed with too little stock is in the list from the start, not only after a pick left something behind (Melding: TAK-0529). The customer's own view in the shop still says "backorder" only after a shipment or a pick; before that the order is just open.
Known limit: when a composed product is short, its parts are not listed separately.
