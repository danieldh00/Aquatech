---
titel: Webshop - variantkeuze in de ingestelde volgorde en Past bij ook bij hoofdartikelen
---

## Nieuws
- [beheer] Webshop: de variant-keuzelijst op de productpagina en op de productkaarten toont de subartikelen nu in de volgorde die je in het blok Subartikelen hebt ingesteld (slepen of pijltjes).
- [beheer] Webshop: een Past bij-koppeling naar een hoofdartikel met varianten werkt nu ook. Het blok verschijnt op de pagina van het hoofdartikel (bij elke gekozen variant), en het hoofdartikel telt als beschikbaar zodra een variant beschikbaar is.

## Changelog
- Shop catalogue feed carries `sub_sort` per article; the shop sorts sub-articles by it (set order first, rest by value as before) (Melding: TAK-0167).
- Artikelgroepen count as published for "Past bij" when a sub-article is; the feed gives groups their own `related` and `fitted_by`, and the shop maps group ids to the group code (Melding: TAK-0169).
