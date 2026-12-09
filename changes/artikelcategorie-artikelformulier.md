---
titel: Categorie kiezen bij een artikel
---

## Nieuws
- [voorraad] In het artikelformulier kies je nu een hoofdcategorie en een tweede categorie. Bij een nieuw artikel is dat verplicht en bij het wijzigen van een artikel ook. Subartikelen nemen de categorie van hun artikelgroep over; wijzig je die bij de artikelgroep, dan gaan alle subartikelen mee.

## Changelog
Melding: TAK-0005 (deel 2 van 5). `stock_items.category_id` (migratie 114) wordt gebruikt: `categoryId` in de artikel-API (aanmaken, wijzigen, lijst, detail); validatie in `stock.js` (`categoryProblem`: tweede categorie van de eigen omgeving, niet uitgezet). Verplicht in `POST` en `PUT /api/stock/items` (niet bij alleen archiveren en niet bij subartikelen); noodschakelaar `ITEM_CATEGORY_REQUIRED=0`, in de tests standaard uit. Subartikelen erven bij aanmaken (`setSubItems`), bij een wijziging van de artikelgroep en bij samenvoegen. Daarnaast uit de review van deel 1: de startinrichting controleert op een lege lijst binnen de transactie en slaat dubbele hoofdcategorieën over; een gelijktijdige dubbele naam geeft 409 in plaats van 500.
