---
titel: Tellijst met meer filters, waardeverschil en foutenbestand
---

## Nieuws
- [voorraad] De tellijst kun je nu beperken op leverancier, merk en alleen artikelen met voorraad. Bij het controleren van de telling zie je het waardeverschil, en de regels met een fout kun je als Excel-bestand downloaden.

## Changelog
TAK-0096: `GET /api/stock/count-sheet` kent `supplier`, `brand` en `only_with_stock`; `CountSheet` leest ook de kop "Inkoopprijs per eenheid (excl. btw)"; de preview van `POST /api/stock/count-import` geeft `value_difference_cents` per regel en `totals`; `errors_file=1` geeft de foutregels als xlsx. De bestaande tellijst-indeling blijft (de 24-koloms voorraadexport is niet uitgebreid).
