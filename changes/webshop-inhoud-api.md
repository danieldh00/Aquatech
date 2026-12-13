---
titel: Webshop-inhoud via de nieuwe app
---

## Changelog
- De webshop haalt in API-stand de blokken van de startpagina, de menuboom, de pagina's en de geüploade afbeeldingen uit de nieuwe app (`GET /api/shop/content`, `GET /api/shop/content/images/{id}`), met een cache van 30 s (voorbeeld 2 s). Zonder gepubliceerde inhoud blijven de vaste standaardteksten staan.
- Nieuwe app: tabellen `shop_content` en `shop_images`, beheer-API onder `/api/webshop/content` (concept, publiceren, weggooien, terugzetten, pagina's, afbeeldingen) en de overnamestap `webshop-inhoud` (ADR 0138).
