---
titel: Beter vindbaar in Google en plaatspagina's
---

## Nieuws
- [webshop.inzien] Plaatspagina's: maak bij Beheer > Webshop-inhoud > Plaatsen in één keer een pagina voor elke plaats, met één sjabloon. Een plaats komt pas in Google met genoeg eigen tekst; de lijst laat zien wat er mist.
- [artikelen.inzien] Elk artikel en elke artikelgroep laat zien wat er beter kan voor zoekmachines, met een voorbeeld van het zoekresultaat. "Voorstel van AI" doet nu ook een voorstel voor de titel, het merk en een ontbrekende productomschrijving; jij kiest wat je overneemt.
- [artikelen.inzien] De titel, omschrijving en het merk voor zoekmachines die je bij een artikel invult, staan nu echt op de artikelpagina. Het merk staat ook in de productfeed.
- Webshop: de prijsvelden in het filter van een categorie vallen niet meer buiten het kader.
- Webshop: de tekst op de knop in het blok "Knop met tekst" is weer leesbaar.

## Changelog
Shop: the price fields of the category filter stay inside their form. `CatalogueFeed` also carries brand and texts for search engines of a main product;
`ProductPageModel` uses them for title, description and JSON-LD `brand`, `ShopSeoFiles` writes `g:brand`. The article screen shows SEO suggestions
by fixed rules (`article-seo.ts`) and the AI proposal covers title, brand and product text; a brand that is not in the facts is dropped. Place pages
(ADR 0178): page kinds `plaats` and `sjabloon`, `PlacePages`, `/beregening/` and `/beregening/<place>/`, bulk add and bulk publish, noindex without 80 own words.
Melding: TAK-0461, TAK-0462, TAK-0463, TAK-0464.
