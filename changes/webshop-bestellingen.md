---
titel: Webshopbestellingen in de nieuwe app
---

## Nieuws
- [beheer] De nieuwe app kan webshopbestellingen aannemen en online betalingen via Mollie controleren.

## Changelog
Nieuwe stack, domein Webshop (ADR 0046): bestellingen plaatsen, tonen en online betalen via de webshop-API (`/api/shop/orders`, Mollie-webhook `/api/public/webshop/payments/{id}`), tabellen `web_orders`, `web_order_lines`, `web_order_payments` (migraties 0471-0473), koppelpunten `OrderStock`, `PaymentGateway` en event `WebOrderPaid`. Limiet vóór de shopsleutel; webshopvoorwaarden zonder 500 bij gelijktijdig opslaan. Geen nieuwe dependencies.
