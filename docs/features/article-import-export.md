# Import, export en prijzen in bulk
Articles, prices and counts are imported from and exported to Excel, and many prices are changed by percentage or amount after a preview.
Where: frontend/src/views/ImportExportView.vue, frontend/src/components/articles/ArticleBulkPrices.vue, frontend/src/components/articles/NewArticleImportCard.vue, backend/app/Domains/Articles/Bulk/BulkPrices.php, backend/app/Domains/Articles/Http/
ADR: 0042

One file for all article fields (TAK-0674): sheets `Artikelen`, `Leveranciers` and `Keuzes`, the same in the export, the example file and the import (`Articles/Transfer`).
- Sheets are found by name; a file with one sheet of any name still works as the article sheet, and a file with only `Leveranciers` is fine.
- `Artikelen`: also Merk (`shop_article_terms.brand`), Fabrikantcode (`articles.manufacturer_code`), "Bestellen per webshop" (`pack_size`), Minimum and Maximum voorraad (`stock_levels.min_qty`, `reorder_qty`), all through `ArticleExtras`. Changing the two stock limits needs the right `voorraad.bewerken`, as on the stock card. Soort, Artikelgroep and Status are only for reading.
- `Leveranciers` (`SupplierSheet`): one row per article and supplier. A new pair adds, an existing one updates, an empty cell changes nothing and a missing row removes nothing. Two times "ja" for one article is an error; the first supplier of an article becomes the preferred one; a new row without a price takes the Inkoopprijs of the article. Only for who sees purchase prices: others do not get the sheet, and a file with rows on it is refused.
- An unknown brand or supplier is an error in the check; nothing is created. `Keuzes` holds the allowed values for the dropdowns in the cells.
- Export by search term, brand and category (`ArticleSelection`); an article group and its sub-articles stay together.
- Only what the file changes is judged, so every exported row reads back, also of an archived article or one that no longer fits a newer rule.
- Limits: 5000 articles (`ArticleImport::MAX_ROWS`, the export refuses more) of which 2000 new (`MAX_NEW`), 20,000 supplier rows, 10 MB. The check works in blocks of 500 to stay under the 128 MB of PHP-FPM. Of an existing article only the changed fields are validated, and rows before `from` not at all. One request takes about 30 seconds (nginx stops at 60) and answers with `next`; the screen sends the same file again with `from`, until nothing is left. Article groups are written last, because they change their sub-articles and the rows of those are judged against what they had. A row that only became wrong in a later part (the same EAN twice in the file) is in `failed`; only the first request refuses a file with wrong rows. Never rely on a written row being unchanged in the next check: a unit in other capitals or a factor price is not.
- The preview shows at most 500 rows, wrong ones first (`hidden`); the counts are about the whole file.

Export of an article group (TAK-0131): the columns a group has no value for (`ArticleImport::NOT_FOR_GROUP`: prices, EAN, weight, stock management and so on) are written empty on a group row, so a file that is exported and imported again gives no errors on the group rows.

Shipping class column (TAK-0080): `Verzendklasse` holds the name of a shipping class, `volgt` or empty (leave alone); the check shows the change as `Verzendklasse`. It is also allowed on groups and sub-articles.

Rules of the import (Melding: TAK-0385): a new article on a factor gets its sale price at once, an existing one only a proposal (TAK-0165). A composed product keeps its price mode `onderdelen` and its fixed amount. A row for an article group in the new-article file is refused. A file may have 200 columns (`XlsxReader::MAX_COLUMNS`); a wider one is refused, never cut off. Exports read their pages with `lazy()` on code + id (never `lazyById` with another order: that skips rows).

Bulk prices with a later cost date: only the purchase price waits. A factor changed in the same go sets the sale price now, on the current purchase price, and the preview shows that amount; the new purchase price gives a proposal on its date.

Bulk archive: a sub-article that is refused because it is part of a composed product keeps its group active too. The code conversion updates open documents like a single code change (`CodeChange::followOpenDocuments`).
Files saved by Excel itself (TAK-0522): a price such as 12.35 is stored by Excel as 12.350000000000001 and is read as 12.35 (15 significant digits, `XlsxReader`). A text may be 32,767 characters, the maximum of Excel, and is never cut off. A purchase price from an import is in the cost price history and withdraws a price that was planned for later. Every import screen offers "Rijen met fouten overslaan" only when there are wrong rows (`has_errors`), and choosing another file starts the check again (`frontend/src/composables/useImportFile.ts`). The export of orders says so when it stopped at its limit.
