---
titel: Reden en historie bij backorder in de orderpick-app
---

## Nieuws
- [orderpick] Laat je bij het picken een regel op backorder staan, dan kies je de reden: onvoldoende voorraad, of voorraad klopte niet. Bij "voorraad klopte niet" vul je de werkelijke voorraad in en wordt de voorraad daarop gecorrigeerd. Op de bestelling staat een Backorder-historie met wie, wanneer en waarom.

## Changelog
Nieuwe stack: tabel `web_order_backorder_log` (migratie 0522), `backorder` in `POST /api/orderpick/orders/{order}/pick`, `ShipmentStock::correct` (movement `correctie`, bron `bestelling:<nummer>`), `backorder_log` in het orderdetail. Melding: TAK-0023.
