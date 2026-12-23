# Zendingen van verkooporders
Ship a sales order with an external carrier or own transport: delivery details, status with automatic customer mails, transport orders and price requests to carriers, and the freight linked internally to the order.
Where: backend/app/Domains/Webshop/SalesShipments/ (API /api/webshop/sales-shipments), transport orders and price requests reuse backend/app/Domains/Purchasing/Shipments/Transport/ (routes /api/purchasing/transport-orders, /api/webshop/transport-orders/{id}/convert)
ADR: 0145
The customer is mailed when the shipment is planned, goes underway, the date changes and it is delivered (once per planned date, per moment switchable; tracking link only with an external carrier). Freight, margin and the carrier never reach the customer: they only exist in `internal` of the staff API. A price request ("Prijsaanvraag, geen opdracht") can also be made for a quote; converting it keeps the agreed price and closes the other requests as not chosen.
An order with the status Via werkorder gets no shipment (Melding: TAK-0404): the work order delivers its material. The button is hidden and the API answers 422.
