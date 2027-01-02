---
titel: Eén Excel-bestand voor artikelen, met leveranciers
bump: minor
---

## Nieuws
- [artikelen.importexport] In het Excel-bestand van de artikelen vul je nu ook merk, fabrikantcode, "Bestellen per webshop" en de minimum en maximum voorraad in.
- [artikelen.importexport] Je kunt ook alleen de artikelen van een merk, categorie of zoekterm exporteren. Een bestand mag 5000 artikelen hebben.
- [gegevens.inkoopprijzen] Op het nieuwe tabblad Leveranciers vul je per artikel meer leveranciers in, met leverancierscode, inkoopprijs, bestelaantal, levertijd en voorkeur.
- [gegevens.inkoopprijzen] De controle van "Bulk bewerken" noemt een nieuwe verkoopprijs alleen nog als die echt bij Prijzen na te kijken komt.

## Changelog
De artikelexport en -import hebben de kolommen Merk, Fabrikantcode, Bestellen per webshop, Minimum en Maximum voorraad, het tabblad "Leveranciers" (`SupplierSheet`) en het tabblad "Keuzes" voor de keuzelijsten. De export kent `search`, `brand` en `category_id`. De import gaat tot 5000 artikelen en slaat een groot bestand in delen op (`next`, `from`). Een onbekend merk of een onbekende leverancier is een fout. De kolom "Fabrikantcode" is nu de code van de fabrikant; het nummer van de leverancier heet "Leverancierscode". Geen migratie. (Melding: TAK-0674) Een nummer dat later op een oude inkooporder wordt ingevuld, blijft staan bij het opruimen van vervoerdersgegevens.
