---
titel: Categorieën in vijf niveaus, gelijk aan de webshop
---

## Nieuws
- [voorraad] Categorieën kunnen nu vijf niveaus diep, net als het menu van de webshop. Indeling toont de categorieën als boom, in de volgorde van het menu.
- [voorraad] De volledige categorieboom van de webshop staat nu in Indeling, met dezelfde namen en volgorde. Bestaande categorieën met dezelfde naam zijn samengevoegd en op de goede plek gezet.
- [voorraad] Artikelen zonder categorie staan nu in de categorie waar de webshop ze toont. Producten in "Overig" en artikelen die niet in de webshop staan, houden geen categorie: die vind je met het filter "Alleen zonder categorie".

## Changelog
- Categorieën tot vijf niveaus (Melding: TAK-0140): `Category::MAX_LEVEL` = 5, check `item_categories_level_check` 1-5; artikelfilter neemt alle onderliggende niveaus mee, Excel-import nieuwe artikelen accepteert een dieper pad in "Categorie".
- Migratie 0640 bouwt per organisatie met webshopgegevens de categorieboom uit het gepubliceerde webshopmenu (anders het standaardmenu), voegt bestaande categorieën met dezelfde naam samen en plaatst artikelen zonder categorie op de diepste passende menuplek (`ShopCategoryTree`). Wat er veranderde staat in `category_tree_imports`; `down()` zet alles exact terug.
- Indeling toont de boom in diepte-eerst volgorde (`categoryTreeOrder`), ook in het categoriefilter van de artikellijst.
