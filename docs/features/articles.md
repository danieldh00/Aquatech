# Artikelen
Staff keep articles and article groups with sub-articles, with code, unit, VAT, price, packagings, suppliers and aliases, and find them by name, code or EAN.
Where: frontend/src/views/ArtikelenView.vue, frontend/src/components/articles/ArticleSubItems.vue, frontend/src/views/ArtikelView.vue, backend/app/Domains/Articles/Article.php, frontend/src/components/articles/
ADR: 0023
Bulk: archive, category, unit, stock keeping and prices (with an effective date for the purchase price, planned in article_cost_changes) on ticked rows or on everything within the filter (GET /api/articles/ids, max 500).

Cost price history (TAK-0118): every change of an article's purchase price (article form, receipt, count, bulk, import, invoice) is a row in `article_cost_history` (old/new price, source), also for an article without supplier; prices from a supplier price list or typed supplier price stay in `supplier_price_history` only. Shown in the price history card of the article (`GET /api/purchasing/articles/{id}/price-history`).

Stock figures and Mutatie boeken (TAK-0078): the top of every article that is not a group shows the five figures and "Mutatie boeken", whatever "Voorraad bijhouden" says; a failed stock request shows its message with "Opnieuw proberen" instead of hiding the block silently.
Manufacturer fields (TAK-0050): "Productnaam bij de fabrikant" and "Notitie voor de fabrikant" are multi-line `UiTextarea grow` fields; line breaks are saved and print on the purchase order.
"Laten leveren door leverancier" (TAK-0052) is only ever set by the article form or the bulk edit; linking a supplier, adding a sub-article or a price list import never ticks it (test in `CustomerOrderSupplyTest`).

Wholesale price tiers (TAK-0075): the Webshop card of the article edits the tiers (from quantity, discount %); `discount_bp` goes over the wire, validation matches `UpdateArticleTermsRequest` (quantity >= 2 and unique, discount 0-90%, at most 5).
New supplier from the article (TAK-0077): "+ Nieuwe leverancier" in the Leveranciers block opens `SupplierQuickAdd` (name, order e-mail, country, currency); same `POST /api/suppliers` as the supplier screen, code assigned by the server, an existing name offers to pick that supplier.
Unsaved changes (TAK-0053): `useUnsavedChanges` (`provideUnsavedGuard` per screen, `useDirtyBlock` per block with its own save button) warns on menu, link, back, refresh and closing the tab, naming the dirty blocks. Wired on the article and new-article screens; saving one block never overwrites unsaved input in another.
