# Category filter and value of a selection on Voorraad (TAK-0678)
- Voorraad has a category filter (with the categories below it; a sub-article without a category counts in that of its main article), also for "Stand op" and the Excel file.
- With a search, a category or a "Toon" choice all four tiles count the articles found, over all pages. The value tile names what it counts. Without a filter it is all stock, as before.
- The value of a selection is rounded per article, so it is exactly the sum of the column. All stock is rounded once, as before; that can differ by cents.
- The Excel file ends with a total row without an article code, so reading the file in as a count skips it.
- No migration.
