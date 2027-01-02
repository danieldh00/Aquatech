# One Excel file for articles (TAK-0674, part 1)
- Added: columns Merk, Fabrikantcode, "Bestellen per webshop", Minimum and Maximum voorraad; sheet "Leveranciers" (one row per article and supplier); sheet "Keuzes" for the dropdowns; export by search term, brand or category.
- The import takes as many articles as the export gives (5000) and writes a large file in parts.
- At most 2000 new articles per file.
- Measured with 5000 articles and 2 suppliers each: 3.4 s and 90 MB when nothing changes, 14 s and 109 MB when nearly every cell changes (PHP-FPM has 128 MB). 2000 new articles: 10 s.
- "Bulk bewerken": the check names a new sale price only when a proposal really follows.
- No migration. The same code names on the other screens and Excel files: TAK-0676.
