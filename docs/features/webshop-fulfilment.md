# Te picken, pakbonnen en dropshipping
Staff see what can ship now, print packing slips in bulk and mail shipping confirmations; business customers can upload their own packing slip for direct shipping.
Where: frontend/src/views/webshop/TePickenView.vue, backend/app/Domains/Webshop/Orders/OrderSlips.php, backend/app/Domains/Orderpick/PrePickSlips.php, backend/app/Domains/Webshop/Orders/WebOrderSlip.php, backend/app/Domains/Webshop/Orders/ShipmentMails.php
ADR: 0093, 0140
Packing slip of one order: button "Pakbon maken" in the order detail (TAK-0070), same endpoint and dropshipping rule as the bulk print.
