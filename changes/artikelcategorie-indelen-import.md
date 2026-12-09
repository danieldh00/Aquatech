---
titel: Artikelen in bulk indelen in categorieën
---

## Nieuws
- [voorraad] In Alle artikelen kun je filteren op categorie, ook op "Zonder categorie". Selecteer artikelen en kies een categorie om ze in één keer in te delen.
- [voorraad] De Excel-export en -import hebben de kolommen Hoofdcategorie en Tweede categorie.
- [voorraad] Op het dashboard staat een taak met het aantal artikelen zonder categorie.

## Changelog
Melding: TAK-0005 (deel 3).
- `POST /api/stock/categories/assign` (recht voorraad, alles of niets, hoogstens 500): artikelen in één tweede categorie zetten; een subartikel volgt zijn artikelgroep, een artikelgroep neemt zijn subartikelen mee.
- Artikellijst: categoriefilter (alle, zonder categorie, per hoofd- of tweede categorie), bulkbalk met twee keuzelijsten, export met twee categoriekolommen (autofilter nu t/m kolom W).
- Excel-import: kolommen Hoofdcategorie en Tweede categorie worden op naam herkend (beide of geen), verandering staat in het overzicht.
- Dashboardtaak `zonder-categorie` (`itemCategories.countWithout`), met link naar `artikelen/?zonderCategorie=1`.
- `fillForm` negeert een trager antwoord van een eerdere aanroep.
