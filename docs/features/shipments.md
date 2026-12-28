# Zendingen (inkoop)
Track inbound shipments with expected dates and transport costs and link them to purchase orders.
Where: frontend/src/views/inkoop/VerzendingenView.vue, backend/app/Domains/Purchasing/Shipments/
ADR: 0145, 0126
Ships of open shipments are followed hourly with the free aisstream.io feed (Beheer > Koppelingen > Scheepsvolging); the AIS ETA sits below an ETA typed by hand.
Freight of a split order (TAK-0388): "Vracht verdelen" adds the freight of other shipments of the same purchase orders that was spread before (`shipments.freight_applied_at`), instead of replacing it. A transport order booked at GO! is only cancelled at GO!; once GO! takes no cancellation any more (two hours before pickup) it is closed here with "GO! gebeld, geannuleerd" (`carrier_called`); a shipment with a sent or booked transport order cannot be deleted until that order is cancelled.
AIS ETA only for the right port (TAK-0532): a ship reports the ETA of its next port. It counts as arrival only when the reported destination matches the discharge port of the leg or shipment (`Ais/PortName.php`, name or UN/LOCODE) and is not before the departure. Without a recognised port the planned transit time stands.
