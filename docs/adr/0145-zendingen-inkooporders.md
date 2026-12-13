# ADR 0145: Shipments of purchase orders

Status: accepted (2026-12-13), part 1 of Melding: TAK-0033

## Context
Purchase orders (sea containers from abroad) have no structured expected delivery date; containers are followed by hand. The wish has three layers: goods order (the existing purchase order), shipment (the physical transport) and a transport order (a purchase order of kind Transport at a carrier).

## Decision
- New tables `shipments` and `shipment_orders` (migration 0279, block Inkoop). A container can carry several orders and an order can be split over several shipments.
- The expected dates are **calculated, never stored**: ready = production start + production days; arrival = real arrival, else the entered ETA, else departure + transit days; delivery = arrival + handling days; pickup deadline (free time) = arrival + free time days. A manual date always wins (`ShipmentSchedule`).
- Routes under `/api/purchasing/shipments` with the right `voorraad`; `GET /api/purchasing/orders/{order}/shipments` gives the latest expected delivery date for the order screen.
- Dates are calendar days (Europe/Amsterdam); the days-to-deadline count ignores time zones.

## Consequences
- The standard lead times of a supplier (production and transport days, TAK-0012) are not copied automatically yet; the screen will prefill them.

## Not yet (follow-up parts of the same melding)
Documents on a shipment, the transport order (needs purchase order lines without an article), automatic AIS ship tracking, order milestone dates and averages per supplier, the screens, and the webshop "expected from" date.
