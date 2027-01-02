# A category holds its sub-articles in stock work (Melding: TAK-0675)

- Cause: the count sheet, "Voorraad boeken" and "Nieuwe telling" filtered on the article's own `category_id`. Most sub-articles have none and take it from their article group, so they were left out.
- Fix: one query scope, `Article::ownOrOfGroup`, used by `CountSheetExport`, `BookArticles`, `ArticleDirectory::idsOf` and `ArticleDirectory::sellableIn` (which had the rule written out). An own category still wins. The count sheet uses the same rule for the brand and for the column Categorie.
- The supplier filter needed no change: supplier lines are on the sub-articles themselves.
- No migration, no change to the Excel layout.
