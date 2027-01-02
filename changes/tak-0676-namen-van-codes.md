---
titel: Overal dezelfde namen voor de drie codes van een artikel
---

## Nieuws
- [artikelen.inzien] De codes van een artikel heten nu op de schermen en in de Excel-bestanden hetzelfde: EAN-code (streepjescode), Fabrikantcode (van de fabrikant) en Leverancierscode (van een leverancier). Achter het vraagteken staat wat elke code is.
- [artikelen.importexport] In een prijslijst wordt een kolom "Fabrikantcode" niet meer gelezen als de code van de leverancier. Noem die kolom "Leverancierscode".
- [artikelen.importexport] In het voorbeeldbestand voor nieuwe artikelen heten de kolommen nu "Leverancier (nummer)" en "Leverancierscode". Een ouder bestand werkt ook nog.
- [artikelen.inzien] Kies je een categorie in de artikellijst of bij het exporteren, dan komen ook de subartikelen mee die hun categorie van de artikelgroep hebben.

## Changelog
De code van de leverancier (`article_suppliers.supplier_sku`) heet overal "Leverancierscode": artikelscherm, inkooporder (scherm, PDF, Excel), besteladvies, prijslijst, "Specificaties in Excel" en het voorbeeld voor nieuwe artikelen. De prijslijst leest "Fabrikantcode" nooit als code van de leverancier, ook niet via de onthouden kolomkeuze (`ignores_manufacturer_code`). Het Excel-bestand van Voorraad boeken volgt apart. Geen migratie. (Melding: TAK-0676)
