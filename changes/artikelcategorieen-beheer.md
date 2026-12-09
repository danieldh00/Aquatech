---
titel: Artikelcategorieën beheren
---

## Nieuws
- [voorraad] Nieuw onderdeel Artikelen > Categorieën: een eigen indeling in hoofdcategorieën en tweede categorieën. Je kunt ze toevoegen, hernoemen, verplaatsen en uitzetten, en de eerste indeling overnemen uit het webshopmenu. Artikelen worden in een volgende stap ingedeeld.

## Changelog
Melding: TAK-0005 (deel 1 van 5). Migratie 114: tabel `item_categories` (twee niveaus, `parent_id` leeg = hoofdcategorie) en kolom `stock_items.category_id` (nog leeg en niet verplicht). `artikelen/item-categories.js`: opslag en routes `/api/stock/categories` (lijst met aantal artikelen en teller zonder categorie, aanmaken, wijzigen/verplaatsen/uitzetten, verwijderen alleen als leeg, eenmalige startinrichting uit de bovenste twee niveaus van het webshopmenu). Tabblad Categorieën in Artikelen (Beheer). Testdata en tests bijgewerkt.
