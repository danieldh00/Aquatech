---
titel: Voorraad met aantal in de webshop, optiewaarde per subartikel
---

## Nieuws
- [voorraad, beheer] Webshop: bij "Automatisch (volgens voorraad)" staat nu altijd het aantal bij het artikel, bijvoorbeeld "12 op voorraad", op de kaart en op de productpagina. De opties "Op voorraad met aantal" en "Wordt samengesteld" zijn weg; artikelen die erop stonden staan nu op Automatisch.
- [voorraad, beheer] Subartikelen: de tekst in de keuzelijst ("Optiewaarde in dropdown") pas je direct aan in het blok Subartikelen, met een voorbeeld van de keuzelijst eronder. Boven de keuzelijst in de webshop staat altijd "Variant".
- [voorraad, beheer] Een nieuw subartikel neemt de afbeelding en de webshoptekst van het hoofdproduct over.

## Changelog
- Melding: TAK-0156, TAK-0157, TAK-0159. Migration 0641 limits `articles.stock_display` to auto, op_voorraad, nalevering, niet_leverbaar (rows on met_aantal/samengesteld become auto). Shop: `stockText` without the cap of 5, `stockLabelOf` (card, product page, Vue model `stockLabel`, card option data attributes for the switch script), `shopStockDisplay` maps removed choices to auto; heading and meta of sub-article choices fixed to "Variant". Backend: `PUT /api/articles/{id}/sub-value`, optional `attribute_name` on link, regroup and merge, `SubItemInheritance` on a new sub-article and when linking. Frontend: inline edit and preview in `ArticleSubItems`, label "Optiewaarde in dropdown" with `UiField` info, no option-name field in the merge dialogs.
