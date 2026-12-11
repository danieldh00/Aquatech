---
titel: Verpakking van verpakkingen, met voorraad en kostprijs per verpakking
---

## Nieuws
- [voorraad, beheer] Een verpakking kan nu uit een andere verpakking bestaan: een doos van 13 zakken van 100 stuks is 1300 stuks. Bij Verpakkingen kies je "Bestaat uit" en het aantal; het totaal rekent zichzelf uit (hoogstens drie niveaus).
- [voorraad, beheer] Bij Verpakkingen zie je per verpakking de voorraad en de kostprijs (alleen ter info), en de voorraad van het artikel in verpakkingen, bijvoorbeeld 12 × Doos + 4 × Zak. Een verpakking heeft geen eigen voorraad of voorraadwaarde; verkoop van een doos boekt altijd af in stuks.

## Changelog
TAK-0010 deel 2. Migratie 117: `item_packagings.parent_id` en `parent_qty` (nullable, alleen toevoegen). `factor` blijft het aantal basiseenheden en wordt bij een verpakking van een verpakking afgeleid (factor van de onderliggende × aantal), dus afboeken (`stockQtyOf`/`stockLinesOf`) en de vorige appversie werken ongewijzigd. `sanitizePackagings` weigert een kring, een onbekende onderliggende verpakking en meer dan drie niveaus. `GET|PUT /api/stock/items/:id/packagings` geven daarnaast `onHand`, per verpakking `stock` (voorraad ÷ factor, naar beneden), `costPrice` (kostprijs × factor, alleen tonen) en `parentCode`, en `breakdown` (uitsplitsing, `breakdownOf`). Scherm: kolom Bestaat uit, Voorraad en Kostprijs in het blok Verpakkingen. Tests: `packagings.test.js`, `packaging-cart.test.js`.
