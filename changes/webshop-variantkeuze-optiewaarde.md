---
titel: Webshop: variantkeuze toont weer de optiewaarde
---

## Nieuws
- Op productkaarten en productpagina's met varianten toont de keuzelijst "Variant" weer de maat of waarde van elk subartikel in plaats van de artikelcode.

## Changelog
- Melding: TAK-0196.
- `ShopCatalogue::rowsOf` read `sub_values` only when it was an array, but `CatalogueFeed::build` writes it as an object (so an empty one stays `{}` in JSON). Since the shop pages are built in-process from that feed (TAK-0183 parts 3 and 4) it stayed a `stdClass`, every sub-article looked like it had no values and the label fell back to the article code. New `ShopCatalogue::mapOf` accepts both. Test: `ShopCatalogueInProcessFeedTest`.
- Docblock of `NativeShopPages::missing()` back above the function (review note on TAK-0194/0195).
