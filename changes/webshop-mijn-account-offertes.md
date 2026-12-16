---
titel: Offertes bekijken en accepteren in Mijn account
---

## Nieuws
- Zakelijke klanten zien in de webshop onder Mijn account > Offertes hun offertes (Aangevraagd, Ontvangen, Geaccepteerd, Verlopen, Afgewezen). Bij een open offerte kun je met "Akkoord, bestellen" accepteren, met een eventueel ander afleveradres en een projectnaam of notitie voor de bestelling.

## Changelog
Melding: TAK-0044. API `GET /api/shop/account/quotes[/{quote}]` en `POST …/{quote}/accept` (`ShopQuoteController`; alleen zakelijk, eigen offertes, module webshop-offerte). Het akkoord loopt via `QuoteFlow::respond` (via `webshop`, zonder handtekening); adres en notitie staan in het akkoordbewijs (`order_address`, `order_note`) en gaan naar de bestelling (`QuoteOrderConverter`, `QuoteOrderPlacer`). Shop: `storefront-shop-quotes.js` en `storefront-shop-quote-pages.js`, routes `/account/offertes/`.
