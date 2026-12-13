---
titel: Deellevering per bestelling aan of uit
---

## Nieuws
- Bij een open bestelling kun je nu aanvinken of een deellevering is toegestaan. Staat het uit, dan kan de picker alleen de hele bestelling in één keer klaarzetten.

## Changelog
- `web_orders.allow_partial` (standaard aan), `PUT /api/webshop/orders/{order}/allow-partial` (alleen status nieuw), picken weigert met 409 `partial_not_allowed` als er minder dan het restant wordt gepickt. Melding: TAK-0023.
