---
titel: Pagina's van de webshop live bewerken
bump: minor
---

## Nieuws
- [webshop.bewerken] De startpagina en de pagina's van de webshop bouw je nu op de echte pagina: sleep blokken, typ op de pagina en zie direct hoe het wordt op pc, tablet en telefoon. Bezoekers zien niets tot je op Publiceren klikt.
- [webshop.bewerken] Alle blokken van de startpagina staan in elke volgorde en kunnen ook op andere pagina's. Nieuw zijn "Tekst naast afbeelding" en "Kolommen".
- [webshop.bewerken] Per blok kies je een achtergrond, de ruimte erboven en eronder, en of het op pc en telefoon te zien is. Artikelen kies je op naam, foto en prijs.
- [webshop.bewerken] Wijzigingen worden vanzelf als concept opgeslagen, en je kunt ze ongedaan maken.

## Changelog
Live page editor for Beheer > Webshop-inhoud (ADR 0177). The start page is stored as a list of blocks (`home` in `shop_content`, migration
0668 takes over the fixed sections); start page and CMS pages share one set of blocks (`BlockSanitizer`, `BlockModels`, `ShopBlock.vue`).
The editor (`/beheer/webshop/inhoud/bewerken/:slug?`) draws the page with the shop's own components in a `srcdoc` frame, from
`POST /api/webshop/content/preview`. New endpoints `PUT content/home`, `POST content/preview`, `GET content/products`; a draft that
someone else changed answers 409. The old block form and the start page form are gone.
Melding: TAK-0457.
