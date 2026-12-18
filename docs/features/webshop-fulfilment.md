# Te picken, pakbonnen en dropshipping
Staff see what can ship now, print packing slips in bulk and mail shipping confirmations; business customers can upload their own packing slip for direct shipping.
Where: frontend/src/views/webshop/TePickenView.vue, backend/app/Domains/Webshop/Orders/OrderSlips.php, backend/app/Domains/Orderpick/PrePickSlips.php, backend/app/Domains/Webshop/Orders/WebOrderSlip.php, backend/app/Domains/Webshop/Orders/ShipmentMails.php
ADR: 0093, 0140
Manual shipping from the admin order screen (TAK-0056): a tracking code can be typed with the shipment (`tracking_code` on the pick request) or added afterwards; the shipping mail shows it for any carrier. No free status change: shipped comes only from shipments, so stock and reservations stay consistent.
Packing slip of one order: button "Pakbon maken" in the order detail (TAK-0070), same endpoint and dropshipping rule as the bulk print.
