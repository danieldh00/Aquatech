---
titel: Webshop-API levert foto's en PDF's
---

## Nieuws

## Changelog
- Nieuwe stack, webshop-API (ADR 0060): de catalogus geeft per artikel en artikelgroep de hash van de foto en de openbare PDF's; `GET /api/shop/articles/{id}/image` en `GET /api/shop/articles/{id}/documents/{document}` leveren de bytes met de shopsleutel, alleen voor artikelen in de catalogus.
- Verlopen en lang ongebruikte shopsessies worden elke nacht opgeruimd (scheduler, taak `webshop:sessies-opruimen`).
- Test dat een mislukte bevestigingsmail de bestelling laat staan.
