---
titel: Zendingen bij inkooporders (backend)
---

## Nieuws
- [voorraad] Eerste stap voor zendingen bij inkooporders: de verwachte leverdatum wordt berekend uit productietijd, transporttijd en afhandelmarge, met een uiterste ophaaldatum voor de container (free time). Schermen volgen.

## Changelog
Backend van TAK-0033 deel 1: tabellen `shipments` en `shipment_orders` (migratie 0279), `ShipmentSchedule` (berekende datums, handmatige datum wint), routes onder `/api/purchasing/shipments` en `/api/purchasing/orders/{order}/shipments`.
