<?php

namespace App\Domains\Settings;

use App\Domains\Mail\MailPatterns;
use LogicException;

/**
 * Every setting of the app with its type, default and limits. A domain adds its own setting with one line here.
 * Defaults and limits follow the old app (hub/backend/src/platform/settings.js).
 */
final class SettingsRegistry
{
    /**
     * General settings only the fixed role Beheerder (right `beheer`) changes: whoever controls the mailbox of the app can
     * read the links with which a new administrator sets a password (ADR 0168), and whoever controls the sign-in with
     * Microsoft decides who gets in (ADR 0186).
     */
    public const array ADMIN_ONLY = ['mailGraphTenantId', 'mailGraphClientId', 'mailSender', 'mailGraphSecret', 'mailGraphSecretUntil', 'inquiryMailSecret', 'microsoftLoginTenantId', 'microsoftLoginClientId', 'microsoftLoginSecret', 'microsoftLoginSecretUntil', 'microsoftLoginTrustMfa'];

    /** A day as yyyy-mm-dd. */
    private const string DAY = '/^20\d{2}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/';

    /** @var array<string, SettingDefinition>|null */
    private static ?array $definitions = null;

    /**
     * @return array<string, SettingDefinition>
     */
    public static function all(): array
    {
        return self::$definitions ??= [
            // Public address of the app: base of customer links in mails and of the AI connection.
            'appPublicUrl' => SettingDefinition::url(),
            // Beheerders see the details of an error instead of only a general message.
            'debugMode' => SettingDefinition::bool(false),
            // Retention (AVG): audit rows, application log and IP addresses are removed after so many days.
            'auditRetentionDays' => SettingDefinition::int(365, 30, 3650),
            'logRetentionDays' => SettingDefinition::int(14, 1, 90),
            // Error lines (failed background jobs, resolved incidents of the monitoring) are kept longer (ADR 0117).
            'logErrorRetentionDays' => SettingDefinition::int(30, 1, 180),
            'ipRetentionDays' => SettingDefinition::int(90, 1, 3650),
            // Shipped or cancelled webshop orders and handled drawings of guests (no customer card) are anonymised after so many days; 0 = never.
            'guestOrderRetentionDays' => SettingDefinition::int(730, 0, 3650),

            // AI: the organisation's own key (ADR 0005), limits and models.
            'anthropicApiKey' => SettingDefinition::secret(20, 500, hint: true),
            'aiEnabled' => SettingDefinition::bool(true),
            'aiModel' => SettingDefinition::choice(AiModels::DEFAULT, AiModels::SELECTABLE),
            'aiDailyLimit' => SettingDefinition::int(30, 0, 500),
            'aiHourlyPerIp' => SettingDefinition::int(10, 1, 100),
            'aiEurCentsPerUsd' => SettingDefinition::int(86, 50, 200),
            'relatedAiModel' => SettingDefinition::choice(AiModels::LIGHT, AiModels::SELECTABLE),
            'descriptionAiModel' => SettingDefinition::choice(AiModels::LIGHT, AiModels::SELECTABLE),
            'descriptionBulkDailyItems' => SettingDefinition::int(2000, 10, 20000),
            'relatedAiDailyItems' => SettingDefinition::int(1000, 10, 20000),
            // Measuring corpus of the plan recognition (ADR 0118): an approved plan keeps its drawing (encrypted) and the final plan.
            'planCorpus' => SettingDefinition::bool(false),

            // Webshop (ADR 0046): web address of the shop (return after paying, webhook) and the Mollie key.
            'shopPublicUrl' => SettingDefinition::url(),
            'mollieApiKey' => SettingDefinition::secret(30, 60, hint: true),
            // Delivery rules per article category (ADR 0093): {categories: [{category_id, rules}]}; only via /api/webshop/delivery-rules.
            'deliveryRules' => SettingDefinition::internal(),
            // Shipping methods and findability of the shop (ADR 0123): only via /api/webshop/shipping and /api/webshop/seo.
            'shopShipping' => SettingDefinition::internal(),
            'shopSeo' => SettingDefinition::internal(),
            // Shipping classes (Melding: TAK-0080, ADR 0152): island postcodes and the start-set marker, only via /api/webshop/shipping-classes.
            'shippingIslands' => SettingDefinition::internal(),
            'shippingClassesSeeded' => SettingDefinition::internal(),
            // Google Analytics and Clarity IDs of the shop (switch = the modules): only via /api/webshop/measurement.
            'shopMeasurement' => SettingDefinition::internal(),
            // How customers may pay (online, hold hours): only via /api/webshop/payment.
            'shopPaymentOptions' => SettingDefinition::internal(),
            // Cooling-off period of private customers (Melding: TAK-0370): only via /api/webshop/return-settings.
            'shopReturnOptions' => SettingDefinition::internal(),
            // Quote request from the cart of a business customer (ADR 0094): from which amount excl. VAT (whole euros); on/off is
            // the module webshop-offerte.
            'shopQuoteRequestMinEuro' => SettingDefinition::int(500, 1, 1000000),
            // Mobile app, Aandacht nodig (Melding: TAK-0036): days of warning before free time ends and of silence on an order.
            'pwaAttentionDays' => SettingDefinition::int(3, 1, 30),
            // Customer notes (Melding: TAK-0343): the colleague a new note is for unless the writer picks another (user id; empty = nobody).
            'customerNoteDefaultUser' => SettingDefinition::text(36, MailPatterns::GUID),

            // Mail via Microsoft Graph (ADR 0019, 0047): the app registration of the organisation, taken over from the old
            // app with `mail:import-oud`. Without all four the values from the server environment (GRAPH_*) apply.
            'mailGraphTenantId' => SettingDefinition::text(100, MailPatterns::TENANT),
            'mailGraphClientId' => SettingDefinition::text(36, MailPatterns::GUID),
            'mailSender' => SettingDefinition::text(200, MailPatterns::ADDRESS),
            'mailGraphSecret' => SettingDefinition::secret(8, 300),
            // The day that secret ends (yyyy-mm-dd): Bewaking warns a month before (Melding: TAK-0527). Set by the automatic setup.
            'mailGraphSecretUntil' => SettingDefinition::text(10, self::DAY),
            // Sign-in with Microsoft (ADR 0186): an app registration of its own. The tenant is a GUID, never a domain name: it is
            // compared with the tenant in the answer of Microsoft.
            'microsoftLoginTenantId' => SettingDefinition::text(36, MailPatterns::GUID),
            'microsoftLoginClientId' => SettingDefinition::text(36, MailPatterns::GUID),
            'microsoftLoginSecret' => SettingDefinition::secret(8, 300),
            'microsoftLoginSecretUntil' => SettingDefinition::text(10, self::DAY),
            // The second step is left to Microsoft, also when it reports none (ADR 0183). Only right when that tenant requires MFA.
            'microsoftLoginTrustMfa' => SettingDefinition::bool(false),
            // Outcome of the automatic take-over at the first start (`mail:import-oud --auto`): moment and what was found.
            'mailImport' => SettingDefinition::internal(),
            // Outcome of the automatic take-over of the old webshop orders (`webshop:import-oud --auto`): moment and counts.
            'webshopImport' => SettingDefinition::internal(),
            // Outcome of the automatic take-over of stock and purchasing (`voorraad:import-oud --auto`, `inkoop:import-oud --auto`).
            'stockImport' => SettingDefinition::internal(),
            'stockCountImport' => SettingDefinition::internal(),
            // Outcome of taking over plan timeline, AI usage and audit log (historie:import-oud, TAK-0098).
            'historyImport' => SettingDefinition::internal(),
            'customersImport' => SettingDefinition::internal(),
            'articlesImport' => SettingDefinition::internal(),
            // Outcome of taking over the old price factors (part of `artikelen:import-oud --auto`, ADR 0110).
            'priceFactorsImport' => SettingDefinition::internal(),
            // Outcome of taking over the old business discounts and delivery methods per category (artikelen:import-oud, TAK-0098).
            'categoryRulesImport' => SettingDefinition::internal(),
            'shopTermsImport' => SettingDefinition::internal(),
            'shopCategoryNamesImport' => SettingDefinition::internal(),
            // Label templates for article labels (Beheer > Etiketten, ADR 0111).
            'labelTemplates' => SettingDefinition::internal(),
            'purchasingImport' => SettingDefinition::internal(),
            // Supplier PDFs and line manufacturer name/note of purchase orders (inkoop:import-oud, TAK-0098).
            'purchaseExtrasImport' => SettingDefinition::internal(),
            'invoicesImport' => SettingDefinition::internal(),
            // Payment reminders (ADR 0053): steps, days and texts; on/off is the module Betalingsherinneringen. Only via /api/invoices/reminders.
            'paymentReminders' => SettingDefinition::internal(),
            // Quote follow-up (ADR 0133): days and number of reminders; on/off is the module Automatische opvolging. Only via /api/admin/quote-follow-up.
            'quoteFollowUp' => SettingDefinition::internal(),
            'seasonReminders' => SettingDefinition::internal(),
            'invoicePaymentsImport' => SettingDefinition::internal(),
            'vismaImport' => SettingDefinition::internal(),
            'quotesImport' => SettingDefinition::internal(),
            'aiConnectorImport' => SettingDefinition::internal(),
            'plannerImport' => SettingDefinition::internal(),
            'workOrdersImport' => SettingDefinition::internal(),
            'serviceRequestsImport' => SettingDefinition::internal(),
            'newsImport' => SettingDefinition::internal(),
            'articleMediaImport' => SettingDefinition::internal(),
            'shopContentImport' => SettingDefinition::internal(),
            // Outcome of `instellingen:import-oud --auto` (ADR 0085) and the archive of every old setting as it was
            // (read by ParkedSettings; secrets encrypted with the key of this app).
            'settingsImport' => SettingDefinition::internal(),
            'legacySettings' => SettingDefinition::internal(),
            // Steps of that take-over that failed at the last start: step key => moment (never the error itself).
            'takeoverFailures' => SettingDefinition::internal(),

            // Own screens and APIs (Beheer > Modules, Kleuren, Documentopmaak).
            'modules' => SettingDefinition::internal(),
            'theme' => SettingDefinition::internal(),
            'documentLayout' => SettingDefinition::internal(),
            'documentLayoutInstallation' => SettingDefinition::internal(),
            // Company details on documents (name, address, KvK, VAT number, IBAN); edited with Offertes and Facturen.
            'quoteProfile' => SettingDefinition::internal(),
            // DPD connection for labels (Beheer > Koppelingen, ADR 0056); the password is stored encrypted inside it.
            'dpd' => SettingDefinition::internal(),
            // Ship tracking by AIS (TAK-0088): on/off and the encrypted aisstream.io key, only via /api/admin/ais-stream.
            'aisStream' => SettingDefinition::internal(),
            // Route service for travel time (TAK-0364): on/off and the encrypted key, only via /api/admin/route-service.
            'routeService' => SettingDefinition::internal(),
            // GO! Express link (TAK-0035): account, pickup address and limits per service; the password is stored encrypted inside it.
            'goExpress' => SettingDefinition::internal(),
            // Track & trace at DHL (Melding: TAK-0649): the encrypted key, only via /api/admin/dhl-tracking.
            'dhlTracking' => SettingDefinition::internal(),
            // Invisible captcha of the public forms (ADR 0121); the secret is stored encrypted inside it (CaptchaSettings).
            'captcha' => SettingDefinition::internal(),

            // Which KPIs show on the dashboard of administrators, in which order and over which period (ADR 0119).
            'dashboardKpis' => SettingDefinition::internal(),

            // Invoices (ADR 0050): numbering, payment term, texts and revenue categories.
            'invoicing' => SettingDefinition::internal(),

            // Quotes (ADR 0065): numbering, validity, rates, default texts and the mail.
            'quoting' => SettingDefinition::internal(),
            // Resultaat per project (Melding: TAK-0403): whose hours are the own hours of the owner.
            'projectResults' => SettingDefinition::internal(),
            // Quote templates (ADR 0112): fixed texts and standard lines, chosen on a new quote.
            'quoteTemplates' => SettingDefinition::internal(),
            'paymentSchedules' => SettingDefinition::internal(),
            // Templates of an installation post (ADR 0172, Melding: TAK-0361).
            'installationTemplates' => SettingDefinition::internal(),
            // Layout of the e-mails (ADR 0113): logo, header, colours and footer.
            'mailLayout' => SettingDefinition::internal(),
            // Own subject and text per mail template (Beheer > Mail-opmaak); only the changed templates are stored.
            'mailTemplates' => SettingDefinition::internal(),

            // Visma eAccounting (ADR 0051): choices and controls, the own app registration, and the client secret and
            // refresh token (encrypted by VismaSettings, never in an answer).
            'visma' => SettingDefinition::internal(),
            'vismaApp' => SettingDefinition::internal(),
            'vismaSecrets' => SettingDefinition::internal(),

            // Back-ups (ADR 0114, 0115): the copy on Google Drive (choices, encrypted client secret and refresh token,
            // folder and log) and the scheduled check of that copy. Only via /api/admin/backups, never in an answer.
            // Bewaking (ADR 0116): settings and state, only through /api/admin/monitoring.
            'monitoring' => SettingDefinition::internal(),
            'monitoringState' => SettingDefinition::internal(),
            // Health API for the owner's dashboard (Melding: TAK-0314): only the SHA-256 hash of the bearer token and
            // when it was made; the token itself is shown once and never stored.
            'healthApi' => SettingDefinition::internal(),
            // Sites that pass on aanvragen (Melding: TAK-0622): only the hash of the bearer token of each site.
            'inquiriesShopApi' => SettingDefinition::internal(),
            'inquiriesServiceApi' => SettingDefinition::internal(),
            // The two mailboxes of the aanvragen (ADR 0193): an app registration of its own, set by the automatic setup only.
            // The state says per site when it was read and what failed.
            'inquiryMailTenantId' => SettingDefinition::internal(),
            'inquiryMailClientId' => SettingDefinition::internal(),
            'inquiryMailSecret' => SettingDefinition::secret(8, 300),
            'inquiryMailSecretUntil' => SettingDefinition::internal(),
            'inquiryMailState' => SettingDefinition::internal(),
            'backupDrive' => SettingDefinition::internal(),
            'backupDriveSecrets' => SettingDefinition::internal(),
            'backupDriveState' => SettingDefinition::internal(),
            'backupDriveCheck' => SettingDefinition::internal(),
            // Restore test on the home Proxmox (ADR 0165): the hash of its pull API token and the runs it reported.
            'backupPullApi' => SettingDefinition::internal(),
            'backupRestoreTestRemote' => SettingDefinition::internal(),
            // The last report of the copies kept at home (RemoteCopy, ADR 0184).
            'backupRemoteCopy' => SettingDefinition::internal(),
            // A known value encrypted with the app key, to prove that the key in the vault opens a backup (KeyProof).
            'backupKeyProof' => SettingDefinition::internal(),

            // Push notifications in the mobile app (ADR 0153): the VAPID key pair of the server, made on first use. The
            // private key is encrypted (VapidKeys) and never leaves the server; only the public key goes to the app.
            'pushVapid' => SettingDefinition::internal(),
            // Which attention items of purchasing were already announced by push (AttentionPush).
            'pushAttentionSeen' => SettingDefinition::internal(),
        ];
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    public static function definition(string $key): SettingDefinition
    {
        return self::all()[$key] ?? throw new LogicException("Unknown setting: {$key}");
    }

    /**
     * The settings shown and changed in Beheer > Instellingen (everything except the internal ones).
     *
     * @return array<string, SettingDefinition>
     */
    public static function general(): array
    {
        return array_filter(self::all(), static fn (SettingDefinition $definition): bool => $definition->type !== SettingType::Internal);
    }
}
