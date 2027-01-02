# Telling
Staff freeze a count list, count blind per location (also in the orderpick app), review differences and close the count to book them.
Where: frontend/src/views/voorraad/TellingView.vue, frontend/src/views/orderpick/OrderpickCountView.vue, backend/app/Domains/StockCounts/
ADR: 0030, 0180

## Takeover (TAK-0098)
`tellingen:import-oud --auto` takes counts, lines and entries from the old app (same ids, rerunnable, runs once per start via `stockCountImport`). Where: backend/app/Domains/StockCounts/LegacyStockCountImport.php.

## Count sheet and Excel import (TAK-0029, TAK-0096)
GET /api/stock/count-sheet (filters category, supplier, brand, only_with_stock) gives the Tellijst (a sub-article without a category or brand of its own follows its article group, in the filter and in the column Categorie; Melding: TAK-0675); POST /api/stock/count-import checks it (value difference per line + totals) and books it; with errors_file=1 it returns the error lines as xlsx. Where: backend/app/Domains/Stock/Count*.php, frontend/src/components/articles/CountImportCard.vue.

Numbering (Melding: TAK-0190): VT<year>-NN = highest number of the year + 1 under an advisory lock on start, so two starts at the same moment never get the same number and a number is never given out again.

## Count per category (TAK-0322)
"Nieuwe telling" (interim) can be limited to categories (subcategories included) and a supplier: only those articles are frozen. Booking stock for many articles at once: see stock-booking.md.
Freezing (TAK-0389): a new count locks the stock of its articles, so a booking at the same moment falls before or after the freeze. A later entry on a line never moves its moment backwards. The Excel import takes up to 5000 rows, and choosing another file asks again whether wrong rows may be skipped.

Goods off the shelf (TAK-0520, ADR 0180): material of a job without a final nacalculatie and goods of an order in picking are not booked off yet, so the count treats them as present (column "Uit schap", with the work order or order). Where: backend/app/Domains/StockCounts/OffShelf.php, WorkOrders/WorkOrderGoods.php, Orderpick/PickedGoods.php. The counter stays blind.

Closing window (TAK-0538): shows how many uncounted lines have stock, their value and the ten largest, computed with the same rule as "Tellen als 0" (`StockCounts::writeOffAsZero`, field `write_off` of GET /api/stock-counts/{count}). Without `gegevens.inkoopprijzen` no value, ordered by quantity.

Excel count import (TAK-0522): the check names the heading it does not know, and warns when stock moved after the sheet was made.
Counting outside the count screen (TAK-0548): "Voorraad boeken" and "Mutatie boeken" with kind Telling, the Excel count import and "Voorraad klopte niet" of a picker add the goods off the shelf too, through the interface `Stock/ShelfGoods` (bound to `StockCounts/OffShelf`). Such a count applies at the moment of booking, the check names the documents as a warning, and the movement note says what was added. The article screen gets `off_shelf` in GET /api/stock/articles/{article}.
Corrected during a running count (TAK-0530): when the stock was set to a counted quantity after a line was counted (kind telling, or "Voorraad klopte niet"), closing books nothing for that line (`corrected`, resolution `nageteld`, "Daarna al gecorrigeerd"). An ordinary correction, such as breakage, stays a movement.
Counting on the phone (TAK-0530): quantities are text fields read with `readNumber` ("1.250" is 1250). A slow answer never moves the screen away from the article the counter has chosen meanwhile.
Count per location (TAK-0543): "Nieuwe telling" can be limited to locations, in walking order, with "Zonder locatie" for articles that have none (`GET /api/stock-counts/locations`, at most 200). An unknown location gives 409 `unknown_locations`.
