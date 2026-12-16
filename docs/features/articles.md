# Artikelen
Staff keep articles and article groups with sub-articles, with code, unit, VAT, price, packagings, suppliers and aliases, and find them by name, code or EAN.
Where: frontend/src/views/ArtikelenView.vue, frontend/src/components/articles/ArticleSubItems.vue, frontend/src/views/ArtikelView.vue, backend/app/Domains/Articles/Article.php, frontend/src/components/articles/
ADR: 0023
Bulk: archive, category, unit, stock keeping and prices (with an effective date for the purchase price, planned in article_cost_changes) on ticked rows or on everything within the filter (GET /api/articles/ids, max 500).

Cost price history (TAK-0118): every change of an article's purchase price (article form, receipt, count, bulk, import, invoice) is a row in `article_cost_history` (old/new price, source), also for an article without supplier; prices from a supplier price list or typed supplier price stay in `supplier_price_history` only. Shown in the price history card of the article (`GET /api/purchasing/articles/{id}/price-history`).
