---
titel: Makkelijker bestellen in de webshop
bump: minor
---

## Nieuws
- "In winkelwagen" laat je op de pagina staan. Je ziet "Toegevoegd" en een link naar de winkelwagen.
- Prijs en specificaties filter je samen met één knop, die in beeld blijft.
- Een aanbieding staat ook op de productkaart, met de oude prijs en de laatste dag.
- "Meest verkocht" op de startpagina toont wat echt het meest besteld is en op voorraad ligt.
- Afrekenen en de bestelling tonen altijd precies hetzelfde bedrag en dezelfde btw.
- Bij een bestelling stel je met één klik een vraag. Het bestelnummer staat dan al in het contactformulier.
- Zoeken en pagina's openen gaat sneller.
- [artikelen.inzien] "Bewerken in beheer" op een productpagina opent meteen dat artikel.
- [beheer] Grote foto's voor de webshop worden bij het uploaden vanzelf kleiner gemaakt.
- [beheer] Het EAN-nummer van een artikel gaat mee in de productfeed voor Google.

## Changelog
- Melding: TAK-0546. Cart forms post in the background (`in-winkelwagen.js`, JSON answer of `ShopCartFormController`), with the ordinary form as fallback. One filter form for price and specifications. Offer line on product cards. Best sellers from the orders of the last 180 days. `ManualOrders::totals` is the one calculation for checkout and order; a shipping price incl. VAT that cannot be split exactly is shown as it is charged (for example € 9,99 for a setting of € 10,00).
- Content cache per organisation with a version, prepared search index in the catalogue cache, `g:gtin` in the product feed, prefilled contact form from an order, pictures resized in the browser, edit link only with the right `artikelen.inzien`.
