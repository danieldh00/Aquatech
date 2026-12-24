---
titel: Meer grip op de ruimte op pagina's van de webshop
---

## Nieuws
- [webshop.bewerken] Nieuw blok "Witruimte" bij het bewerken van een pagina: lege ruimte in vier hoogtes, op elke plek, ook onder het laatste blok.
- [webshop.bewerken] "Ruimte boven en onder" doet nu bij elk blok wat er staat: Klein is altijd minder dan Normaal, en Ruim altijd meer.
- [webshop.bewerken] Een tekstblok heeft geen extra ruimte meer boven de kop, en het laatste blok van een pagina houdt afstand tot de onderkant van de webshop.
- [webshop.bewerken] Een hoofdcategorie zoals Beregening blijft nu gekoppeld aan een kennisbankartikel en aan het blok Artikelen.

## Changelog
Page editor follow-up (ADR 0177): block `space` (four heights), space per block that is always smaller or larger than normal, distance to the footer.
The shop's own files carry the build in `?v=` (`ShopModelSource::assetVersion`): a new build without a new release (test environment) kept the old
styles in the browser for a year. Category addresses accept an underscore (`ContentSanitizer::CATEGORY_SLUG`).
Melding: TAK-0457, TAK-0458.
