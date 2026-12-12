# Webshop-API: foto's, PDF's en opruimen shopsessies (2026-12-12)

## Wat
- Catalogus van de shop-API geeft per artikel en artikelgroep `image` (hash) en `documents` (openbare PDF's).
- Nieuwe routes met de shopsleutel: `GET /api/shop/articles/{id}/image` en `GET /api/shop/articles/{id}/documents/{document}`, alleen voor artikelen in de catalogus.
- Scheduler: `webshop:sessies-opruimen` elke nacht 03:40 (Europe/Amsterdam).
- Test: een mailfout bij de bevestiging laat de bestelling staan.

## Keuzes van de bouwer
Alle in ADR 0060.

## Volgt
- De Node-shop schakelt over op de API (zelfde ADR, volgende PR).
