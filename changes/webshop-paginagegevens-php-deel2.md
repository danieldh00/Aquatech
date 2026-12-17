---
titel: Homepage en kennisbank halen hun gegevens uit de nieuwe app
---

## Nieuws
- De homepage, Over ons, de kennisbank, de adviespagina's en eigen informatiepagina's van de webshop halen hun gegevens nu uit de nieuwe app, niet meer uit de oude webshop. Voor klanten verandert er niets.

## Changelog
- Melding: TAK-0183 (part 2). Laravel builds the view models of the home page (HomePageModel) and the CMS pages (CmsPageModel: over-ons, kennisbank index/rubriek/artikel, advies index/landing, pagina/<slug> of kind informatie) itself, with shared helpers JsValue, ShopImages, ShopCards, ShopKnowledge and ShopPrices; ShopModelSource now caches the whole catalogue (30 s).
- Proven equal to the old storefront on 160 generated home and CMS cases (winkelmodellen.mjs cmsCases + WinkelmodellenTest).
- Still from the old storefront: default legal pages without own page (pagina/algemene-voorwaarden etc.), previews and 404 pages.
