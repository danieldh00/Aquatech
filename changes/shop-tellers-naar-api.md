---
titel: Zoektermen, funnel en voorraadmeldingen van de webshop komen in de nieuwe app
---

## Nieuws
- [beheer] Zoektermen zonder resultaat en de stappen van de koopfunnel uit de webshop verschijnen nu in de nieuwe app, en "Mail mij als hij weer binnen is" werkt weer.

## Changelog
Melding: TAK-0130. In API-stand (`SHOP_API_URL`) stuurt de Node-shop zoektermen zonder resultaat, funnelstappen en voorraadmeldingen naar `POST /api/shop/search-misses|events|stock-alerts` in plaats van naar de oude database (`webshop/storefront-api-insights.js`, bedraad in `server.js`). Zonder `SHOP_API_URL` verandert niets. Uitrolvolgorde: eerst of tegelijk het shop-image (deze wijziging), want de API-routes bestaan al.
