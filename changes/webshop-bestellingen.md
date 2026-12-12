---
titel: Webshopbestellingen in de nieuwe app
---

## Nieuws
- [beheer] De nieuwe app kan webshopbestellingen aannemen en online betalingen via Mollie controleren.
- [beheer] Nieuw scherm Bestellingen in de nieuwe app: zoeken, bekijken en een onbetaalde bestelling annuleren.

## Changelog
Nieuwe stack, domein Webshop (ADR 0046): bestellingen plaatsen, tonen en online betalen via de webshop-API (`/api/shop/orders`, Mollie-webhook `/api/public/webshop/payments/{id}`), tabellen `web_orders`, `web_order_lines`, `web_order_payments` (migraties 0471-0473), koppelpunten `OrderStock`, `PaymentGateway` en event `WebOrderPaid`. Beheer-API `/api/webshop/orders` (lijst, detail, annuleren; recht `beheer`) en scherm Bestellingen in de SPA. Limiet per bezoeker van de shop (kop `X-Shop-Visitor`) met plafond per shopsleutel, foute sleutels begrensd per adres; annuleren wacht op een lopende betaling en een late betaling maakt een geannuleerde bestelling nooit betaald; webshopvoorwaarden zonder 500 bij gelijktijdig opslaan. Geen nieuwe dependencies.
