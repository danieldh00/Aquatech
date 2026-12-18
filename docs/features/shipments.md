# Zendingen (inkoop)
Track inbound shipments with expected dates and transport costs and link them to purchase orders.
Where: frontend/src/views/inkoop/VerzendingenView.vue, backend/app/Domains/Purchasing/Shipments/
ADR: 0145, 0126
Ships of open shipments are followed hourly with the free aisstream.io feed (Beheer > Koppelingen > Scheepsvolging); the AIS ETA sits below an ETA typed by hand.
