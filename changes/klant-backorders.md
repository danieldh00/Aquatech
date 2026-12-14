---
titel: Klant ziet backorders in Mijn account
---

## Nieuws
- Klanten zien in de webshop per bestelregel wat besteld, geleverd en nog in backorder is, met de verwachte leverdatum of "Levertijd volgt".

## Changelog
Melding: TAK-0046. Shop API: `GET /api/shop/orders/{order}` krijgt `fulfilment` (per regel ordered/delivered/backorder/status/expected_on, zendingen met track & trace). De lijst `…/customers/{id}/orders` en `/api/shop/account/orders` krijgen `has_backorder` per bestelling. Nieuw: `GET /api/shop/customers/{id}/backorders` en `GET /api/shop/account/backorders` (open backorderregels over alle eigen bestellingen). Verwachte datum uit `IncomingDeliveries`.
