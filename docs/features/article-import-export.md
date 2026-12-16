# Import, export en prijzen in bulk
Articles, prices and counts are imported from and exported to Excel, and many prices are changed by percentage or amount after a preview.
Where: frontend/src/views/ImportExportView.vue, frontend/src/components/articles/ArticleBulkPrices.vue, frontend/src/components/articles/NewArticleImportCard.vue, backend/app/Domains/Articles/Bulk/BulkPrices.php, backend/app/Domains/Articles/Http/
ADR: 0042

Export of an article group (TAK-0131): the columns a group has no value for (`ArticleImport::NOT_FOR_GROUP`: prices, EAN, weight, stock management and so on) are written empty on a group row, so a file that is exported and imported again gives no errors on the group rows.

Shipping class column (TAK-0080): `Verzendklasse` holds the name of a shipping class, `volgt` or empty (leave alone); the check shows the change as `Verzendklasse`. It is also allowed on groups and sub-articles.
