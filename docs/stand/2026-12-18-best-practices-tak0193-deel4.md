# Best practices part 4 (TAK-0193)

1. **What is there**
   - `frontend/src/views/offertes/useQuoteEditor.ts` and `frontend/src/views/werkorders/useWorkOrderEditor.ts` hold all
     state and actions of the quote and work order screens. The view calls the composable, `provide`s it under
     `QUOTE_EDITOR` / `WORK_ORDER_EDITOR`, and the blocks (`QuoteCustomerCard`, `QuoteDetailsCard`, `QuoteTemplateCard`,
     `QuoteLinesCard`, `QuoteDialogs`, `WorkOrderCustomerCard`, `WorkOrderPlanningCard`, `WorkOrderStepsCard`,
     `WorkOrderMaterialsCard`, `WorkOrderStockCard`, `WorkOrderBookingsCard`, `WorkOrderDialogs`) read it with
     `useQuoteEditorContext()` / `useWorkOrderEditorContext()`. OfferteView 489 lines, WerkorderView 424.
     The rendered DOM was compared before/after (open, accepted/locked, new) and is identical.
   - FormRequests for Archive, PrePickSlips, DirectReceipt, order documents (`OrderDocumentFileRequest` for read, invoice,
     freight and keep), conversations, order dates/tracking, AIS, shipment documents, quote from plan, season reminder
     subscription, warehouse location order, keyword lists, sales shipment list, transport order convert.
   - Convention baselines: `inline_validate` 22 -> 6, `request_all` 1 -> 0, `raw_db_without_tenant` 10 -> 0, index keys
     OfferteView 1 -> 0.
   - `signal` on fetchQuote(s), searchQuoteCustomers/Articles, fetchWorkOrder(s), fetchStaff, fetchStockPanel; used by the
     two editors, OffertesView, WerkordersView and PlanningView.
2. **Deliberately left**
   - The 6 storefront HTML form handlers (`Storefront/Forms/*`, `ProfilePageController`) validate assembled values and
     render the form again with the error; a FormRequest (JSON 422 / redirect) does not fit them.
   - `LearnPlanController` answers 400 `invalid_samples` like the old app; a FormRequest would make that 422.
   - Foreign keys from invoices, stock movements, reservations and purchase orders to work orders and web orders: tried as
     a migration; 18 tests fail because the old-data importers (stock before work orders/webshop, invoices before work
     orders) and test fixtures write the link before the parent exists. Needs the importers to write those links in the
     step of the parent first (failing: LegacyStockImportTest, LegacyInvoiceImportTest, LegacyOrderImportTest,
     LegacyPurchasingImportTest, StockTest, OrderStockTest, ArticlesStockColumnsTest, GoodsReceiptTest, DashboardKpisTest).
3. **Next** split of other >500-line views (pattern: composable + provide/inject + blocks), immediate watches, `as` casts,
   eslint-plugin-vuejs-accessibility, coverage over views, e2e for offerte/factuur/checkout.
