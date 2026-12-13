---
titel: Verpakkingen en voorraadweergave in de nieuwe app
---

## Nieuws
- [voorraad] Verpakkingscode mag zo lang zijn als een artikelcode (tot 40 tekens, met punt en streepje).
- [voorraad] Per verpakking zie je de voorraad (basisvoorraad gedeeld door het aantal, naar beneden afgerond) en de kostprijs (kostprijs basis maal aantal), alleen ter info. Onder het blok staat de voorraad in verpakkingen, bijvoorbeeld 12 × Doos + 4 × Zak + 3 los.
- [voorraad] Per artikel of artikelgroep kies je hoe de webshop de voorraad toont: automatisch, op voorraad, met aantal, in nalevering (met dagen), niet leverbaar of wordt samengesteld. Een subartikel op automatisch volgt zijn artikelgroep.

## Changelog
Nieuwe stack: migratie 0168 (code verpakking `varchar(40)`), `ArticleData` geeft per verpakking `stock` en `cost_price_cents` plus `stock_split` en `stock_loose`; migratie 0169 `articles.stock_display` en `stock_display_days`, catalogusfeed `stock.display` en `stock.display_days` (met overerving van de groep via `ArticleDirectory::stockDisplays`), de Node-shop leest ze nu uit de feed in plaats van altijd `auto`. Melding: TAK-0010, TAK-0011.
