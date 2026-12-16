# Artikelen
Staff keep articles and article groups with sub-articles, with code, unit, VAT, price, packagings, suppliers and aliases, and find them by name, code or EAN.
Where: frontend/src/views/ArtikelenView.vue, frontend/src/components/articles/ArticleSubItems.vue, frontend/src/views/ArtikelView.vue, backend/app/Domains/Articles/Article.php, frontend/src/components/articles/
ADR: 0023
Bulk: archive, category, unit, stock keeping and prices (with an effective date for the purchase price, planned in article_cost_changes) on ticked rows or on everything within the filter (GET /api/articles/ids, max 500).

Cost price history (TAK-0118): every change of an article's purchase price (article form, receipt, count, bulk, import, invoice) is a row in `article_cost_history` (old/new price, source), also for an article without supplier; prices from a supplier price list or typed supplier price stay in `supplier_price_history` only. Shown in the price history card of the article (`GET /api/purchasing/articles/{id}/price-history`).

Stock figures and Mutatie boeken (TAK-0078): the top of every article that is not a group shows the five figures and "Mutatie boeken", whatever "Voorraad bijhouden" says; a failed stock request shows its message with "Opnieuw proberen" instead of hiding the block silently.
Manufacturer fields (TAK-0050): "Productnaam bij de fabrikant" and "Notitie voor de fabrikant" are multi-line `UiTextarea grow` fields; line breaks are saved and print on the purchase order.
"Laten leveren door leverancier" (TAK-0052) is only ever set by the article form or the bulk edit; linking a supplier, adding a sub-article or a price list import never ticks it (test in `CustomerOrderSupplyTest`).
