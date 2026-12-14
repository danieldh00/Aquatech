// GEGENEREERD door tools/generate-row-types.js (npm run row-types): niet met de hand wijzigen.
// Het datamodel voor de typecontrole: per tabel een rij zoals de app die uit de database leest
// (BIGINT/NUMERIC = number, tijdstippen en jsonb = tekst, boolean = 1 of 0; zie database/pg-types.js).
// Gebruik: `/** @type {import("../database/row-types").StockItemsRow} */` of `@param {import(…).InvoicesRow} row`.
// @ts-check

/**
 * Een rij uit de tabel account_tokens.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   user_id: string,
 *   purpose: string,
 *   token_hash: string,
 *   email: string,
 *   expires_at: string,
 *   used_at: string|null,
 *   created_at: string,
 * }} AccountTokensRow
 */

/**
 * Een rij uit de tabel ai_usage.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   user_id: string|null,
 *   feature: string,
 *   model: string,
 *   status: string,
 *   input_tokens: number,
 *   output_tokens: number,
 *   cache_read_tokens: number,
 *   cache_write_tokens: number,
 *   duration_ms: number,
 *   cost_usd_micro: number,
 *   cost_eur_micro: number,
 *   detail: string,
 *   created_at: string,
 * }} AiUsageRow
 */

/**
 * Een rij uit de tabel app_logs.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   scope: string,
 *   created_at: string,
 *   level: string,
 *   source: string,
 *   request_id: string,
 *   error_code: string,
 *   message: string,
 *   data: string,
 *   duration_ms: number,
 *   repeat_count: number,
 *   first_at: string|null,
 * }} AppLogsRow
 */

/**
 * Een rij uit de tabel audit.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   user_id: string|null,
 *   action: string,
 *   detail: string,
 *   ip: string,
 *   created_at: string,
 * }} AuditRow
 */

/**
 * Een rij uit de tabel debtors.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   number: number,
 *   name: string,
 *   contact: string,
 *   address: string,
 *   email: string,
 *   phone: string,
 *   vat_number: string,
 *   match_key: string,
 *   customer_id: string|null,
 *   shop_customer_id: string|null,
 *   source: string,
 *   created_at: string,
 *   updated_at: string,
 *   visma_customer_id: string|null,
 * }} DebtorsRow
 */

/**
 * Een rij uit de tabel freight_invoice_layers.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   invoice_id: string,
 *   layer_id: string,
 *   item_id: string,
 *   amount: number,
 *   created_at: string,
 * }} FreightInvoiceLayersRow
 */

/**
 * Een rij uit de tabel freight_invoices.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   invoice_number: string,
 *   carrier: string,
 *   invoice_date: string,
 *   amount: number,
 *   note: string,
 *   created_by: string,
 *   created_at: string,
 * }} FreightInvoicesRow
 */

/**
 * Een rij uit de tabel history.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   user_id: string|null,
 *   plan_id: string|null,
 *   action: string,
 *   title: string,
 *   customer: string,
 *   address: string,
 *   summary: string,
 *   snapshot: string|null,
 *   ip: string,
 *   created_at: string,
 *   updated_at: string,
 * }} HistoryRow
 */

/**
 * Een rij uit de tabel impersonations.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   admin_id: string,
 *   user_id: string,
 *   grant_id: string|null,
 *   reason: string,
 *   started_at: string,
 *   expires_at: string,
 *   ended_at: string|null,
 *   ended_reason: string|null,
 *   mode: string,
 * }} ImpersonationsRow
 */

/**
 * Een rij uit de tabel invoice_payments.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   invoice_id: string,
 *   mollie_id: string,
 *   status: string,
 *   amount: number,
 *   checkout_url: string,
 *   method: string,
 *   mode: string,
 *   created_at: string,
 *   paid_at: string|null,
 * }} InvoicePaymentsRow
 */

/**
 * Een rij uit de tabel invoice_reminders.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   invoice_id: string,
 *   step_key: string,
 *   status: string,
 *   sent_at: string,
 *   sent_to: string,
 *   reason: string,
 *   days_overdue: number,
 * }} InvoiceRemindersRow
 */

/**
 * Een rij uit de tabel invoices.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   number: string|null,
 *   status: string,
 *   kind: string,
 *   credit_of: string|null,
 *   customer_id: string|null,
 *   customer_name: string,
 *   work_order_id: string|null,
 *   quote_id: string|null,
 *   invoice_date: string,
 *   due_date: string,
 *   subtotal: number,
 *   vat_total: number,
 *   total: number,
 *   data: string,
 *   stock_booked: number,
 *   finalized_at: string|null,
 *   paid_at: string|null,
 *   credited_at: string|null,
 *   exported_at: string|null,
 *   created_by: string|null,
 *   created_at: string,
 *   updated_at: string,
 *   debtor_id: string|null,
 *   shop_order_id: string|null,
 *   sent_at: string|null,
 *   sent_to: string|null,
 *   send_error: string,
 *   visma_invoice_id: string|null,
 *   visma_number: string|null,
 *   visma_synced_at: string|null,
 *   visma_error: string,
 *   archived_at: string|null,
 * }} InvoicesRow
 */

/**
 * Een rij uit de tabel item_aliases.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   item_id: string,
 *   alias: string,
 *   kind: string,
 *   created_at: string,
 * }} ItemAliasesRow
 */

/**
 * Een rij uit de tabel item_categories.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   parent_id: string|null,
 *   name: string,
 *   sort: number,
 *   archived: number,
 *   created_at: string,
 *   freight_mode: string,
 *   freight_pct: number|null,
 *   freight_per_qty: number|null,
 *   freight_unit: string,
 * }} ItemCategoriesRow
 */

/**
 * Een rij uit de tabel item_documents.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   item_id: string,
 *   name: string,
 *   pages: number,
 *   size: number,
 *   content_hash: string,
 *   public: number,
 *   data: string,
 *   created_at: string,
 * }} ItemDocumentsRow
 */

/**
 * Een rij uit de tabel item_images.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   name: string,
 *   mime: string,
 *   width: number|null,
 *   height: number|null,
 *   size: number,
 *   content_hash: string,
 *   source_url: string|null,
 *   data: string,
 *   created_at: string,
 *   thumb: string|null,
 * }} ItemImagesRow
 */

/**
 * Een rij uit de tabel item_packagings.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   item_id: string,
 *   code: string,
 *   name: string,
 *   factor: number,
 *   sale_price: number|null,
 *   business_price: number|null,
 *   ean: string|null,
 *   audience: string,
 *   active: number,
 *   created_at: string,
 *   parent_id: string|null,
 *   parent_qty: number|null,
 * }} ItemPackagingsRow
 */

/**
 * Een rij uit de tabel item_related.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   item_id: string,
 *   related_item_id: string,
 *   position: number,
 *   source: string,
 *   reason: string,
 *   evidence: string,
 *   created_at: string,
 * }} ItemRelatedRow
 */

/**
 * Een rij uit de tabel item_specs.
 * @typedef {{
 *   tenant_id: string,
 *   item_id: string,
 *   status: string,
 *   specs: string,
 *   model: string,
 *   checked_at: string,
 * }} ItemSpecsRow
 */

/**
 * Een rij uit de tabel item_supplier_packs.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   item_id: string,
 *   supplier_id: string,
 *   name: string,
 *   qty: number,
 *   supplier_sku: string,
 *   cost_price: number|null,
 *   position: number,
 *   created_at: string,
 * }} ItemSupplierPacksRow
 */

/**
 * Een rij uit de tabel item_suppliers.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   item_id: string,
 *   supplier_id: string,
 *   supplier_sku: string,
 *   cost_price: number|null,
 *   order_qty: number,
 *   preferred: number,
 *   created_at: string,
 *   lead_days: number|null,
 *   rank: number,
 *   stock_status: string,
 *   gross_price: number|null,
 *   discount_pct: number|null,
 *   price_list_at: string|null,
 *   supplier_product_name: string,
 *   supplier_note: string,
 *   lead_days_min: number|null,
 * }} ItemSuppliersRow
 */

/**
 * Een rij uit de tabel item_text_drafts.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   item_id: string,
 *   description: string,
 *   seo_title: string,
 *   seo_description: string,
 *   warnings: string,
 *   notes: string,
 *   model: string,
 *   base_hash: string,
 *   edited: number,
 *   created_by: string|null,
 *   created_at: string,
 *   updated_at: string,
 * }} ItemTextDraftsRow
 */

/**
 * Een rij uit de tabel item_together.
 * @typedef {{
 *   tenant_id: string,
 *   item_id: string,
 *   other_id: string,
 *   orders_both: number,
 *   orders_item: number,
 *   orders_other: number,
 *   lift: number,
 *   score: number,
 *   computed_at: string,
 * }} ItemTogetherRow
 */

/**
 * Een rij uit de tabel mail_outbox.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   status: string,
 *   attempts: number,
 *   next_attempt_at: string,
 *   last_error: string,
 *   payload: string,
 *   created_at: string,
 *   finished_at: string|null,
 * }} MailOutboxRow
 */

/**
 * Een rij uit de tabel main_groups.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   code: string,
 *   name: string,
 *   sort: number,
 *   archived: number,
 *   created_at: string,
 * }} MainGroupsRow
 */

/**
 * Een rij uit de tabel monitor_incidents.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   scope: string,
 *   check_key: string,
 *   severity: string,
 *   state: string,
 *   title: string,
 *   message: string,
 *   first_at: string,
 *   last_at: string,
 *   resolved_at: string|null,
 *   occurrences: number,
 *   notified_at: string|null,
 *   reminded_at: string|null,
 *   resolved_notified_at: string|null,
 *   notify_error: string,
 * }} MonitorIncidentsRow
 */

/**
 * Een rij uit de tabel news.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   title: string,
 *   body: string,
 *   audience: string,
 *   pinned: number,
 *   author_id: string|null,
 *   author_name: string,
 *   created_at: string,
 *   updated_at: string,
 * }} NewsRow
 */

/**
 * Een rij uit de tabel number_floors.
 * @typedef {{
 *   tenant_id: string,
 *   kind: string,
 *   head: string,
 *   floor: number,
 * }} NumberFloorsRow
 */

/**
 * Een rij uit de tabel oauth_grants.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   user_id: string,
 *   client_id_hash: string,
 *   client_name: string,
 *   redirect_uri: string,
 *   scope: string,
 *   resource: string,
 *   fingerprint: string,
 *   code_hash: string|null,
 *   code_challenge: string,
 *   code_expires_at: string|null,
 *   code_used_at: string|null,
 *   access_hash: string|null,
 *   access_expires_at: string|null,
 *   refresh_hash: string|null,
 *   refresh_expires_at: string|null,
 *   previous_refresh_hash: string|null,
 *   rotated_at: string|null,
 *   created_at: string,
 *   last_used_at: string|null,
 *   expires_at: string,
 *   revoked_at: string|null,
 * }} OauthGrantsRow
 */

/**
 * Een rij uit de tabel plan_recognitions.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   user_id: string|null,
 *   source: string,
 *   image_hash: string,
 *   plan_id: string|null,
 *   model: string,
 *   version: string,
 *   result: string,
 *   samples: string,
 *   created_at: string,
 *   updated_at: string,
 *   corpus_image: string,
 *   corpus_width: number,
 *   corpus_height: number,
 *   corpus_final: string,
 * }} PlanRecognitionsRow
 */

/**
 * Een rij uit de tabel plans.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   owner_id: string,
 *   title: string,
 *   customer: string,
 *   address: string,
 *   data: string,
 *   created_at: string,
 *   updated_at: string,
 *   deleted_at: string|null,
 *   review_status: string,
 *   review_question: string,
 *   review_requested_at: string|null,
 *   reviewed_by: string|null,
 *   reviewed_at: string|null,
 *   submitted_via: string,
 *   archived_at: string|null,
 * }} PlansRow
 */

/**
 * Een rij uit de tabel purchase_order_documents.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   order_id: string,
 *   name: string,
 *   kind: string,
 *   pages: number,
 *   size: number,
 *   content_hash: string,
 *   data: string,
 *   created_by: string,
 *   created_at: string,
 * }} PurchaseOrderDocumentsRow
 */

/**
 * Een rij uit de tabel purchase_order_lines.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   order_id: string,
 *   item_id: string,
 *   position: number,
 *   code: string,
 *   name: string,
 *   unit: string,
 *   supplier_sku: string,
 *   qty: number,
 *   unit_cost: number|null,
 *   received_qty: number,
 *   supplier_product_name: string,
 *   supplier_note: string,
 *   pack_name: string,
 *   pack_qty: number|null,
 * }} PurchaseOrderLinesRow
 */

/**
 * Een rij uit de tabel purchase_orders.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   number: string,
 *   supplier_id: string,
 *   status: string,
 *   expected_date: string,
 *   notes: string,
 *   created_by: string,
 *   created_at: string,
 *   updated_at: string,
 *   ordered_at: string|null,
 *   closed_at: string|null,
 *   supplier_reference: string,
 *   origin: string,
 *   mail_sent_at: string|null,
 *   mail_sent_to: string,
 *   mail_sent_by: string,
 *   mail_error: string,
 *   freight_amount: number|null,
 *   freight_note: string,
 *   web_order_id: string|null,
 *   delivery_kind: string,
 *   delivery_to: string,
 *   tracking_code: string,
 *   tracking_at: string|null,
 *   tracking_mailed_at: string|null,
 * }} PurchaseOrdersRow
 */

/**
 * Een rij uit de tabel purchase_proposal_dismissals.
 * @typedef {{
 *   tenant_id: string,
 *   item_id: string,
 *   dismissed_at: string,
 * }} PurchaseProposalDismissalsRow
 */

/**
 * Een rij uit de tabel quotes.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   owner_id: string,
 *   plan_id: string|null,
 *   number: string,
 *   status: string,
 *   title: string,
 *   customer: string,
 *   total_excl: number,
 *   total_incl: number,
 *   data: string,
 *   created_at: string,
 *   updated_at: string,
 *   deleted_at: string|null,
 *   customer_id: string|null,
 *   share_hash: string|null,
 *   share_token: string|null,
 *   share_url: string|null,
 *   shared_at: string|null,
 *   viewed_at: string|null,
 *   last_viewed_at: string|null,
 *   view_count: number,
 *   sent_at: string|null,
 *   sent_to: string|null,
 *   responded_at: string|null,
 *   acceptance: string|null,
 *   order_id: string|null,
 *   converted_at: string|null,
 *   followup_count: number,
 *   followup_at: string|null,
 *   archived_at: string|null,
 * }} QuotesRow
 */

/**
 * Een rij uit de tabel roles.
 * @typedef {{
 *   tenant_id: string,
 *   role_key: string,
 *   label: string,
 *   description: string,
 *   kind: string,
 *   rights: string,
 *   created_at: string,
 *   updated_at: string,
 * }} RolesRow
 */

/**
 * Een rij uit de tabel season_reminders_sent.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   user_id: string,
 *   reminder_key: string,
 *   year: number,
 *   sent_at: string,
 * }} SeasonRemindersSentRow
 */

/**
 * Een rij uit de tabel service_request_photos.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   request_id: string,
 *   mime: string,
 *   width: number|null,
 *   height: number|null,
 *   size: number,
 *   image: string,
 *   thumb: string,
 *   created_at: string,
 * }} ServiceRequestPhotosRow
 */

/**
 * Een rij uit de tabel service_requests.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   number: string,
 *   customer_id: string|null,
 *   customer_name: string,
 *   kind: string,
 *   urgent: number,
 *   subject: string,
 *   description: string,
 *   address: string,
 *   phone: string,
 *   email: string,
 *   preferred: string,
 *   installation_id: string|null,
 *   status: string,
 *   reply: string,
 *   note: string,
 *   handled_by: string|null,
 *   handled_by_name: string,
 *   work_order_id: string|null,
 *   created_at: string,
 *   updated_at: string,
 * }} ServiceRequestsRow
 */

/**
 * Een rij uit de tabel sessions.
 * @typedef {{
 *   id_hash: string,
 *   tenant_id: string,
 *   user_id: string,
 *   via: string,
 *   fingerprint: string,
 *   created_at: string,
 *   last_seen_at: string,
 *   expires_at: string,
 *   ip: string,
 *   user_agent: string,
 * }} SessionsRow
 */

/**
 * Een rij uit de tabel settings.
 * @typedef {{
 *   tenant_id: string,
 *   key: string,
 *   value: string,
 *   updated_at: string,
 *   updated_by: string|null,
 * }} SettingsRow
 */

/**
 * Een rij uit de tabel shop_content.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   key: string,
 *   draft: string|null,
 *   published: string|null,
 *   previous: string|null,
 *   updated_at: string,
 *   updated_by: string|null,
 *   published_at: string|null,
 *   published_by: string|null,
 * }} ShopContentRow
 */

/**
 * Een rij uit de tabel shop_funnel_days.
 * @typedef {{
 *   tenant_id: string,
 *   day: string,
 *   step: string,
 *   hits: number,
 * }} ShopFunnelDaysRow
 */

/**
 * Een rij uit de tabel shop_images.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   name: string,
 *   mime: string,
 *   width: number|null,
 *   height: number|null,
 *   size: number,
 *   data: string,
 *   created_at: string,
 *   created_by: string|null,
 * }} ShopImagesRow
 */

/**
 * Een rij uit de tabel shop_products.
 * @typedef {{
 *   tenant_id: string,
 *   id: string,
 *   sku: string,
 *   name: string,
 *   price: number|null,
 *   currency: string,
 *   url: string,
 *   image: string,
 *   in_stock: number,
 *   code: string,
 *   categories: string,
 *   parent_id: string|null,
 *   attributes: string,
 *   type: string,
 *   description: string,
 * }} ShopProductsRow
 */

/**
 * Een rij uit de tabel shop_search_misses.
 * @typedef {{
 *   tenant_id: string,
 *   term: string,
 *   hits: number,
 *   first_at: string,
 *   last_at: string,
 * }} ShopSearchMissesRow
 */

/**
 * Een rij uit de tabel shop_sync.
 * @typedef {{
 *   tenant_id: string,
 *   synced_at: string|null,
 *   product_count: number|null,
 *   last_attempt_at: string|null,
 *   last_error: string|null,
 *   orders_after: string|null,
 *   orders_synced_at: string|null,
 *   orders_error: string|null,
 * }} ShopSyncRow
 */

/**
 * Een rij uit de tabel sprinkler_library.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   kind: string,
 *   key: string,
 *   data: string,
 *   updated_at: string,
 *   updated_by: string|null,
 * }} SprinklerLibraryRow
 */

/**
 * Een rij uit de tabel stock_alerts.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   item_code: string,
 *   email: string,
 *   created_at: string,
 * }} StockAlertsRow
 */

/**
 * Een rij uit de tabel stock_cost_entries.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   movement_id: string,
 *   item_id: string,
 *   layer_id: string|null,
 *   qty: number,
 *   unit_cost: number|null,
 *   created_at: string,
 * }} StockCostEntriesRow
 */

/**
 * Een rij uit de tabel stock_cost_prices.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   item_id: string,
 *   price: number,
 *   valid_from: string,
 *   note: string,
 *   user_id: string|null,
 *   user_name: string,
 *   created_at: string,
 * }} StockCostPricesRow
 */

/**
 * Een rij uit de tabel stock_count_entries.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   count_id: string,
 *   line_id: string,
 *   client_id: string,
 *   qty: number,
 *   counted_at: string,
 *   user_id: string|null,
 *   user_name: string,
 * }} StockCountEntriesRow
 */

/**
 * Een rij uit de tabel stock_count_lines.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   count_id: string,
 *   item_id: string,
 *   code: string,
 *   name: string,
 *   unit: string,
 *   ean: string,
 *   location: string,
 *   expected_qty: number,
 *   unit_cost: number|null,
 *   cost_source: string,
 *   counted_qty: number|null,
 *   counted_at: string|null,
 *   counted_by: string|null,
 *   counted_by_name: string,
 *   status: string,
 *   resolution: string|null,
 *   expected_at_count: number|null,
 *   moved_since: number|null,
 *   difference: number|null,
 *   movement_id: string|null,
 * }} StockCountLinesRow
 */

/**
 * Een rij uit de tabel stock_counts.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   number: string,
 *   kind: string,
 *   status: string,
 *   reference_date: string,
 *   reference_year: number,
 *   frozen_at: string,
 *   scope: string,
 *   threshold: string,
 *   note: string,
 *   summary: string,
 *   created_by: string|null,
 *   created_by_name: string,
 *   closed_at: string|null,
 *   closed_by: string|null,
 *   closed_by_name: string,
 *   created_at: string,
 * }} StockCountsRow
 */

/**
 * Een rij uit de tabel stock_items.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   code: string,
 *   name: string,
 *   unit: string,
 *   location: string,
 *   min_qty: number,
 *   on_hand: number,
 *   cost_price: number|null,
 *   notes: string,
 *   archived: number,
 *   created_at: string,
 *   updated_at: string,
 *   sale_price: number|null,
 *   vat_rate: number,
 *   revenue_group: string,
 *   shop_sync: number,
 *   shop_product_id: string|null,
 *   shop_dirty: number,
 *   shop_price_seen: number|null,
 *   shop_stock_seen: number|null,
 *   shop_synced_at: string|null,
 *   shop_error: string,
 *   reorder_qty: number|null,
 *   group_id: string|null,
 *   is_group: number,
 *   attributes: string,
 *   sub_values: string,
 *   archived_by_parent: number,
 *   weight_grams: number|null,
 *   business_price: number|null,
 *   image_id: string|null,
 *   order_pack_size: number,
 *   order_min_qty: number,
 *   price_tiers: string,
 *   stock_managed: number,
 *   unit_content: number|null,
 *   description: string,
 *   specifications: string,
 *   ean: string|null,
 *   price_mode: string,
 *   price_factor: number|null,
 *   seo_title: string,
 *   seo_description: string,
 *   brand: string,
 *   delivery_rules: string,
 *   lead_days_min: number|null,
 *   lead_days_max: number|null,
 *   main_group_id: string|null,
 *   sub_group_id: string|null,
 *   shop_categories: string|null,
 *   transport_cost: number|null,
 *   category_id: string|null,
 *   stock_display: string,
 *   stock_display_days: number|null,
 *   freight_mode: string,
 *   freight_pct: number|null,
 *   freight_per_qty: number|null,
 *   freight_unit: string,
 *   supplier_delivers: number,
 *   promo_kind: string,
 *   promo_value: number|null,
 *   promo_from: string|null,
 *   promo_until: string|null,
 * }} StockItemsRow
 */

/**
 * Een rij uit de tabel stock_layers.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   item_id: string,
 *   movement_id: string|null,
 *   received_at: string,
 *   qty: number,
 *   remaining: number,
 *   unit_cost: number|null,
 *   source: string,
 *   created_at: string,
 *   freight_unit_cost: number|null,
 *   freight_amount: number|null,
 *   freight_source: string,
 * }} StockLayersRow
 */

/**
 * Een rij uit de tabel stock_merges.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   group_id: string,
 *   group_code: string,
 *   group_name: string,
 *   snapshot: string,
 *   created_by: string|null,
 *   created_at: string,
 *   undone_at: string|null,
 * }} StockMergesRow
 */

/**
 * Een rij uit de tabel stock_movements.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   item_id: string,
 *   kind: string,
 *   qty: number,
 *   balance: number,
 *   work_order_id: string|null,
 *   work_order_number: string,
 *   source: string,
 *   note: string,
 *   user_id: string|null,
 *   user_name: string,
 *   created_at: string,
 * }} StockMovementsRow
 */

/**
 * Een rij uit de tabel stock_reservations.
 * @typedef {{
 *   tenant_id: string,
 *   work_order_id: string|null,
 *   item_id: string,
 *   qty: number,
 *   updated_at: string,
 *   web_order_id: string|null,
 *   id: string,
 * }} StockReservationsRow
 */

/**
 * Een rij uit de tabel stock_units.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   name: string,
 *   created_at: string,
 * }} StockUnitsRow
 */

/**
 * Een rij uit de tabel sub_groups.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   main_group_id: string|null,
 *   code: string,
 *   name: string,
 *   sort: number,
 *   archived: number,
 *   created_at: string,
 * }} SubGroupsRow
 */

/**
 * Een rij uit de tabel supplier_contacts.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   supplier_id: string,
 *   sort: number,
 *   name: string,
 *   role: string,
 *   email: string,
 *   phone: string,
 *   mobile: string,
 *   created_at: string,
 * }} SupplierContactsRow
 */

/**
 * Een rij uit de tabel supplier_discount_rules.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   supplier_id: string,
 *   category_id: string|null,
 *   item_id: string|null,
 *   discount_pct: number,
 *   created_at: string,
 * }} SupplierDiscountRulesRow
 */

/**
 * Een rij uit de tabel supplier_price_changes.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   supplier_id: string,
 *   item_id: string,
 *   list_id: string|null,
 *   effective_on: string,
 *   supplier_sku: string,
 *   gross_price: number|null,
 *   discount_pct: number|null,
 *   cost_price: number,
 *   created_at: string,
 * }} SupplierPriceChangesRow
 */

/**
 * Een rij uit de tabel supplier_price_lists.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   supplier_id: string,
 *   effective_on: string,
 *   file_name: string,
 *   changed: number,
 *   added: number,
 *   archived: number,
 *   skipped: number,
 *   created_by: string,
 *   created_at: string,
 * }} SupplierPriceListsRow
 */

/**
 * Een rij uit de tabel suppliers.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   name: string,
 *   contact_name: string,
 *   email: string,
 *   phone: string,
 *   address: string,
 *   notes: string,
 *   archived: number,
 *   created_at: string,
 *   updated_at: string,
 *   code: string,
 *   website: string,
 *   postal_code: string,
 *   city: string,
 *   country: string,
 *   pickup_address: string,
 *   order_email: string,
 *   language: string,
 *   chamber_no: string,
 *   vat_no: string,
 *   bank: string,
 *   iban: string,
 *   bic: string,
 *   creditor_no: string,
 *   currency: string,
 *   payment_days: number|null,
 *   prepayment: number,
 *   deposit_pct: number|null,
 *   min_order_amount: number|null,
 *   production_days: number|null,
 *   transport_days: number|null,
 *   incoterm: string,
 *   franco_amount: number|null,
 *   customer_no: string,
 *   default_discount_pct: number|null,
 *   discount_note: string,
 *   price_list_mapping: string,
 *   vat_status: string,
 *   vat_checked_at: string|null,
 * }} SuppliersRow
 */

/**
 * Een rij uit de tabel support_grants.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   user_id: string,
 *   created_at: string,
 *   expires_at: string,
 *   revoked_at: string|null,
 * }} SupportGrantsRow
 */

/**
 * Een rij uit de tabel tenants.
 * @typedef {{
 *   id: string,
 *   slug: string,
 *   name: string,
 *   created_at: string,
 *   environment: string,
 *   parent_id: string|null,
 *   disabled: number,
 *   updated_at: string|null,
 * }} TenantsRow
 */

/**
 * Een rij uit de tabel users.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   username: string,
 *   display_name: string,
 *   role: string,
 *   kind: string,
 *   password_hash: string|null,
 *   disabled: number,
 *   created_at: string,
 *   last_seen_at: string|null,
 *   platform_admin: number,
 *   must_change_password: number,
 *   email: string,
 *   phone: string,
 *   preferences: string,
 *   customer_group: string,
 *   company_name: string,
 *   kvk_number: string,
 *   vat_number: string,
 *   business_request: string,
 *   wholesale: number,
 *   wholesale_discount: number,
 *   email_verified_at: string|null,
 *   totp_secret: string|null,
 *   totp_enabled_at: string|null,
 *   totp_last_step: number|null,
 *   totp_recovery: string,
 *   address: string,
 *   payment_days: number|null,
 *   document_language: string,
 *   reminders_off: number,
 *   archived_at: string|null,
 *   vat_status: string,
 *   vat_checked_at: string|null,
 * }} UsersRow
 */

/**
 * Een rij uit de tabel visma_log.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   created_at: string,
 *   last_at: string,
 *   kind: string,
 *   direction: string,
 *   ok: number,
 *   source: string,
 *   actor: string,
 *   reference: string,
 *   message: string,
 *   repeat_count: number,
 * }} VismaLogRow
 */

/**
 * Een rij uit de tabel web_order_slips.
 * @typedef {{
 *   tenant_id: string,
 *   order_id: string,
 *   file_name: string,
 *   pages: number,
 *   size: number,
 *   data: string,
 *   created_at: string,
 * }} WebOrderSlipsRow
 */

/**
 * Een rij uit de tabel web_orders.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   number: string,
 *   user_id: string|null,
 *   status: string,
 *   customer_name: string,
 *   email: string,
 *   total: number,
 *   data: string,
 *   created_at: string,
 *   updated_at: string,
 *   archived_at: string|null,
 * }} WebOrdersRow
 */

/**
 * Een rij uit de tabel web_returns.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   order_id: string,
 *   user_id: string|null,
 *   number: string,
 *   status: string,
 *   data: string,
 *   created_at: string,
 *   updated_at: string,
 * }} WebReturnsRow
 */

/**
 * Een rij uit de tabel web_sale_lines.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   kind: string,
 *   sold_at: string,
 *   order_id: string|null,
 *   reference: string,
 *   item_id: string|null,
 *   code: string,
 *   name: string,
 *   qty: number,
 *   revenue: number,
 *   movement_id: string|null,
 *   created_at: string,
 * }} WebSaleLinesRow
 */

/**
 * Een rij uit de tabel work_order_hours.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   work_order_id: string,
 *   user_id: string|null,
 *   user_name: string,
 *   work_date: string,
 *   start_time: string,
 *   end_time: string,
 *   break_minutes: number,
 *   minutes: number,
 *   kind: string,
 *   step_id: string,
 *   note: string,
 *   client_id: string|null,
 *   created_by: string|null,
 *   created_at: string,
 *   updated_at: string,
 * }} WorkOrderHoursRow
 */

/**
 * Een rij uit de tabel work_order_materials.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   work_order_id: string,
 *   user_id: string|null,
 *   user_name: string,
 *   used_on: string,
 *   code: string,
 *   description: string,
 *   unit: string,
 *   qty: number,
 *   material_id: string,
 *   note: string,
 *   client_id: string|null,
 *   stock_movement_id: string|null,
 *   created_by: string|null,
 *   created_at: string,
 *   updated_at: string,
 * }} WorkOrderMaterialsRow
 */

/**
 * Een rij uit de tabel work_order_offers.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   work_order_id: string,
 *   to_tenant_id: string|null,
 *   status: string,
 *   message: string,
 *   fee: number|null,
 *   preview: string,
 *   from_name: string,
 *   created_by: string|null,
 *   created_by_name: string,
 *   declined: string,
 *   receiver_tenant_id: string|null,
 *   receiver_name: string,
 *   received_work_order_id: string|null,
 *   responded_by_name: string,
 *   responded_at: string|null,
 *   reason: string,
 *   created_at: string,
 *   updated_at: string,
 *   responded_by_id: string|null,
 * }} WorkOrderOffersRow
 */

/**
 * Een rij uit de tabel work_order_photos.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   work_order_id: string,
 *   uploaded_by: string|null,
 *   kind: string,
 *   caption: string,
 *   customer_visible: number,
 *   mime: string,
 *   width: number|null,
 *   height: number|null,
 *   size: number,
 *   taken_at: string|null,
 *   image: string,
 *   thumb: string,
 *   created_at: string,
 * }} WorkOrderPhotosRow
 */

/**
 * Een rij uit de tabel work_orders.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   owner_id: string,
 *   quote_id: string|null,
 *   plan_id: string|null,
 *   number: string,
 *   status: string,
 *   title: string,
 *   customer: string,
 *   address: string,
 *   planned_date: string|null,
 *   assignee_id: string|null,
 *   data: string,
 *   created_at: string,
 *   updated_at: string,
 *   deleted_at: string|null,
 *   share_hash: string|null,
 *   share_token: string|null,
 *   share_url: string|null,
 *   shared_at: string|null,
 *   viewed_at: string|null,
 *   sent_at: string|null,
 *   sent_to: string|null,
 *   appointment: string|null,
 *   customer_id: string|null,
 *   archived_at: string|null,
 * }} WorkOrdersRow
 */

/**
 * Een rij uit de tabel wp_order_import.
 * @typedef {{
 *   tenant_id: string,
 *   enabled: number,
 *   months: number,
 *   orders_after: string|null,
 *   started_at: string|null,
 *   finished_at: string|null,
 *   error: string|null,
 *   orders_seen: number,
 *   customers_created: number,
 * }} WpOrderImportRow
 */

/**
 * Een rij uit de tabel wp_order_lines.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   wp_order_id: string,
 *   wp_line_id: string,
 *   ordered_at: string,
 *   product_id: string,
 *   variation_id: string,
 *   sku: string,
 *   name: string,
 *   qty: number,
 *   item_id: string|null,
 *   matched_by: string,
 *   created_at: string,
 * }} WpOrderLinesRow
 */

/**
 * Een rij uit de tabel wp_orders.
 * @typedef {{
 *   id: string,
 *   tenant_id: string,
 *   wp_order_id: string,
 *   number: string,
 *   status: string,
 *   ordered_at: string,
 *   customer_name: string,
 *   company: string,
 *   email: string,
 *   phone: string,
 *   total: number,
 *   payment_title: string,
 *   created_at: string,
 * }} WpOrdersRow
 */

module.exports = {};
