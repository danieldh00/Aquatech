---
titel: Categorieën in vaste volgorde en kortere Excel bij Voorraad boeken
---

## Nieuws
- [voorraad.inzien, artikelen.inzien] Elke keuzelijst met categorieën staat nu per hoofdcategorie bij elkaar, met de subcategorieën er direct onder, in dezelfde volgorde als bij Indeling.
- [voorraad.inzien] De Excel van Voorraad boeken toont bij Omschrijving alleen nog de eigen naam van het artikel. De naam van het hoofdproduct staat in een aparte laatste kolom, zodat je erop kunt filteren.

## Changelog
Melding: TAK-0368: `fetchCatalogue()` en `fetchShippingClasses()` leveren de categorieën in boomvolgorde (`categoryTreeOrder`); de schermen sorteren niet meer zelf. `GET /api/webshop/shipping-classes` geeft per categorie ook `sort`.
Melding: TAK-0369: `BookSheetExport` zet alleen de artikelnaam in Omschrijving en krijgt de kolom Hoofdproduct (smal, via de nieuwe optie `maxWidths` van `XlsxWriter`); het inlezen verandert niet.
