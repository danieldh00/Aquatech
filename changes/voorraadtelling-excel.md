---
titel: Voorraadtelling via Excel
---

## Nieuws
- [voorraad] Voorraadtelling via Excel: de voorraad-export bevat nu de kolommen Geteld aantal, Inkoopdatum en Opmerking telling. Vul ze in (samen met de Inkoopprijs), importeer het bestand met de knop Telling importeren (Excel) en controleer eerst de voorvertoning. Staat een artikel op meer regels, dan wordt elke regel een eigen voorraadlaag met eigen inkoopprijs. Op Alle artikelen kun je ook filteren op Alleen met voorraad.

## Changelog
Melding: TAK-0029. Nieuw `artikelen/stock-count-excel.js` (`GET /api/stock/import-count/fields`, `POST /api/stock/import-count`, recht voorraad, 30 per uur, body-limiet 1 MB): leest de kolommen Artikelcode, Geteld aantal, Inkoopprijs, Inkoopdatum en Opmerking telling op kopnaam uit het blad Voorraad (hoogstens 5000 regels); groepeert per artikelcode, controleert zonder te schrijven (onbekende code, geen getal, negatief, ongeldige datum = het hele artikel niet boeken) en boekt per artikel via `stock.applyCountLines` een mutatie van soort telling (bron `telling-excel`, opmerking "Telling via Excel <datum>"). Eén regel: stand wordt het getelde aantal (erbij = nieuwe laag, eraf = FIFO); meerdere regels: de lagen worden vervangen (`stockCosts.replaceLayers`, oude lagen blijven met rest 0 als historie), volgorde op inkoopdatum, anders bestandsvolgorde. Inkoopprijs van het artikel wordt die van de laatste regel; een lege prijs wist niets; prijs zonder aantal boekt geen mutatie. De voorraad-export is gesorteerd op categorie en omschrijving, heeft de gele invulkolommen, kopregel herhaald bij afdrukken (liggend A4) en een blad Filters; nieuw filter Alleen met voorraad. Het gedeelde importvenster kent `sheetName`, `reduceTable` en een samenvatting (`summary`).
