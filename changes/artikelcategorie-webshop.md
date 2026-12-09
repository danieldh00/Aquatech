---
titel: Webshopmenu volgt de artikelcategorie
---

## Nieuws
- [voorraad, beheer] Een artikel met een categorie staat in de webshop onder die categorie. De opmaak van het menu (volgorde, verbergen, afbeeldingen, teksten) blijft apart en wordt nooit overschreven.

## Changelog
Melding: TAK-0005 (deel 4).
- `CATALOG_SQL` (storefront-data.js) en `ROWS_SQL` (price-factor.js): een artikel met `category_id` krijgt als categorienamen [tweede, hoofd] uit `item_categories`, anders geldt de categorie van het webshopproduct of `shop_categories` zoals voorheen. `placeIn` zoekt de diepste plek in het menu; staat de tweede categorie niet in het menu, dan komt het artikel in Overig van de hoofdcategorie of als losse categorie.
- Het menu (`shop_content`, tree) wordt niet gewijzigd.
- Een uitgezette categorie blokkeert alleen een nieuwe keuze; artikelen die er al in staan blijven in de webshop onder die categorie (zoals bij Beheer > Categorieën is beschreven: uitzetten laat de artikelen staan). Wil je ze verplaatsen, deel ze opnieuw in.
- Let op: een artikel met eigen categorie volgt voor de prijsfactor per categorie nu die categorie; de verkoopprijs kan daardoor bij de eerstvolgende automatische herberekening veranderen.
