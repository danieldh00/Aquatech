# Orderpick
Pickers scan and pick webshop orders on phone or scanner, make packing slips, ship partial orders and receive purchase orders by scanning (Ontvangen, also without an order); they never see prices.
Where: frontend/src/views/orderpick/, frontend/src/views/orderpick/OrderpickReceiveView.vue, backend/app/Domains/Orderpick/, backend/app/Domains/Purchasing/GoodsReceipts.php
ADR: 0055, 0141
Picking status (TAK-0042): start picking sets "In picking" (who/when) and locks the order for customer edits and staff line changes (add stays, via additional invoice); cancel unlocks, finish sets "Gepickt"; a prepaid order with an unpaid additional invoice cannot start. API `POST /api/orderpick/orders/{order}/picking/{start|cancel|finish}`, `web_orders.picking_started_at|picking_started_by|picked_at`, component OrderpickPickingBar. Not yet: shipment/label/finish flow on the phone (TAK-0034/0035), Zebra printing, EAN-scan polish.
