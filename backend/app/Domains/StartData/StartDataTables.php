<?php

namespace App\Domains\StartData;

/**
 * What a new production Hub takes over from the stack it is filled from, once (Melding: TAK-0625, ADR 0192): articles,
 * suppliers, prices and the choices of the organisation. Every other table stays behind: customers, orders, accounts,
 * sessions, keys and the content of the shop.
 *
 * Every table with tenant_id is in COPY or in LEAVE, and every setting in SETTINGS or LEFT_SETTINGS: StartDataTablesTest
 * fails on a new one, so somebody decides whether it comes along.
 *
 * @phpstan-type StartTable array{order?: literal-string, clear?: list<string>, sealed?: list<string>, late?: string, set?: array<string, int>}
 */
final class StartDataTables
{
    /**
     * The tables that come along, in the order they are written (a table after the ones it points at).
     * - `order`: extra order for a table that points at itself;
     * - `clear`: columns that point at something that stays behind, written empty;
     * - `sealed`: columns encrypted with the key of the stack; they travel decrypted and get the key of the new one;
     * - `late`: a column that points at the same table, filled when every row is there;
     * - `set`: columns that start with a fixed value.
     *
     * @var array<string, StartTable>
     */
    public const array COPY = [
        'shipping_classes' => [],
        'item_categories' => ['order' => 'level'],
        'item_units' => [],
        'main_groups' => [],
        'sub_groups' => [],
        'price_settings' => [],
        'price_groups' => [],
        'price_group_rules' => [],
        'freight_settings' => [],
        'spec_attributes' => [],
        'category_spec_attributes' => [],
        'delivery_locations' => [],
        'suppliers' => [],
        'supplier_contacts' => [],
        // A variant points at its group article.
        'articles' => ['order' => 'group_id is not null'],
        'article_aliases' => ['clear' => ['created_by']],
        'article_components' => [],
        'article_cost_changes' => ['clear' => ['created_by']],
        'article_cost_history' => ['clear' => ['created_by']],
        'article_documents' => ['sealed' => ['data']],
        'article_images' => ['sealed' => ['data', 'thumb', 'medium']],
        'article_packagings' => ['late' => 'parent_id'],
        'article_related' => [],
        'article_spec_values' => [],
        'article_pump_curves' => [],
        'series_variants' => [],
        'series_readings' => [],
        'article_suppliers' => [],
        'article_supplier_packs' => [],
        'freight_rules' => [],
        'supplier_discount_rules' => [],
        'supplier_price_lists' => ['clear' => ['created_by']],
        'supplier_prices' => [],
        'supplier_price_changes' => ['clear' => ['created_by']],
        'supplier_price_history' => ['clear' => ['created_by']],
        'shop_article_terms' => [],
        'shop_category_discounts' => [],
        'stock_locations' => [],
        // Location, minimum and order quantity; the numbers start at zero and come from a count.
        'stock_levels' => ['set' => ['on_hand' => 0]],
        'sprinkler_library' => ['clear' => ['updated_by']],
        'quote_terms_files' => ['clear' => ['created_by'], 'sealed' => ['data']],
    ];

    /** Tables that are matched on their key instead of copied: a new stack already has the fixed roles. */
    public const array MERGED = ['roles', 'settings'];

    /** @var list<string> The tables that stay behind. */
    public const array LEAVE = [
        // People, sign-in and keys.
        'users', 'news_reads', 'notes', 'oauth_grants', 'push_subscriptions', 'shop_sessions',
        // Customers and what they asked, bought or got.
        'customers', 'customer_notes', 'customer_price_agreements', 'debtors', 'inquiries', 'inquiry_numbers', 'inquiry_photos', 'inquiry_messages', 'inquiry_files', 'inquiry_lessons', 'site_figures', 'order_drafts',
        'season_reminders_sent', 'service_requests', 'service_request_photos', 'shop_project_lists', 'shop_project_list_lines', 'shop_stock_alerts',
        'web_orders', 'web_order_lines', 'web_order_changes', 'web_order_backorder_log', 'web_order_payments', 'web_order_refunds',
        'web_order_shipments', 'web_order_shipment_lines', 'web_order_slips', 'web_returns', 'web_return_lines', 'sales_shipments', 'sales_shipment_mails',
        'quotes', 'quote_lines', 'quote_instalments', 'invoices', 'invoice_lines', 'invoice_payments', 'invoice_reminders',
        'visma_customers', 'visma_invoices', 'visma_log',
        'plans', 'plan_drawing_contacts', 'plan_history', 'plan_recognitions',
        'work_orders', 'work_order_costings', 'work_order_extras', 'work_order_hours', 'work_order_materials', 'work_order_photos',
        // Purchasing and stock movements of the test stand.
        'purchase_orders', 'purchase_order_lines', 'purchase_order_documents', 'purchase_order_events', 'purchase_order_photos', 'purchase_order_parcels', 'purchase_proposal_dismissals',
        'shipments', 'shipment_documents', 'shipment_legs', 'shipment_orders', 'shipment_transport_orders', 'freight_invoices', 'freight_invoice_layers', 'stock_files',
        'stock_cost_entries', 'stock_count_entries', 'stock_count_lines', 'stock_counts', 'stock_layers', 'stock_movements', 'stock_reservations',
        // Content and figures of the new shop: taken over at its go-live.
        'shop_content', 'shop_images', 'shop_redirects', 'shop_terms_versions', 'shop_funnel_days', 'shop_search_misses',
        // The website aquatechservice.nl: taken over from the website itself (ADR 0196).
        'site_pages', 'site_page_layouts', 'site_services', 'site_service_photos', 'site_projects', 'site_project_photos', 'site_steps', 'site_reviews',
        'site_files', 'site_lighter_photos', 'site_settings', 'site_page_views', 'site_cookie_answers', 'site_contact_clicks', 'site_clarity_days',
        // The stack's own records.
        'ai_usage', 'app_logs', 'audit_log', 'category_tree_imports', 'fk_orphans', 'health_log_entries', 'monitor_incidents', 'news', 'release_notes',
    ];

    /** @var list<string> The settings that come along: choices of the organisation, no keys and no addresses of the stack. */
    public const array SETTINGS = [
        'auditRetentionDays', 'logRetentionDays', 'logErrorRetentionDays', 'ipRetentionDays', 'guestOrderRetentionDays',
        'aiModel', 'aiDailyLimit', 'aiHourlyPerIp', 'aiEurCentsPerUsd', 'relatedAiModel', 'descriptionAiModel', 'descriptionBulkDailyItems', 'relatedAiDailyItems',
        'deliveryRules', 'shopShipping', 'shippingIslands', 'shippingClassesSeeded', 'shopPaymentOptions', 'shopReturnOptions', 'shopQuoteRequestMinEuro',
        'pwaAttentionDays', 'labelTemplates', 'paymentReminders', 'quoteFollowUp', 'seasonReminders', 'modules', 'theme',
        'documentLayout', 'documentLayoutInstallation', 'quoteProfile', 'dashboardKpis', 'invoicing', 'quoting', 'quoteTemplates', 'paymentSchedules',
        'installationTemplates', 'mailLayout', 'mailTemplates',
    ];

    /** @var list<string> The settings that stay behind; the names that end in Import (outcome of an old take-over) do so too. */
    public const array LEFT_SETTINGS = [
        // Addresses, keys and connections: entered again in production, never the test ones.
        'appPublicUrl', 'shopPublicUrl', 'anthropicApiKey', 'aiEnabled', 'mollieApiKey', 'dpd', 'aisStream', 'routeService', 'goExpress', 'dhlTracking', 'captcha',
        'mailGraphTenantId', 'mailGraphClientId', 'mailSender', 'mailGraphSecret', 'mailGraphSecretUntil',
        'microsoftLoginTenantId', 'microsoftLoginClientId', 'microsoftLoginSecret', 'microsoftLoginSecretUntil', 'microsoftLoginTrustMfa',
        'visma', 'vismaApp', 'vismaSecrets', 'healthApi', 'pushVapid', 'pushAttentionSeen',
        'backupDrive', 'backupDriveSecrets', 'backupDriveState', 'backupDriveCheck', 'backupPullApi', 'inquiriesShopApi', 'inquiriesServiceApi', 'inquiryMailTenantId', 'inquiryMailClientId', 'inquiryMailSecret', 'inquiryMailSecretUntil', 'inquiryMailState', 'backupRestoreTestRemote', 'backupRemoteCopy', 'backupKeyProof',
        // Names of accounts that stay behind.
        'customerNoteDefaultUser', 'projectResults',
        // Of the stack itself, or of the content of the new shop.
        'debugMode', 'planCorpus', 'monitoring', 'monitoringState', 'legacySettings', 'takeoverFailures', 'shopSeo', 'shopMeasurement',
    ];
}
