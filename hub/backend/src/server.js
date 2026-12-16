// @ts-check
const path = require('path');
const fs = require('fs');
const express = require('express');

const { warmShop } = require('./webshop/warm-up');
const { createAuth, remoteIp, clientKey, parseCookies } = require('./beveiliging/auth');
const { createAccountTokens } = require('./platform/account-tokens');
const { createRateLimiter } = require('./beveiliging/rate-limit');
const { createCaptcha, cspWith: captchaCspWith } = require('./beveiliging/captcha');
const { loadOrCreateSecret } = require('./beveiliging/session-secret');
const { createPlanAnalyzer, AnalyzeError, PROMPT_VERSION } = require('./beregening/plan-analyzer');
const { createRecognitionStore, sanitizeSamples, sanitizeFinalPlan, imageHash } = require('./beregening/recognitions');
const { openDb, openDatabase } = require('./database/db');
const { dropStaleScratch } = require('./database/pgdb');
const { createSlowLog, timedFetch, normalizePath } = require('./platform/slow-log');
const { createStore, withRequestCache, preferencesOf, fingerprintOf } = require('./platform/store');
const { withScope, limitTo, bindStream, asSystem } = require('./database/tenant-scope');
const { createSettings } = require('./platform/settings');
const { registerAccountRoutes } = require('./platform/account-routes');
const { registerSettingsRoutes } = require('./platform/settings-routes');
const { createModuleSwitches, registerModuleRoutes } = require('./platform/module-switches');
const { registerAiUsageRoutes } = require('./platform/ai-usage-routes');
const { registerThemeRoutes } = require('./platform/theme-routes');
const { createVault, loadOrCreateMasterKey } = require('./beveiliging/vault');
const backups = require('./backup');
const { createDriveBackup } = require('./platform/drive-backup');
const { registerDriveBackupRoutes } = require('./platform/drive-backup-routes');
const { createQuoteStore, registerQuoteRoutes, mailBody, Core: QuoteCore } = require('./verkoop/quotes');
const { createCustomerStore, registerCustomerRoutes } = require('./verkoop/customers');
const { createVatChecks } = require('./verkoop/vat-checks');
const { createPersonData, registerPersonDataRoutes } = require('./verkoop/person-data');
const { registerPlatformRoutes } = require('./platform/platform-routes');
const { createGlobalSearch, registerSearchRoutes } = require('./platform/global-search');
const { createMailer, mailFailure } = require('./platform/mailer');
const { createMailOutbox } = require('./platform/mail-outbox');
const { createWanIp } = require('./platform/wan-ip');
const { createAddressLookup, createAddressGuard, registerAddressRoute } = require('./platform/address-lookup');
const { createWorkOrderStore, registerWorkOrderRoutes } = require('./uitvoering/workorders');
const { createPhotoStore, createDossierStore, registerPhotoRoutes, inspectImage, fromBase64 } = require('./uitvoering/photos');
const { createWorkLogStore, registerWorkLogRoutes } = require('./uitvoering/worklog');
const { registerCostingRoutes } = require('./uitvoering/costing');
const { createShopAccounts } = require('./webshop/shop-accounts');
const { sanitizeBusinessProfile } = require('./webshop/business-profile');
const { createImpersonationStore, createImpersonation } = require('./beveiliging/impersonation');
const { createTwoFactor, registerTwoFactorRoutes } = require('./beveiliging/two-factor');
const { createStorefront } = require('./webshop/storefront');
const { createVies } = require('./webshop/vies');
const { normalizeVatNumber, validVatNumber } = require('./webshop/vat');
const { createShopStore, registerShopRoutes, loadArticles } = require('./webshop/shop');
const { createQuoteRequests } = require('./webshop/quote-requests');
const { createShopSync } = require('./webshop/shop-sync');
const { createShopContentStore, registerShopContentRoutes } = require('./webshop/shop-content');
const { createStorefrontData } = require('./webshop/storefront-data');
const webOrdersModule = require('./webshop/web-orders');
const { createWebOrderStore, registerWebOrderRoutes } = webOrdersModule;
const { createPackingSlips, registerPackingSlipRoutes, packingSlipsPdf } = require('./webshop/packing-slips');
const { registerDocumentLayoutRoutes } = require('./verkoop/document-layout');
const { registerMailLayoutRoutes, configure: configureMailLayout } = require('./platform/mail-layout');
const { invoicePdf } = require('./verkoop/invoice-pdf');
const { createOrderpick, registerOrderpickRoutes } = require('./webshop/orderpick');
const { createGoodsReceipt, registerGoodsReceiptRoutes } = require('./artikelen/goods-receipt');
const { createStockCounts, registerStockCountRoutes } = require('./artikelen/stock-counts');
const { createShippingLabels } = require('./webshop/shipping-labels');
const { createDpd } = require('./webshop/dpd');
const { registerDpdRoutes } = require('./webshop/dpd-routes');
const { createOrderSlips } = require('./webshop/order-slips');
const { createQuoteOrders, registerQuoteOrderRoutes } = require('./verkoop/quote-orders');
const { createWebOrderInvoices } = require('./verkoop/web-order-invoices');
const { createOrderMailer } = require('./webshop/web-orders-mail');
const { createGuestOrders } = require('./webshop/guest-orders');
const { createStockAlerts } = require('./webshop/stock-alerts');
const { createMollie, validPaymentId, sanitizePayment } = require('./webshop/mollie');
const { appBaseOf } = require('./platform/app-address');
const { createWebPayments } = require('./webshop/web-payments');
const { shopApiConfig, createShopApi } = require('./webshop/shop-api');
const { createApiStorefrontData } = require('./webshop/api-storefront-data');
const { createOrderEdit } = require('./webshop/storefront-order-edit');
const { createProjectLists } = require('./webshop/storefront-project-lists');
const { withVatNumberOnOrders } = require('./webshop/storefront-vat-evidence');
const { createApiOrders, createApiGuestOrders, createApiPayments } = require('./webshop/api-web-orders');
const { createApiOrderSlips } = require('./webshop/api-order-slips');
const { createApiQuoteRequests } = require('./webshop/api-quote-requests');
const { createApiContact } = require('./webshop/api-contact');
const { createApiInsights } = require('./webshop/storefront-api-insights');
const { createContact } = require('./webshop/contact');
const { createApiShopAccounts } = require('./webshop/api-shop-accounts');
const { createApiMedia } = require('./webshop/api-media');
const { createApiShopContent } = require('./webshop/api-shop-content');
const { createApiReturns } = require('./webshop/api-returns');
const { createApiOrderInvoices } = require('./webshop/api-order-invoices');
const { createWebReturnStore, registerWebReturnRoutes } = require('./webshop/web-returns');
const { createWebSalesStore, registerWebSalesRoutes } = require('./webshop/web-sales');
const { createSearchMisses, registerSearchMissRoutes } = require('./webshop/search-misses');
const { createFunnel, registerFunnelRoutes } = require('./webshop/funnel');
const { createReturnMailer } = require('./webshop/web-returns-mail');
const { createShopOrders } = require('./webshop/shop-orders');
const { createDebtorStore, registerDebtorRoutes } = require('./verkoop/debtors');
const { createInvoiceSender } = require('./verkoop/invoice-mail');
const { createPaymentReminderStore, createPaymentReminderRunner } = require('./verkoop/payment-reminders');
const { createInvoicePayments } = require('./verkoop/invoice-payments');
const { hasUnsafePlanFields } = require('./beregening/plan-fields');
const { registerInvoicePayLinkRoutes } = require('./verkoop/invoice-pay-routes');
const { createInvoiceStore, registerInvoiceRoutes } = require('./verkoop/invoices');
const { createDepositInvoices, registerDepositRoutes } = require('./verkoop/deposit-invoices');
const { createVisma, registerVismaRoutes } = require('./verkoop/visma');
const { createVismaLog } = require('./verkoop/visma-log');
const { createPortalStore, registerPortalRoutes } = require('./uitvoering/portal');
const { createLocationStore, registerLocationRoutes } = require('./uitvoering/locations');
const { createServiceRequestStore, registerServiceRequestRoutes } = require('./uitvoering/service-requests');
const { createOutsourcingStore, registerOutsourcingRoutes } = require('./uitvoering/outsourcing');
const { createSeasonReminderStore, createSeasonReminderRunner } = require('./uitvoering/season-reminders');
const { createQuoteFollowUpRunner } = require('./verkoop/quote-follow-up');
const { createStockStore, registerStockRoutes } = require('./artikelen/stock');
const { createItemImageStore, registerItemImageRoutes } = require('./artikelen/item-images');
const { createItemDocumentStore, registerItemDocumentRoutes } = require('./artikelen/item-documents');
const { createOrderDocumentStore, registerOrderDocumentRoutes } = require('./artikelen/order-documents');
const { registerLabelRoutes } = require('./artikelen/labels');
const { sanitizeCategoryDiscounts, registerCategoryDiscountRoutes, flatten: flattenCategories } = require('./webshop/category-discounts');
const { registerDeliveryPreviewRoutes } = require('./webshop/delivery-preview');
const { sanitizeCategoryRules, registerDeliveryRuleRoutes, resolverFor: resolveDeliveryRules } = require('./webshop/delivery-rules');
const { createSupplierStore, registerSupplierRoutes } = require('./artikelen/suppliers');
const { applyDueChanges: applyDueSupplierPrices } = require('./artikelen/supplier-price-list');
const { createCodeGroupStore, registerCodeGroupRoutes } = require('./artikelen/code-groups');
const { createItemCategoryStore, registerItemCategoryRoutes } = require('./artikelen/item-categories');
const { createCodeConversion, registerCodeConversionRoutes } = require('./artikelen/code-conversion');
const { createPriceFactorStore, registerPriceFactorRoutes } = require('./artikelen/price-factor');
const { createBulkEdit, registerBulkEditRoutes } = require('./artikelen/bulk-edit');
const { createFreightStore, registerFreightRoutes } = require('./artikelen/freight');
const { createOrderReader: createDefaultOrderReader } = require('./artikelen/order-reader');
const { registerOrderReadRoute } = require('./artikelen/order-read-route');
const { createItemTextWriter: createDefaultItemTextWriter } = require('./artikelen/item-text-writer');
const { createItemTextDraftStore, registerItemTextRoutes } = require('./artikelen/item-text-drafts');
const { registerItemTextBulkRoutes } = require('./artikelen/item-text-bulk');
const { registerItemPdfSpecsRoutes } = require('./artikelen/item-pdf-specs');
const { sanitizeBackgroundJobs } = require('./artikelen/background-jobs');
const { createRelatedStore } = require('./artikelen/related-items');
const { registerRelatedRoutes } = require('./artikelen/related-routes');
const { createWpOrderHistory } = require('./webshop/wp-order-history');
const { registerWpOrderHistoryRoutes } = require('./webshop/wp-order-history-routes');
const { createSpecResearcher: createDefaultSpecResearcher } = require('./artikelen/related-research');
const { createPackagingStore, registerPackagingRoutes } = require('./artikelen/packagings');
const { createPurchaseOrderStore, registerPurchaseOrderRoutes } = require('./artikelen/purchase-orders');
const { registerOpenTaskRoutes } = require('./platform/open-tasks');
const { createHostTasks } = require('./platform/host-tasks');
const { registerHostTaskRoutes } = require('./platform/host-tasks-routes');
const { registerKpiRoutes } = require('./platform/kpis');
const { describeCatalog: describeKpiCatalog } = require('./platform/kpi-catalog');
const { createPurchaseOrderMailer } = require('./artikelen/purchase-order-mail');
const { createSupplierFulfilment } = require('./artikelen/supplier-fulfilment');
const { createNewsStore, registerNewsRoutes, unreadCount } = require('./platform/news');
const { createSprinklerStore, registerSprinklerRoutes } = require('./beregening/sprinklers');
const { runPlanTask } = require('./beregening/plan-runner');
const { planWithinLimits } = require('./beregening/plan-builder');
const { registerDrawingRoutes, RETENTION_DAYS: DRAWING_RETENTION_DAYS } = require('./beregening/drawings');
/** Gasten zonder activiteit worden na zoveel dagen opgeruimd (audit T-11). */
const GUEST_RETENTION_DAYS = 30;
const { createAiUsageStore } = require('./platform/ai-usage');
const { createAppLog } = require('./platform/app-log');
const { createErrorReport, catchAsync, withCause, errorCounter } = require('./platform/error-report');
const { installProcessGuard } = require('./platform/process-guard');
const { createSystemUpdate } = require('./platform/system-update');
const { registerBackupRestoreRoutes } = require('./platform/backup-restore-routes');
const { createIdentityConfirm } = require('./platform/identity-confirm');
const { createMonitor } = require('./platform/monitoring');
const { registerMonitoringRoutes } = require('./platform/monitoring-routes');
const { createGraphSetup, registerGraphSetupRoutes } = require('./platform/mail-graph-setup');
const { registerAppLogRoutes } = require('./platform/app-log-routes');
const { createMonitoringChecks } = require('./platform/monitoring-checks');
const { registerRoleRoutes } = require('./platform/roles-routes');
const { registerSystemUpdateRoutes, maintenanceGuard } = require('./platform/system-update-routes');
const { createRestoreTest } = require('./platform/restore-test');
const { createWalArchive } = require('./platform/wal-archive');
const { registerRestoreTestRoutes } = require('./platform/restore-test-routes');
const { createProefomgeving } = require('./platform/proefomgeving');
const { registerProefomgevingRoutes } = require('./platform/proefomgeving-routes');
const { createDriveRestoreTest } = require('./platform/drive-restore-test');
const { registerDriveRestoreTestRoutes } = require('./platform/drive-restore-test-routes');
const { createArchive } = require('./platform/archive');
const { archiveModeOf } = require('./platform/archive-filter');
const { registerArchiveRoutes } = require('./platform/archive-routes');
const { createDriveRestoreSource } = require('./platform/drive-restore-source');
const { createIdempotency, ifBaseOf } = require('./beveiliging/idempotency');
const { createOAuthGrants } = require('./mcp/oauth-grants');
const { registerOAuthRoutes } = require('./mcp/oauth-server');
const { registerMcpRoutes } = require('./mcp/mcp-server');
const { createMcpTools } = require('./mcp/mcp-tools');
const { createMcpLookups } = require('./mcp/mcp-lookups');
const { createDownloadStore, registerDownloadRoute } = require('./mcp/mcp-downloads');
const { sanitizeContact } = require('./verkoop/customers');
const crypto = require('crypto');

const { FRONTEND_DIR, PAGES_DIR } = require('./paths');
const { readConfig, describeConfig } = require('./config');
const Roles = require(path.join(FRONTEND_DIR, 'shared', 'roles.js'));
const InvoiceCore = require(path.join(FRONTEND_DIR, 'facturen', 'invoice-core.js'));
const MODULES = require(path.join(FRONTEND_DIR, 'dashboard', 'modules.js'));
const Theme = require(path.join(FRONTEND_DIR, 'shared', 'theme.js'));
// De hulpfuncties van het moduleregister (isOn, lockedSettings, lockedRoutes).
const ModuleTools = MODULES.tools;
const LOGIN_PAGE = path.join(PAGES_DIR, 'login.html');
const SETUP_PAGE = path.join(PAGES_DIR, 'setup.html');
const PASSWORD_PAGE = path.join(PAGES_DIR, 'password.html');
const PKG = require('../package.json');

/**
 * De versie van de app (uit package.json).
 * @returns {string} Het versienummer.
 */
const readVersion = () => PKG.version;

/**
 * SHA-256-hashes van de inline scripts in deze pagina's, voor de
 * Content-Security-Policy hieronder: alleen eigen scripts (plus de inline
 * scripts van de inlog- en instelpagina, op hash), geen frames, geen plug-ins.
 * WebAssembly (OCR) en workers/blobs (pdf.js, Tesseract, Excel-export) zijn nodig.
 * @param {string[]} files Paden van de HTML-pagina's.
 * @returns {string[]} De hashes als CSP-bron ('sha256-...').
 */
function inlineScriptHashes(files) {
  const out = [];
  for (const file of files) {
    const html = fs.readFileSync(file, 'utf8');
    for (const match of html.matchAll(/<script>([\s\S]*?)<\/script>/g)) {
      out.push(`'sha256-${crypto.createHash('sha256').update(match[1]).digest('base64')}'`);
    }
  }
  return out;
}
const CSP = [
  "default-src 'self'",
  `script-src 'self' 'wasm-unsafe-eval' ${inlineScriptHashes([LOGIN_PAGE, SETUP_PAGE, PASSWORD_PAGE]).join(' ')}`,
  "style-src 'self' 'unsafe-inline'",
  "img-src 'self' data: blob:",
  "font-src 'self' data:",
  "connect-src 'self' data: blob:",
  "worker-src 'self' blob:",
  "object-src 'none'",
  "base-uri 'self'",
  "form-action 'self'",
  "frame-ancestors 'none'",
].join('; ');

/**
 * Eenmalige installatiecode voor het eerste beheerdersaccount (zonder
 * toegangscode): staat alleen in het serverlog, zodat niet iedereen die als
 * eerste de publieke URL opent het beheer kan overnemen.
 * @returns {string} Code als XXXX-XXXX-XXXX.
 */
function newSetupCode() {
  const abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  const chars = Array.from(crypto.randomBytes(12), (byte) => abc[byte % abc.length]).join('');
  return chars.match(/.{4}/g).join('-');
}
/**
 * Maakt een code vergelijkbaar: hoofdletters, alleen letters en cijfers.
 * @param {*} code De ingevoerde code.
 * @returns {string} De genormaliseerde code.
 */
const normalizeCode = (code) => String(code || '').toUpperCase().replace(/[^A-Z0-9]/g, '');

// Zonder inloggen bereikbaar: de openbare offertepagina (klant via een link
// met token) en precies de bestanden die die pagina nodig heeft. Geen
// ../-trucs: het pad moet na decoderen en normaliseren hetzelfde blijven.
const PUBLIC_FILES = new Set([
  '/openbaar/offerte.html', '/openbaar/offerte.js', '/openbaar/offerte.css',
  '/openbaar/afspraak.html', '/openbaar/afspraak.js', '/openbaar/afspraak.css', '/werkorders/workorder-core.js',
  '/shared/brand.css', '/shared/theme.css', '/shared/theme.js', '/shared/logo-white.png', '/shared/captcha.js',
  '/shared/doc-text.js', '/shared/doc-layout.js', '/shared/doc-layout.css', '/offertes/quote-core.js', '/offertes/quote-view.js', '/offertes/quote-view.css',
  // Installeerbare app en offline werken: geen gegevens, wel nodig voordat
  // (en nadat) iemand is ingelogd (manifest en service worker worden zonder
  // cookies of buiten de sessie opgehaald).
  '/sw.js', '/manifest.json', '/shared/offline-core.js',
  '/shared/icons/app-192.png', '/shared/icons/app-512.png', '/shared/icons/app-maskable-512.png', '/shared/icons/apple-touch-icon.png', '/shared/icons/favicon-48.png',
]);
/**
 * Is dit een openbaar bestand (zonder inloggen bereikbaar, zie PUBLIC_FILES)?
 * @param {object} req Het verzoek.
 * @returns {boolean} true als het mag.
 */
function isPublicAsset(req) {
  if (req.method !== 'GET' && req.method !== 'HEAD') return false;
  let decodedPath;
  try { decodedPath = decodeURIComponent(req.path); } catch { return false; }
  if (decodedPath !== path.posix.normalize(decodedPath) || decodedPath.includes('\\')) return false;
  return PUBLIC_FILES.has(decodedPath) || /^\/shared\/fonts\/montserrat-latin-\d{3}-normal\.woff2$/.test(decodedPath);
}

// De planner zonder inloggen (tekening indienen, zie drawings.js): de pagina
// alleen met ?tekenen (anders gewoon de inlogpagina), en de code ervan. Er
// zit geen data in: zonder account blijft het plan in de browser tot het
// wordt ingediend.
const PLANNER_FILES = new Set(['/shared/captcha.js', '/shared/common.js', '/shared/env.js', '/shared/sidebar.js', '/shared/sidebar.css', '/shared/schild-white.png', '/shared/icons/logo-icon.png', '/dashboard/modules.js']);
/**
 * De planner zonder inloggen (tekening indienen, zie drawings.js): de pagina
 * alleen met ?tekenen (anders gewoon de inlogpagina), en de code ervan. Er
 * zit geen data in: zonder account blijft het plan in de browser tot het
 * wordt ingediend.
 * @param {object} req Het verzoek.
 * @returns {boolean} true als het verzoek bij de openbare planner hoort.
 */
function isPublicPlanner(req) {
  if (req.method !== 'GET' && req.method !== 'HEAD') return false;
  let decodedPath;
  try { decodedPath = decodeURIComponent(req.path); } catch { return false; }
  if (decodedPath !== path.posix.normalize(decodedPath) || decodedPath.includes('\\')) return false;
  if (decodedPath === '/beregening/' || decodedPath === '/beregening/index.html') return Object.prototype.hasOwnProperty.call(req.query, 'tekenen');
  if (decodedPath === '/beregening') return Object.prototype.hasOwnProperty.call(req.query, 'tekenen');
  return PLANNER_FILES.has(decodedPath) || (decodedPath.startsWith('/beregening/') && !decodedPath.endsWith('.html') && /\.[a-z0-9]+(\.gz)?$/i.test(decodedPath));
}

// Oude adressen van de app (vóór de webshop de hoofdmap werd): eerste padstukken
// die nu onder /app/ staan, naast de modules zelf (zie isModule).
const LEGACY_APP_ROOTS = new Set(['shared', 'dashboard', 'openbaar', 'login', 'wachtwoord', 'manifest.json']);

/**
 * Stuurt een oud app-adres (`/beregening/`, `/login`, `/openbaar/offerte.html`)
 * door naar `app/...` en een oud webshopadres (`/winkel/...`) naar de hoofdmap.
 * De doorverwijzing is relatief, zodat hij ook achter een padprefix werkt.
 * @param {object} req Het verzoek (buiten /app).
 * @param {object} res Het antwoord.
 * @returns {boolean} true als er is doorgestuurd.
 */
function legacyAppRedirect(req, res) {
  const segments = req.path.split('/').filter(Boolean);
  const first = segments[0];
  if (!first) return false;
  const query = req.originalUrl.slice(req.path.length);
  const up = '../'.repeat(req.path.endsWith('/') ? segments.length : Math.max(segments.length - 1, 0));
  const trailing = req.path.endsWith('/') ? '/' : '';
  if (first === 'winkel') {
    const rest = segments.slice(1).join('/');
    return Boolean(res.redirect(301, `${up}${rest}${rest ? trailing : ''}${query}` || `./${query}`));
  }
  if (first === 'admin') return Boolean(res.redirect(302, `${up}app/beheer/${segments.slice(1).join('/')}${segments.length > 1 ? trailing : ''}${query}`));
  if (LEGACY_APP_ROOTS.has(first) || isModule(first)) return Boolean(res.redirect(302, `${up}app${req.path}${query}`));
  return false;
}

/**
 * Stuurt een service worker die zichzelf opruimt. Een eerder geïnstalleerde
 * app-worker met bereik `/` (toen de app de hoofdmap was) haalt `/sw.js`
 * opnieuw op, schrijft zich dan uit en wist de pagina-cache; de app heeft nu
 * een eigen worker onder /app/.
 * @param {object} res Het antwoord.
 * @returns {void}
 */
function sendCleanupWorker(res) {
  res.setHeader('Cache-Control', 'no-cache');
  res.type('application/javascript').send(`self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    for (const name of await caches.keys()) { if (name.startsWith('aquatech-shell-') || name.startsWith('aquatech-hub-shell-')) await caches.delete(name); }
    await self.registration.unregister();
    for (const client of await self.clients.matchAll({ type: 'window' })) { client.navigate(client.url); }
  })());
});
`);
}

/**
 * Een module is een map direct onder frontend/ met een eigen index.html.
 * @param {string} name Naam van de map.
 * @returns {boolean} true als het een module is.
 */
function isModule(name) {
  if (!/^[a-z0-9][a-z0-9-]*$/.test(name)) return false;
  try {
    return fs.statSync(path.join(FRONTEND_DIR, name, 'index.html')).isFile();
  } catch (err) {
    return false;
  }
}

/**
 * Pagina's krijgen de appversie achter elke lokale stylesheet en elk script
 * (`css/app.css?v=<versie>`). Zo laadt een telefoon na een update gegarandeerd
 * de nieuwe bestanden, ook als de browser of een proxy (Cloudflare) een oude
 * versie in de cache heeft; zonder dit kreeg iOS de nieuwe HTML met oude CSS.
 * @param {string} html De pagina.
 * @param {string} version De appversie.
 * @returns {string} De pagina met ?v=<versie> achter de lokale bestanden.
 */
function versionAssets(html, version) {
  const versionParam = encodeURIComponent(version);
  return html.replace(/(<(?:link|script)\b[^>]*?\b(?:href|src)=")([^"?#:]+\.(?:css|js))(")/g, `$1$2?v=${versionParam}$3`);
}

/**
 * Stuurt een pagina met versienummers achter de bestanden.
 * @param {object} res Het antwoord.
 * @param {string} file Pad van de pagina.
 * @param {string} version De appversie.
 * @param {string} [head] Extra regels direct na <head> (bijv. de startpagina, zie startPageOf).
 * @returns {void}
 */
function sendPage(res, file, version, head = '') {
  fs.readFile(file, 'utf8', (err, html) => {
    if (err) return res.status(404).end();
    res.setHeader('Cache-Control', 'no-cache');
    const out = versionAssets(html, version);
    res.type('html').send(head ? out.replace(/<head>/i, `<head>\n  ${head}`) : out);
  });
}

/**
 * Scripts en stylesheets met de huidige versie (`?v=<versie>`, zie
 * versionAssets) veranderen nooit meer: de browser mag ze bewaren zonder bij
 * elke paginawissel opnieuw te vragen of ze nog kloppen. Een nieuwe versie
 * heeft een ander adres. `private`: alleen de browser, geen proxy (Cloudflare),
 * want de bestanden vallen achter de login.
 * @param {string} version De appversie.
 * @returns {(res: import("express").Response, file: string, stat: any) => any} setHeaders voor express.static (res, file).
 */
function staticHeaders(version) {
  const versionQuery = `v=${encodeURIComponent(version)}`;
  return (res, file) => {
    const query = res.req && res.req.originalUrl ? res.req.originalUrl.split('?')[1] : '';
    const fixed = query === versionQuery && /\.(css|js)$/.test(file);
    res.setHeader('Cache-Control', fixed ? 'private, max-age=31536000, immutable' : 'no-cache');
  };
}

/**
 * Bouwt de Express-app met alle routes en opslag.
 * @param {object} options accessCode, anthropicApiKey en aiDailyLimit (alleen startwaarden, net als env; de actuele waarden komen uit de instellingen), secret, analyzer, db, env, createAnalyzer, vault, setupCode, backupDir, graphFetch (Microsoft Graph, ook de automatische inrichting), graphSetup, mailerFor, shopFetch, vismaFetch, mollieFetch, shopApiFetch (webshop-API van de nieuwe stack), addressFetch, viesFetch, captchaFetch (reCAPTCHA), googleFetch (Google Drive), shippingLabelProviders (koppelingen voor verzendlabels per vervoerder, overschrijft de eigen DPD-koppeling), dpdFetch (DPD) en wanIp (tests vervangen hiermee de buitenwereld).
 * @returns {object} De app; app.locals bevat settings, onderhoud en synchronisatie.
 */
function createApp({ accessCode = '', secret, anthropicApiKey = '', aiDailyLimit, analyzer, db, env = {}, createAnalyzer = createPlanAnalyzer, createOrderReader = createDefaultOrderReader, createItemTextWriter = createDefaultItemTextWriter, createSpecResearcher = createDefaultSpecResearcher, vault = createVault(), setupCode, backupDir = null, graphFetch, graphSetup = createGraphSetup(graphFetch ? { fetchImpl: graphFetch } : {}), mailerFor = (settings) => createMailer(settings, graphFetch ? { fetchImpl: graphFetch } : {}), shopFetch, vismaFetch, mollieFetch, shopApiFetch, addressFetch, imageFetch, viesFetch, captchaFetch, googleFetch, shippingLabelProviders = {}, dpdFetch, wanIp = createWanIp(), loginDelayMs = 1000, backupInChild = false }) {
  const version = readVersion();
  const database = db || openDb();
  const store = createStore(database);
  // Uitgaande mail: een aanroep met `{ retry: true }` die door een tijdelijke storing mislukt, wordt bewaard en later opnieuw geprobeerd (platform/mail-outbox.js).
  const rawMailerFor = mailerFor;
  /** @type {ReturnType<typeof createMailOutbox>|null} */
  let mailOutbox = null;
  /**
   * De mailer van een omgeving, met de wachtrij voor nieuwe pogingen (zodra die er is).
   * @param {{ tenantId?: string }} mailSettings De instellingen van de omgeving.
   * @returns {object} De mailer.
   */
  mailerFor = (mailSettings) => (mailOutbox ? mailOutbox.wrap(rawMailerFor(mailSettings), mailSettings.tenantId) : rawMailerFor(mailSettings));
  // De hoofdtenant ('default') bestaat altijd: daar horen de hoofdbeheerders,
  // de toegangscode, gasten en het instelscherm bij. Andere tenants en de
  // testomgevingen maakt een hoofdbeheerder aan in de module Hoofdbeheer.
  const tenant = store.ensureTenant();
  const startEnv = { ...env };
  if (accessCode) startEnv.ACCESS_CODE = accessCode;
  if (anthropicApiKey) startEnv.ANTHROPIC_API_KEY = anthropicApiKey;
  if (aiDailyLimit !== undefined) startEnv.AI_DAILY_LIMIT = aiDailyLimit;
  // Instellingen per tenant (ook per testomgeving). De omgevingsvariabelen
  // gelden alleen als startwaarde voor de hoofdtenant en diens testomgevingen.
  const settingsCache = new Map();
  /**
   * De instellingen van een tenant (onthouden). De omgevingsvariabelen gelden
   * alleen als startwaarde voor de hoofdtenant en diens testomgevingen.
   * @param {string} tenantId Id van de tenant of omgeving.
   * @returns {object} De instellingen (settings.js).
   */
  function settingsFor(tenantId) {
    let tenantSettings = settingsCache.get(tenantId);
    if (!tenantSettings) {
      const tenantRow = store.getTenant(tenantId);
      const own = tenantId === tenant.id || (tenantRow && tenantRow.parent_id === tenant.id);
      tenantSettings = createSettings({ db: database, tenantId, mainTenantId: tenant.id, env: own ? startEnv : {}, vault });
      settingsCache.set(tenantId, tenantSettings);
    }
    return tenantSettings;
  }
  const settings = settingsFor(tenant.id);
  /**
   * Of meer organisaties naast elkaar draaien (Hoofdbeheer > Multitenancy). Uit = alles draait in de hoofdtenant.
   * @returns {boolean} true als multitenancy aan staat.
   */
  const multitenancyOn = () => settings.get('multitenancy');
  // Koppeling met het updatescript op de host (deploy/apps01/update.sh): zonder de twee mappen niet ingericht.
  const systemUpdate = createSystemUpdate({ statusDir: env.UPDATE_STATUS_DIR || '', requestDir: env.UPDATE_REQUEST_DIR || '', currentVersion: version });
  /**
   * De aan/uit-vlaggen van de modules en onderdelen in een omgeving, zoals ze echt gelden (platform/module-switches.js):
   * uitbesteden werkt tussen organisaties en staat dus uit zonder multitenancy, ook als de beheerder het niet zelf uitzette.
   */
  const moduleSwitches = createModuleSwitches({ ModuleTools, settingsFor, mainTenantId: tenant.id, multitenancyOn });
  const moduleFlagsOf = moduleSwitches.flagsOf;
  /**
   * Of een omgeving meedoet. Met multitenancy uit zijn dat de hoofdtenant en zijn testomgevingen; de gegevens van
   * andere organisaties blijven staan maar zijn niet bereikbaar tot multitenancy weer aan gaat.
   * @param {object|null} tenantRow De tenant of testomgeving.
   * @returns {boolean} true als de omgeving meedoet.
   */
  const inScope = (tenantRow) => Boolean(tenantRow) && (multitenancyOn() || tenantRow.id === tenant.id || tenantRow.parent_id === tenant.id);
  /**
   * Laat alleen de omgevingen over die meedoen.
   * @param {object[]} tenantRows De omgevingen.
   * @returns {object[]} De omgevingen die meedoen.
   */
  const inScopeOnly = (tenantRows) => (multitenancyOn() ? tenantRows : tenantRows.filter(inScope));
  /**
   * Kleurthema (shared/theme.js): het eigen thema van de live-tenant (ook voor
   * diens testomgevingen), anders het thema van de hoofdtenant voor iedereen.
   * @param {string} [tenantId] Id van de omgeving (leeg = hoofdtenant).
   * @returns {object} De kleuren.
   */
  function themeFor(tenantId) {
    const home = tenantId ? homeOf(tenantId) : tenant.id;
    const own = home !== tenant.id ? settingsFor(home).get('theme') : {};
    return Object.keys(own).length ? own : settings.get('theme');
  }
  // Inlog-, instel- en wachtwoordpagina: alles inline (geen toegang tot
  // bestanden), dus het thema als <style> in de kop.
  const authHtml = new Map();
  /**
   * Stuurt de inlog-, instel- of wachtwoordpagina: alles inline (geen toegang
   * tot bestanden), dus het thema als <style> in de kop.
   * @param {object} res Het antwoord.
   * @param {string} file Pad van de pagina.
   * @param {string} [tenantId] Omgeving voor het kleurthema.
   * @returns {void}
   */
  function sendAuthPage(res, file, tenantId) {
    if (!authHtml.has(file)) authHtml.set(file, fs.readFileSync(file, 'utf8'));
    // Zonder multitenancy geen organisatiecode op de inlogpagina (elementen met data-multi).
    const css = Theme.css(themeFor(tenantId)) + (file === LOGIN_PAGE && !multitenancyOn() ? '[data-multi]{display:none!important}' : '');
    let html = authHtml.get(file);
    // Onzichtbare captcha: alleen op de inlogpagina en alleen als hij aan staat staat de sitesleutel in de pagina en de CSP is uitgebreid.
    const captchaKey = file === LOGIN_PAGE ? captcha.publicOf(tenant.id) : null;
    if (captchaKey) {
      res.setHeader('Content-Security-Policy', captchaCspWith(CSP));
      html = html.replace('</head>', `  <meta name="aquatech-captcha" content="${captchaKey.siteKey}">\n</head>`);
    }
    res.type('html').send(css ? html.replace('</head>', `  <style>${css}</style>\n</head>`) : html);
  }
  const installCode = setupCode || env.SETUP_CODE || newSetupCode();
  /**
   * De toegangscode van de hoofdtenant.
   * @returns {string} De code (leeg = geen).
   */
  const getAccessCode = () => settings.get('accessCode');
  /**
   * Gasten (zonder inloggen) alleen als dat aanstaat en er geen code is. Een te korte ACCESS_CODE (geweigerd) telt als
   * code: dan blijven gasten buiten in plaats van dat iedereen binnenkomt.
   * @returns {boolean} true als gasten mogen.
   */
  const guestsAllowed = () => !getAccessCode() && !settings.rejectedStart('accessCode') && settings.get('guestAccess');
  // Nog geen beheerder met een eigen account: eerst het instelscherm.
  // Is er eenmaal een actieve beheerder, dan blijft dat zo (de laatste
  // beheerder is niet uit te schakelen of te verwijderen): daarna niet bij elk
  // verzoek opnieuw tellen.
  let hasAdmin = false;
  /**
   * Nog geen beheerder met een eigen account: eerst het instelscherm. Is er
   * eenmaal een actieve beheerder, dan blijft dat zo, dus daarna niet bij elk
   * verzoek opnieuw tellen.
   * @returns {boolean} true als het instelscherm nodig is.
   */
  const needsSetup = () => {
    if (!hasAdmin) hasAdmin = store.countAdmins(tenant.id) > 0;
    return !hasAdmin;
  };
  const auth = createAuth({ secret, store, tenantId: tenant.id, getAccessCode,
    // Sessieduur volgt de instellingen van de eigen tenant van het account.
    idleDays: (tenantId = tenant.id) => settingsFor(tenantId).get('sessionIdleDays'),
    maxDays: (tenantId = tenant.id) => settingsFor(tenantId).get('sessionMaxDays') });
  /**
   * Schrijft een regel in het auditlog, standaard van de actieve omgeving (zonder
   * inlog de hoofdtenant). Werkt een hoofdbeheerder als deze gebruiker
   * (impersonatie), dan staat diens gebruikersnaam erbij.
   * @param {object} req Het verzoek.
   * @param {string} action De actie.
   * @param {object} [detail] Details (nooit geheimen).
   * @param {string|null} [userId] Wie (standaard req.user).
   * @param {string} [tenantId] Omgeving (standaard req.tenantId).
   * @returns {void}
   */
  const audit = (req, action, detail = {}, userId, tenantId) => store.audit({ tenantId: tenantId || req.tenantId || tenant.id,
    userId: userId === undefined ? req.user?.id || null : userId, action,
    detail: req.user?.impersonator ? { ...detail, impersonatie: req.user.impersonator.username } : detail, ip: remoteIp(req) });
  // Onzichtbare captcha op de openbare formulieren (beveiliging/captcha.js). Noodschakelaar: omgeving CAPTCHA_DISABLED=1 (bijv. als een
  // verkeerde sleutel het inloggen blokkeert). Meldingen van een onbereikbaar Google of een foute geheime sleutel gaan naar de bewaking.
  const captchaDegraded = new Map();
  const captcha = createCaptcha({
    settingsFor: (id) => settingsFor(id), fetchImpl: captchaFetch, disabled: env.CAPTCHA_DISABLED === '1',
    /**
     * Legt een uitkomst van de captcha vast voor de bewaking: een waarschuwing zolang Google niet werkt, en het herstel daarna.
     * @param {string} tenantId De omgeving.
     * @param {{ type: string }} event De gebeurtenis (zie createCaptcha).
     * @returns {void}
     */
    report: (tenantId, event) => {
      const problem = event.type === 'unreachable' || event.type === 'misconfigured';
      // Alleen bij een overgang melden (storing begint of is voorbij), niet bij elke mislukte controle.
      const known = captchaDegraded.get(tenantId);
      if (problem ? known === event.type : !(event.type === 'ok' && known)) return;
      if (problem) captchaDegraded.set(tenantId, event.type); else captchaDegraded.delete(tenantId);
      const message = event.type === 'misconfigured' ? 'Google weigert de geheime sleutel van reCAPTCHA. Controleer de sleutels in Beheer > Toegang & beveiliging > Onzichtbare captcha.'
        : 'Google reCAPTCHA is niet bereikbaar; de formulieren laten bezoekers nu door of blokkeren ze, volgens de instelling.';
      monitor.report(tenantId, 'captcha', { ok: !problem, severity: 'warning', title: 'Onzichtbare captcha (reCAPTCHA)', message }).catch(() => {});
    } });
  /**
   * Controleert de captcha van een openbaar formulier en legt een weigering vast in het auditlog (zonder het token).
   * @param {object} req Het verzoek.
   * @param {string} tenantId De omgeving waarvan de captcha-instelling geldt.
   * @param {string} action De actie van het formulier (zie ACTIONS in captcha.js).
   * @param {*} token Het token uit het formulier.
   * @returns {Promise<{ ok: boolean, status?: number, error?: string, message?: string }>} De uitkomst; bij een weigering ook de HTTP-status.
   */
  const captchaGate = async (req, tenantId, action, token) => {
    const outcome = await captcha.check(tenantId, { token, action, remoteIp: remoteIp(req) });
    if (outcome.ok) return outcome;
    if (outcome.reason !== 'missing') audit(req, 'captcha_geweigerd', { action, reason: outcome.reason }, null, tenantId);
    const unavailable = outcome.reason === 'unreachable' || outcome.reason === 'misconfigured';
    return { ...outcome, status: unavailable ? 503 : 400, error: unavailable ? 'captcha_unavailable' : 'captcha_failed' };
  };
  const impersonation = createImpersonation({ store, imp: createImpersonationStore(database), auth, audit, mainTenantId: tenant.id,
    /**
     * Mag dit account deze omgeving beheren (recht beheer en de omgeving hoort bij zijn organisatie)?
     * @param {object} account Het account in zijn eigen tenant.
     * @param {string} tenantId Id van de omgeving.
     * @returns {boolean} true als het mag.
     */
    canManage: (account, tenantId) => {
      const withOwnRights = withRights(account);
      return Roles.can(withOwnRights, 'beheer') && store.accessibleTenants(withOwnRights).some((accessible) => accessible.id === tenantId);
    },
    /**
     * Heeft deze gebruiker een klantrol (soort klant in Beheer > Rollen)?
     * @param {object} user De gebruiker.
     * @returns {boolean} true bij een klant.
     */
    isCustomer: (user) => store.roles.keysOfKind(user.tenant_id, 'klant').includes(user.role) });
  /**
   * Express 4 vangt geen afgewezen promises: doorgeven aan de foutafhandeling.
   * @param {(req: any, res: any, next: Function) => any} fn De async handler.
   * @returns {import("express").RequestHandler} Middleware.
   */
  const wrap = (fn) => (req, res, next) => Promise.resolve(fn(req, res, next)).catch(next);
  // De AI-client volgt de API-sleutel en het model uit de instellingen van de
  // tenant (zonder herstart). Elke organisatie gebruikt haar eigen sleutel:
  // de sleutel uit de Docker-omgeving (ANTHROPIC_API_KEY) is alleen een
  // startwaarde voor de hoofdtenant en diens testomgevingen (settingsFor),
  // nooit voor een andere organisatie. Een testomgeving zonder eigen sleutel
  // gebruikt sleutel en model van haar live-tenant (zelfde organisatie).
  const analyzers = new Map();
  /**
   * De omgeving waarvan de AI-sleutel en het model gelden: de eigen als die
   * een sleutel heeft, anders (testomgeving) die van de live-tenant.
   * @param {string} [tenantId] Id van de omgeving.
   * @returns {string} Id van de omgeving met de AI-instellingen.
   */
  function aiTenantOf(tenantId = tenant.id) {
    if (settingsFor(tenantId).get('anthropicApiKey')) return tenantId;
    const tenantRow = store.getTenant(tenantId);
    return tenantRow && tenantRow.environment === 'test' && tenantRow.parent_id ? tenantRow.parent_id : tenantId;
  }
  /**
   * De AI-client voor een omgeving (per model en sleutel onthouden).
   * @param {string} [tenantId] Id van de omgeving.
   * @returns {object} De plananalyse (planAnalyzer.js).
   */
  function currentAnalyzer(tenantId = tenant.id) {
    if (analyzer) return analyzer;
    const aiSettings = settingsFor(aiTenantOf(tenantId));
    const key = aiSettings.get('anthropicApiKey');
    const model = aiSettings.get('aiModel');
    const cacheKey = `${model}|${key}`;
    let cached = analyzers.get(cacheKey);
    if (!cached) {
      cached = createAnalyzer({ apiKey: key, model });
      analyzers.set(cacheKey, cached);
    }
    return cached;
  }
  const orderReaders = new Map();
  /**
   * De AI-lezer voor leveranciersdocumenten van een omgeving (per model en sleutel onthouden).
   * @param {string} [tenantId] Id van de omgeving.
   * @returns {object} De lezer (order-reader.js).
   */
  function currentOrderReader(tenantId = tenant.id) {
    const aiSettings = settingsFor(aiTenantOf(tenantId));
    const key = aiSettings.get('anthropicApiKey');
    const model = aiSettings.get('aiModel');
    const cacheKey = `${model}|${key}`;
    let cached = orderReaders.get(cacheKey);
    if (!cached) {
      cached = createOrderReader({ apiKey: key, model });
      orderReaders.set(cacheKey, cached);
    }
    return cached;
  }
  const itemTextWriters = new Map();
  /**
   * De AI-schrijver voor producttekst van een omgeving (per model en sleutel onthouden), met het model uit de instelling descriptionAiModel.
   * @param {string} [tenantId] Id van de omgeving.
   * @returns {object} De schrijver (item-text-writer.js).
   */
  function currentItemTextWriter(tenantId = tenant.id) {
    const aiSettings = settingsFor(aiTenantOf(tenantId));
    const key = aiSettings.get('anthropicApiKey');
    const model = settingsFor(tenantId).get('descriptionAiModel');
    const cacheKey = `${model}|${key}`;
    let cached = itemTextWriters.get(cacheKey);
    if (!cached) {
      cached = createItemTextWriter({ apiKey: key, model });
      itemTextWriters.set(cacheKey, cached);
    }
    return cached;
  }
  const specResearchers = new Map();
  /**
   * De AI-zoeker voor specificaties (Past bij) van een omgeving, met de sleutel van de organisatie en het model uit de instelling relatedAiModel.
   * @param {string} [tenantId] Id van de omgeving.
   * @returns {object} De zoeker (related-research.js).
   */
  function currentSpecResearcher(tenantId = tenant.id) {
    const aiSettings = settingsFor(aiTenantOf(tenantId));
    const key = aiSettings.get('anthropicApiKey');
    const model = settingsFor(tenantId).get('relatedAiModel');
    const cacheKey = `${model}|${key}`;
    let cached = specResearchers.get(cacheKey);
    if (!cached) {
      cached = createSpecResearcher({ apiKey: key, model });
      specResearchers.set(cacheKey, cached);
    }
    return cached;
  }
  // Verbruik en kosten van elk AI-verzoek (Beheer > AI-kosten).
  const aiUsage = createAiUsageStore(database);
  // Vaste AI-uitkomst per tekening en geleerde kleuren (zie recognitions.js).
  const recognitions = createRecognitionStore(database);
  /**
   * Staat AI-herkenning aan en is er een sleutel?
   * @param {string} [tenantId] Id van de omgeving.
   * @returns {boolean} true als herkennen kan.
   */
  const aiAvailable = (tenantId = tenant.id) => settingsFor(tenantId).get('aiEnabled') && ModuleTools.isOn(moduleFlagsOf(tenantId), 'plan-herkennen-ai') && currentAnalyzer(tenantId).available;

  const app = express();
  /** De webshop-router (op de hoofdmap, zie createStorefront); wordt verderop gevuld. */
  let storefrontRouter = null;

  app.disable('x-powered-by');
  // Een async route die een fout gooit komt bij de foutafhandeling uit in plaats van te blijven hangen.
  catchAsync(app);
  // Per verzoek een eigen geheugen voor gegevens die binnen één verzoek
  // meermaals nodig zijn (zoals de tenant); zie withRequestCache in store.js.
  // Log van trage verzoeken en achtergrondtaken (platform/slow-log.js); eerste in de keten, zodat ook de rest meetelt.
  // Centraal logboek (platform/app-log.js): request-id per verzoek en gebufferde opslag van fouten, trage verzoeken, stilstand en taken.
  const appLog = createAppLog({ db: database, mainTenantId: tenant.id });
  app.locals.appLog = appLog;
  app.use(appLog.middleware);
  const slowLog = createSlowLog({
    thresholdMs: Number(env.SLOW_REQUEST_MS) || 1000,
    // Taken die van nature lang duren (upload naar Drive, back-up, volledige webshopsynchronisatie) melden pas bij een echt lange duur.
    taskThresholdMs: { 'back-up naar Google Drive': 90000, 'back-up': 90000, webshopsynchronisatie: 300000, 'webshopbestellingen ophalen': 30000, 'doorsturen naar Visma': 30000, bewaking: 25000 },
    stallMs: Number(env.SLOW_STALL_MS) || 1000,
    // Onder `node --test` (of met SLOW_LOG_QUIET=1) blijft het logboek in het geheugen, maar komt er niets op de console.
    ...(env.SLOW_LOG_QUIET === '1' || (process.env.NODE_TEST_CONTEXT && env.SLOW_LOG_QUIET !== '0') ? { write: () => {} } : {}),
    /**
     * Een mislukte of afgeremde inlogpoging is bewust traag (wachtwoord-hash, loginvertraging) en is geen storing.
     * @param {object} req Het verzoek.
     * @param {object} res Het antwoord.
     * @returns {boolean} true als het verzoek niet als traag gelogd hoeft te worden.
     */
    ignoreRequest: (req, res) => req.method === 'POST' && /\/api\/auth\/login$/.test(String(req.originalUrl || req.url).split('?')[0]) && [400, 401, 403, 429].includes(res.statusCode),
    /**
     * Zet een regel van het trage-verzoekenlog ook in het centrale logboek.
     * @param {object} entry De vastgelegde regel (soort, duur, pad, status enz.).
     * @returns {void}
     */
    onRecord: (entry) => {
      if (entry.kind === 'stilstand') appLog.warn('stilstand', 'Hoofdthread stond stil', { durationMs: entry.stalledMs, data: { runningDuring: entry.runningDuring } });
      else if (entry.kind === 'taak') appLog.warn('taak', `Trage taak: ${entry.task}`, { durationMs: entry.durationMs, data: { queries: entry.queries, dbMs: entry.dbMs, externalCalls: entry.externalCalls, externalMs: entry.externalMs } });
      else appLog.warn('traag', `${entry.method} ${entry.path} (${entry.status}${entry.aborted ? ', afgebroken' : ''})`, { tenantId: entry.tenantId, requestId: entry.requestId, durationMs: entry.durationMs, data: { queries: entry.queries, dbMs: entry.dbMs, externalCalls: entry.externalCalls, externalMs: entry.externalMs } });
    },
    /**
     * Legt een mislukte achtergrondtaak vast.
     * @param {string} name Naam van de taak.
     * @param {Error} error De fout.
     * @returns {void}
     */
    onTaskError: (name, error) => appLog.error('taak', `Taak mislukt: ${name}`, { data: { fout: error && error.message } }),
  });
  app.locals.slowLog = slowLog;
  app.use(slowLog.middleware);
  app.use((req, res, next) => withRequestCache(() => withScope(() => { bindStream(req); next(); })));
  // Foutmeldingen met foutcode, en details voor beheerders met de debugmodus aan (platform/error-report.js).
  const errorReport = createErrorReport({
    /**
     * Zet een 500-fout in het centrale logboek (met foutcode en request-id; de stacktrace wordt geschoond).
     * @param {{ req: object, errorId: string, error: Error }} info De fout en het verzoek.
     * @returns {void}
     */
    onError: ({ req, errorId, error }) => appLog.error('fout', `${req.method} ${normalizePath(req.originalUrl || req.url)}`, {
      tenantId: req.tenantId || null, requestId: req.requestId, errorCode: errorId, data: { stack: String((error && error.stack) || error).slice(0, 1200) },
    }),
    /**
     * Of dit verzoek foutdetails mag krijgen: debugmodus van de actieve omgeving aan en de gebruiker is beheerder.
     * @param {object} req Het verzoek.
     * @returns {boolean} true als details mee mogen.
     */
    debugFor: (req) => {
      const user = req.user !== undefined ? req.user : identify(req);
      return Boolean(user) && Roles.can(user, 'beheer') && settingsFor(req.tenantId).get('debugMode') === true;
    },
  });
  app.use(errorReport.attach);
  // Alles van de app (dashboard, modules, API, inloggen) staat onder /app/; de
  // hoofdmap is de webshop. Het voorvoegsel gaat hier eraf, zodat de rest van de
  // app ongewijzigd werkt (`req.inApp` onthoudt dat het verzoek van de app is).
  app.use((req, res, next) => {
    const match = /^\/app(?=[/?]|$)/.exec(req.url);
    if (!match) return next();
    req.inApp = true;
    const rest = req.url.slice(match[0].length);
    if (rest === '' || rest.startsWith('?')) return res.redirect(302, `app/${rest}`);
    req.url = rest;
    req.originalUrl = rest;
    next();
  });
  // Modules roepen de API relatief aan ('api/...'), dus vanuit beregening/
  // komt dat binnen als /beregening/api/...: zelfde API, prefix eraf.
  app.use((req, res, next) => {
    const match = /^\/([a-z0-9][a-z0-9-]*)(\/api\/.*)$/.exec(req.url);
    if (match && isModule(match[1])) req.url = match[2];
    next();
  });
  /**
   * Is dit een API-pad? Express routeert hoofdletterongevoelig (`/API/plans` komt bij dezelfde route uit),
   * dus alle controles die op het API-voorvoegsel leunen moeten dat ook zijn.
   * @param {string} url Pad of URL van het verzoek.
   * @returns {boolean} true als het pad met /api/ begint, in elke schrijfwijze.
   */
  const isApiPath = (url) => /^\/api\//i.test(url);
  // De sessie van een API-verzoek alvast ophalen via db.async (met PostgreSQL de pool): die query zet de hoofdthread
  // dan niet stil, zodat andere verzoeken intussen doorlopen. Statische bestanden niet (die hebben een eigen cache).
  app.use((req, res, next) => {
    if (!isApiPath(req.url)) return next();
    auth.prefetch(req).then(() => next(), () => next());
    return undefined;
  });
  /**
   * Een JSON-parser met een ruime limiet, maar alleen voor wie al een sessie heeft (of als gasten aan staan: dan is er geen
   * account nodig). Een bezoeker zonder sessie krijgt de kleine standaardlimiet, zodat hij de server niet herhaald
   * megabytes laat inlezen en parsen vóór de inlogcontrole (audit B-26). De sessie is hier al opgehaald door de prefetch.
   * @param {string} limit De ruime limiet, bijv. '12mb'.
   * @returns {import("express").RequestHandler} De middleware.
   */
  const gatedJson = (limit) => {
    const large = express.json({ limit });
    const small = express.json({ limit: '16kb' });
    return (req, res, next) => (auth.session(req) || guestsAllowed() ? large : small)(req, res, next);
  };
  // Grote limiet alleen voor de plananalyse (afbeelding als base64).
  app.use('/api/plan/analyze', gatedJson('12mb'));
  // Kleurtellingen van een herkend plan (zie recognitions.js).
  app.use('/api/plan/learn', express.json({ limit: '256kb' }));
  // Documentopmaak: het logo komt als data-adres mee (hoogstens 300 kB, met de overhead van base64 dus ruim 400 kB).
  app.use('/api/admin/document-layout', gatedJson('600kb'));
  app.use('/api/admin/mail-layout', gatedJson('600kb'));
  // Tekening + eindplan voor het meetcorpus (alleen als de organisatie dat aanzet, zie /api/plan/corpus).
  app.use('/api/plan/corpus', gatedJson('12mb'));
  // Een plan bevat de achtergrondafbeelding (base64).
  app.use('/api/plans', gatedJson('12mb'));
  // Een offerte met veel regels en lange teksten past niet in 16 kB.
  // Status van een webshopbestelling wijzigen (web-orders.js): alleen { status }.
  app.use('/api/admin/web-orders/packing-slips', express.json({ limit: '16kb' }));
  app.use('/api/admin/web-orders', express.json({ limit: '4kb' }));
  // Orderpick-app (webshop/orderpick.js): de gepickte regels (hoogstens MAX_LINES) en het aantal bekende zendingen.
  app.use('/api/orderpick', express.json({ limit: '16kb' }));
  app.use('/api/quotes', gatedJson('1mb'));
  // Offertesjablonen (60 regels, intro en voorwaarden) en het bedrijfsprofiel passen niet altijd in de standaardgrens van 16 kB (T-12).
  app.use(['/api/quote-templates', '/api/quote-profile'], express.json({ limit: '128kb' }));
  // Tekening indienen zonder inloggen (drawings.js): plan met achtergrond.
  app.use('/api/public/drawing', express.json({ limit: '2560kb' }));
  // Akkoord via de openbare link: met handtekening (PNG).
  app.use('/api/public', express.json({ limit: '512kb' }));
  // Foto's bij een werkorder (base64, verkleind in de browser): vóór de 1 MB hieronder.
  app.use(/^\/api\/workorders\/[^/]+\/photos$/, gatedJson('8mb'));
  // Uren en materiaal boeken (worklog.js): kleine regels.
  app.use(/^\/api\/workorders\/[^/]+\/(hours|materials)(\/[^/]+)?$/, express.json({ limit: '32kb' }));
  app.use('/api/workorders', gatedJson('1mb'));
  // Meldingen van klanten: foto's (base64, verkleind in de browser) en de tekst.
  app.use(/^\/api\/portal\/requests\/[^/]+\/photos$/, gatedJson('8mb'));
  app.use(['/api/portal/requests', '/api/service-requests'], express.json({ limit: '64kb' }));
  app.use('/api/news', express.json({ limit: '64kb' }));
  app.use('/api/admin/shop-content/images', gatedJson('8mb'));
  app.use('/api/admin/shop-content', gatedJson('512kb'));
  // Sproeierbibliotheek uit Excel (sprinklers.js): max. 300 behuizingen en 1000 nozzles.
  app.use('/api/sprinkler-library', gatedJson('2mb'));
  // Afbeelding bij een artikel (base64, verkleind in de browser): vóór de 256 kB hieronder.
  app.use(/^\/api\/stock\/items\/[^/]+\/image$/, gatedJson('8mb'));
  // Artikelen importeren uit Excel (artikelen/item-import.js): hoogstens 1000 regels; vóór de 256 kB van /api/stock.
  app.use('/api/stock/import-excel', gatedJson('1mb'));
  app.use('/api/stock/import-count', gatedJson('1mb'));
  app.use('/api/stock/price-lists', gatedJson('3mb'));
  app.use('/api/stock', express.json({ limit: '256kb' }));
  app.use('/api/suppliers', express.json({ limit: '32kb' }));
  // Klanten importeren uit Excel (verkoop/customer-import.js): hoogstens 500 regels.
  app.use('/api/customers/import', express.json({ limit: '256kb' }));
  // Leveranciersdocument inlezen (order-read-route.js): PDF of foto als base64, vóór de 256 kB hieronder.
  app.use('/api/purchase-orders/read', gatedJson('12mb'));
  app.use('/api/purchase-orders/:id/read-invoice', gatedJson('12mb'));
  app.use('/api/purchase-orders', express.json({ limit: '256kb' }));
  app.use('/api/invoices', gatedJson('1mb'));
  app.use('/api/debtors', express.json({ limit: '16kb' }));
  app.use('/api/visma', express.json({ limit: '32kb' }));
  // AI-koppeling (mcp/mcp-server.js): een concept-offerte met tot 100 regels.
  app.use('/mcp', express.json({ limit: '256kb' }));
  app.use(express.json({ limit: '16kb' }));
  /**
   * Of dit verzoek de openbare planner voor het indienen van een tekening opent (`?tekenen`, zonder inloggen) bij een organisatie waar de
   * onzichtbare captcha aan staat: alleen dan mag die pagina de scripts van reCAPTCHA laden.
   * @param {object} req Het verzoek.
   * @returns {boolean} true als de Content-Security-Policy erbij uitgebreid moet worden.
   */
  const publicPlannerCaptcha = (req) => {
    if (req.method !== 'GET' || !Object.prototype.hasOwnProperty.call(req.query, 'tekenen') || !/\/beregening\/?(index\.html)?$/.test(req.path)) return false;
    const slug = String(req.query.org ?? '').trim().toLowerCase().slice(0, 64);
    const owner = store.getTenantBySlug(slug || 'default');
    return Boolean(owner) && !auth.isAuthenticated(req) && Boolean(captcha.publicOf(owner.id));
  };
  app.use((req, res, next) => {
    res.setHeader('X-Content-Type-Options', 'nosniff');
    res.setHeader('Referrer-Policy', 'same-origin');
    res.setHeader('Content-Security-Policy', publicPlannerCaptcha(req) ? captchaCspWith(CSP) : CSP);
    res.setHeader('X-Frame-Options', 'DENY');
    res.setHeader('Cross-Origin-Opener-Policy', 'same-origin');
    res.setHeader('Cross-Origin-Resource-Policy', 'same-origin');
    res.setHeader('Permissions-Policy', 'geolocation=(), microphone=(), camera=(self), payment=(), usb=()');
    // Via https (de tunnel zet X-Forwarded-Proto): de browser onthoudt dat.
    if (req.headers['x-forwarded-proto'] === 'https') res.setHeader('Strict-Transport-Security', 'max-age=31536000');
    // API-antwoorden bevatten persoonsgegevens: nooit in een (proxy)cache.
    if (isApiPath(req.url)) res.setHeader('Cache-Control', 'no-store');
    next();
  });
  // Onderhoudsmodus tijdens een systeemupdate (zie platform/system-update.js): schrijfverzoeken wachten even.
  app.use(maintenanceGuard(systemUpdate));

  // Buiten /app: de webshop, de oude adressen (doorverwijzing) en de gezondheidscontrole.
  app.use((req, res, next) => {
    // De ontdekgegevens van de AI-koppeling (OAuth, zie mcp/oauth-server.js) staan volgens de standaard in de hoofdmap.
    if (req.inApp || req.path === '/api/health' || /^\/\.well-known\/oauth-(authorization-server|protected-resource)(\/|$)/.test(req.path)) return next();
    // Uit de oude webshop-URL gebleven webhooks van Mollie: nog een tijdje intern doorgeven.
    if (/^\/winkel\/mollie\/webhook\//.test(req.path)) req.url = req.url.slice('/winkel'.length);
    if (legacyAppRedirect(req, res)) return undefined;
    if (isApiPath(req.path)) return res.status(404).json({ error: 'not_found', message: 'Deze API-route bestaat niet.' });
    if (req.path === '/sw.js') return sendCleanupWorker(res);
    // Webshop uit: er is niets om te vinden (robots.txt van de shop zelf staat in webshop/storefront.js).
    if (req.path === '/robots.txt' && !settingsFor(tenant.id).get('storefront')) return res.type('text').send('User-agent: *\nDisallow: /\n');
    // Webshop uit: de hoofdpagina is dan de app (voorbeeld voor beheerders blijft kunnen).
    if (req.path === '/' && !settingsFor(tenant.id).get('storefront') && !Object.prototype.hasOwnProperty.call(req.query, 'voorbeeld')) return res.redirect(302, 'app/');
    // De webshop hoort bij de hoofdtenant: ook zonder inlog ziet de database alleen die organisatie (B-12 uit de audit van 1.33.0).
    limitTo(shopFamilyIds());
    return storefrontRouter(req, res, next);
  });

  // Wijzigingen via de API alleen vanaf de eigen site. SameSite=Lax houdt
  // andere sites buiten, maar niet andere subdomeinen van hetzelfde domein
  // (die tellen als "same-site"); de browser zegt in Sec-Fetch-Site waar een
  // verzoek vandaan komt. Zonder die kop (oudere browsers, scripts) geldt de
  // rest van de beveiliging gewoon.
  app.use('/api', (req, res, next) => {
    if (req.method === 'GET' || req.method === 'HEAD' || req.method === 'OPTIONS') return next();
    const site = req.headers['sec-fetch-site'];
    if (site === 'cross-site' || site === 'same-site') return res.status(403).json({ error: 'cross_site', message: 'Verzoek van een andere site geweigerd.' });
    next();
  });

  // Algemene bovengrens op schrijfacties via de API (CodeQL: missing rate limiting): per ingelogde gebruiker, anders per bezoeker.
  // Ruim genoeg voor de offline wachtrij; routes met een eigen, strengere limiet houden die. Openbare routes (/api/public) hebben hun eigen limieten.
  /**
   * Inloggen en de openbare klantlinks horen bij geen enkele sessie: een bestaande sessie van een andere organisatie
   * zou anders de gegevens van de eigen organisatie afschermen (FU-33 uit de audit van 1.47.8).
   * @param {object} req Het verzoek (binnen /api).
   * @returns {boolean} True als de vroege poorten de sessie niet mogen opzoeken.
   */
  const sessionBlind = (req) => {
    // Express routeert zonder hoofdlettergevoeligheid en met of zonder slash aan het eind: dat tellen we mee.
    const path = req.path.toLowerCase().replace(/\/+$/, '');
    return path === '/auth/login' || path.startsWith('/public/');
  };
  const apiWriteLimiter = createRateLimiter({ windowMs: 15 * 60 * 1000, max: Number(env.API_WRITE_LIMIT) || 1200, keyFn: (req) => `api-schrijven:${(!sessionBlind(req) && identify(req)?.id) || clientKey(req)}` });
  app.use('/api', (req, res, next) => {
    if (req.method === 'GET' || req.method === 'HEAD' || req.method === 'OPTIONS' || req.path.startsWith('/public/')) return next();
    apiWriteLimiter(req, res, next);
  });

  // Offline wachtrij (frontend/sw.js, werkorders/worklog.js): een bewaarde
  // wijziging draagt X-Aquatech-Owner (`<gebruiker>@<omgeving>` van wie hem
  // maakte). Is er intussen iemand anders ingelogd in deze browser, dan wordt
  // hij niet onder diens naam uitgevoerd.
  app.use('/api', (req, res, next) => {
    const owner = req.headers['x-aquatech-owner'];
    if (owner === undefined || req.method === 'GET' || req.method === 'HEAD' || sessionBlind(req)) return next();
    const user = identify(req);
    if (user && String(owner) === `${user.id}@${req.tenantId}`) return next();
    res.status(409).json({ error: 'owner_mismatch', message: 'Deze wijziging is gemaakt door een andere gebruiker of in een andere omgeving.' });
  });

  // Een module die uit staat: schrijfacties op haar instellingen (etiketsjablonen, prijsfactor, sproeierbibliotheek,
  // uitbesteden) worden geweigerd; welke adressen dat zijn staat in het moduleregister (`configuration.routes`).
  // Een onderdeel dat uit staat kan ook adressen helemaal dichtzetten, ook voor lezen (`configuration.blocked`, patronen
  // met `*`): alleen voor adressen die in een van die patronen voorkomen wordt de gebruiker hier al opgezocht.
  const everBlocked = [...MODULES, ...ModuleTools.FEATURES].flatMap((entry) => (entry.configuration && entry.configuration.blocked) || []);
  app.use('/api', (req, res, next) => {
    // Express routeert zonder hoofdlettergevoeligheid en met of zonder slash aan het eind: beide tellen hier mee.
    const routePath = `/api${req.path}`.toLowerCase().replace(/\/+$/, '');
    if (!everBlocked.some((pattern) => ModuleTools.matchesRoute(pattern, routePath, req.method))) return next();
    if (sessionBlind(req) || !identify(req)) return next();
    if (!ModuleTools.blockedRoutes(moduleFlagsOf(req.tenantId)).some((pattern) => ModuleTools.matchesRoute(pattern, routePath, req.method))) return next();
    res.status(409).json({ error: 'module_off', message: 'Dit onderdeel staat uit. Zet het eerst aan in Beheer > Modules aan/uit.' });
  });
  app.use('/api', (req, res, next) => {
    if (req.method === 'GET' || req.method === 'HEAD' || req.method === 'OPTIONS' || sessionBlind(req)) return next();
    const user = identify(req);
    if (!user) return next();
    // Express routeert zonder hoofdlettergevoeligheid: ook /api/Sprinkler-Library moet vergrendeld zijn.
    const fullPath = `/api${req.path}`.toLowerCase();
    const locked = ModuleTools.lockedRoutes(moduleFlagsOf(req.tenantId)).some((prefix) => fullPath === prefix || fullPath.startsWith(`${prefix}/`));
    if (!locked) return next();
    res.status(409).json({ error: 'module_off', message: 'Deze module staat uit. Zet hem eerst aan in Beheer > Modules aan/uit.' });
  });

  // Offline wachtrij (frontend/sw.js): een herhaald verzoek met dezelfde
  // Idempotency-Key wordt niet nog eens uitgevoerd (zie idempotency.js).
  const idempotency = createIdempotency();
  app.use('/api', idempotency.middleware((req) => {
    const user = sessionBlind(req) ? null : identify(req);
    return user ? `${user.id}@${req.tenantId}` : null;
  }));

  // Moet de gebruiker eerst zelf een nieuw wachtwoord kiezen (nieuw account of
  // reset door een beheerder), dan is alleen de wachtwoordpagina bereikbaar:
  // elke pagina toont die, de API weigert alles behalve wat die pagina nodig heeft.
  const PASSWORD_OPEN = /^\/api\/(me|health|auth\/[a-z]+|account\/password)$/i;
  app.use((req, res, next) => {
    // Scripts, stylesheets en afbeeldingen blijven bereikbaar (de
    // wachtwoordpagina gebruikt ze); daarvoor hoeft de sessie hier niet uit de database.
    const api = isApiPath(req.path);
    const page = !/\.[a-z0-9]+$/i.test(req.path) || req.path.endsWith('.html');
    if (!api && (!page || (req.method !== 'GET' && req.method !== 'HEAD'))) return next();
    const session = auth.session(req);
    if (session?.via !== 'user' || !session.user.must_change_password || PASSWORD_OPEN.test(req.path)) return next();
    if (api) return res.status(403).json({ error: 'password_change_required', message: 'Kies eerst een nieuw wachtwoord.' });
    res.setHeader('Cache-Control', 'no-store');
    sendAuthPage(res, PASSWORD_PAGE, session.user.tenant_id);
  });

  // Tweestapsverificatie verplicht voor beheerders en hoofdbeheerders (aanvalsanalyse 1.50.4, AV-01): zonder 2FA
  // stuurt elke pagina door naar Mijn profiel en weigert de API alles behalve wat die pagina nodig heeft om 2FA aan te
  // zetten. Noodschakelaar: omgeving ADMIN_TOTP_REQUIRED=0 (ook de wegwerp-app van de hersteltest gebruikt die).
  const adminTotpRequired = env.ADMIN_TOTP_REQUIRED !== '0' && process.env.ADMIN_TOTP_REQUIRED !== '0';
  /**
   * Moet dit account eerst tweestapsverificatie aanzetten? Geldt voor eigen accounts met de rol beheerder of hoofdbeheerder.
   * @param {object|null} user Rij uit users (met totp_enabled_at).
   * @returns {boolean} true als 2FA verplicht is en nog uit staat.
   */
  const needsTotpSetup = (user) => adminTotpRequired && Boolean(user) && user.kind === 'account' && !user.totp_enabled_at
    && (user.role === 'beheerder' || Number(user.platform_admin) === 1);
  // Openbare routes (offerte-, afspraak- en betaallinks) werken op een token, niet op de sessie; die blijven bereikbaar.
  const TOTP_OPEN = /^\/api\/(me|health|config|auth\/[a-z]+|account\/(password|profile|totp(\/[a-z]+)?)|public\/.*)$/i;
  app.use((req, res, next) => {
    const api = isApiPath(req.path);
    const page = !/\.[a-z0-9]+$/i.test(req.path) || req.path.endsWith('.html');
    if (!api && (!page || (req.method !== 'GET' && req.method !== 'HEAD'))) return next();
    const session = auth.session(req);
    const user = session?.via === 'user' ? session.user : null;
    if (!needsTotpSetup(user)) return next();
    if (api) {
      if (TOTP_OPEN.test(req.path)) return next();
      return res.status(403).json({ error: 'totp_setup_required', message: 'Zet eerst tweestapsverificatie aan in Mijn profiel.' });
    }
    // Alleen pagina's van de app; de webshop en de openbare pagina's (offerte, afspraak) blijven gewoon bereikbaar.
    const normalized = path.posix.normalize(req.path);
    const segments = normalized.split('/').filter(Boolean);
    if (!req.inApp || segments[0] === 'profiel' || segments[0] === 'openbaar') return next();
    const up = '../'.repeat(req.path.endsWith('/') ? segments.length : Math.max(segments.length - 1, 0));
    res.setHeader('Cache-Control', 'no-store');
    return res.redirect(302, `${up}profiel/?tweestaps=verplicht`);
  });

  // Inloggen: begrensd per bezoekersadres (`clientKey`, het echte adres achter de tunnel). Alleen mislukte
  // pogingen tellen mee: een geslaagde login en de eerste stap van twee stappen (antwoord `totp_required`)
  // krijgen hun telling terug, zodat collega's achter één aansluiting elkaar niet buitensluiten.
  // Het raden per account en per bezoeker remt `loginGuard` daarnaast af.
  const loginLimiter = createRateLimiter({
    windowMs: 15 * 60 * 1000,
    max: 10,
    keyFn: clientKey,
    refund: (_req, res) => res.statusCode < 400 || res.locals.refundLoginLimit === true,
  });
  // Daarnaast per gebruikersnaam: na 10 mislukte pogingen in 15 minuten is dat
  // account 15 minuten geblokkeerd (ook als de pogingen van veel IP's komen).
  const failures = new Map();
  const LOCK_MS = 15 * 60 * 1000;
  /**
   * Is deze gebruikersnaam (tijdelijk) geblokkeerd na te veel mislukte pogingen?
   * @param {string} name Sleutel (bijv. de gebruikersnaam).
   * @param {number} [max] Aantal mislukte pogingen waarna de sleutel geblokkeerd is.
   * @returns {boolean} true als hij geblokkeerd is.
   */
  const lockedOut = (name, max = 10) => {
    const entry = failures.get(name);
    if (entry && entry.reset <= Date.now()) failures.delete(name);
    return (failures.get(name)?.count || 0) >= max;
  };
  // De toegangscode is één gedeeld geheim: naast de grens per IP ook een grens
  // voor alle pogingen samen (een IP-adres is achter een proxy te vervalsen).
  const CODE_KEY = 'toegangscode';
  const CODE_MAX_FAILURES = 30;
  const CODE_EXTRA_KEY = 'toegangscode-extra';
  const CODE_EXTRA_FAILURES = 20;
  /**
   * Telt een mislukte poging.
   * @param {string} name Sleutel (bijv. de gebruikersnaam).
   * @returns {void}
   */
  const failed = (name) => {
    const entry = failures.get(name);
    if (!entry || entry.reset <= Date.now()) failures.set(name, { count: 1, reset: Date.now() + LOCK_MS });
    else entry.count += 1;
  };

  // Inlogpogingen tellen per account én bezoeker: wie het wachtwoord van een ander raadt, blokkeert alleen zichzelf en
  // sluit de echte gebruiker niet buiten. Daarnaast geldt een ruime grens per account voor alle bezoekers samen, zodat
  // raden vanaf veel adressen tegelijk ook stopt.
  const ACCOUNT_MAX_FAILURES = 100;
  const twoFactor = createTwoFactor(database, { vault });
  /** Na zoveel mislukte pogingen van een bezoeker op een account begint de oplopende vertraging. */
  const LOGIN_DELAY_AFTER = 3;
  const loginGuard = {
    /**
     * Is inloggen op dit account voor deze bezoeker geblokkeerd?
     * @param {object} req Het verzoek (bepaalt de bezoeker).
     * @param {string} account Sleutel van het account (`<organisatie>:<gebruikersnaam>`).
     * @param {number} [max] Aantal mislukte pogingen van deze bezoeker waarna hij geblokkeerd is.
     * @param {number} [accountMax] Aantal mislukte pogingen voor alle bezoekers samen.
     * @returns {boolean} true als hij geblokkeerd is.
     */
    blocked: (req, account, max = 10, accountMax = ACCOUNT_MAX_FAILURES) => lockedOut(`${account}@${clientKey(req)}`, max) || lockedOut(account, accountMax),
    /**
     * Telt een mislukte poging van deze bezoeker op dit account.
     * @param {object} req Het verzoek.
     * @param {string} account Sleutel van het account.
     * @returns {void}
     */
    fail: (req, account) => { failed(`${account}@${clientKey(req)}`); failed(account); },
    /**
     * Wist de tellers na een geslaagde login.
     * @param {object} req Het verzoek.
     * @param {string} account Sleutel van het account.
     * @returns {void}
     */
    clear: (req, account) => { failures.delete(`${account}@${clientKey(req)}`); failures.delete(account); },
    /**
     * Oplopende vertraging (5 uit de audit van 1.7.3): na drie mislukte pogingen van deze bezoeker op dit account wacht
     * elke volgende poging langer (1, 2, 4, daarna 8 seconden) voordat het wachtwoord wordt gecontroleerd. Een echte
     * gebruiker merkt er na een tikfout niets van; raden wordt traag. Alleen deze bezoeker wacht, anderen niet.
     * @param {object} req Het verzoek.
     * @param {string} account Sleutel van het account.
     * @returns {Promise<void>} Klaar na de wachttijd (meteen als er niets te wachten valt).
     */
    wait: (req, account) => {
      const entry = failures.get(`${account}@${clientKey(req)}`);
      const count = entry && entry.reset > Date.now() ? entry.count : 0;
      const delay = count >= LOGIN_DELAY_AFTER ? loginDelayMs * 2 ** Math.min(count - LOGIN_DELAY_AFTER, 3) : 0;
      return delay > 0 ? new Promise((resolve) => { setTimeout(resolve, delay).unref(); }) : Promise.resolve();
    },
  };
  /**
   * Ruimt de verlopen tellers van mislukte inlogpogingen op, zodat de lijst in het geheugen niet blijft groeien.
   * @returns {void}
   */
  app.locals.pruneLoginFailures = () => {
    for (const [name, entry] of failures) if (entry.reset <= Date.now()) failures.delete(name);
  };

  app.get('/api/health', (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.json({ ok: true, version, maintenance: systemUpdate.maintenance().active });
  });

  app.get('/api/auth/status', (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.json({ authenticated: auth.isAuthenticated(req), configured: Boolean(getAccessCode()), loginRequired: !guestsAllowed(), setupRequired: needsSetup() });
  });

  app.post('/api/auth/login', loginLimiter, wrap(async (req, res) => {
    // Onzichtbare captcha vóór het controleren van het wachtwoord (zo telt een afgewezen robot niet mee voor de blokkering van een gebruiker).
    const human = await captchaGate(req, tenant.id, 'login', req.body?.captchaToken);
    if (!human.ok) return res.status(human.status).json({ error: human.error, message: human.message });
    const username = String(req.body?.username ?? '').trim().toLowerCase().slice(0, 60);
    if (username) {
      // De organisatiecode bepaalt de organisatie (leeg = hoofdtenant); dezelfde
      // gebruikersnaam kan in meer organisaties bestaan. Testaccounts van een
      // testomgeving loggen in met de code van de organisatie of van die omgeving.
      // Zonder multitenancy bestaat er één organisatie: een ingevulde of onthouden code telt niet.
      const orgCode = multitenancyOn() ? String(req.body?.tenant ?? '').trim().toLowerCase().slice(0, 60) : '';
      let home = store.loginTenant(orgCode);
      const key = `${home?.id || orgCode}:${username}`;
      if (loginGuard.blocked(req, key)) {
        audit(req, 'inloggen_geblokkeerd', { username, organisatie: orgCode }, null, home?.id);
        return res.status(429).json({ error: 'locked', message: 'Te veel mislukte pogingen voor deze gebruiker. Probeer het over een kwartier opnieuw.' });
      }
      await loginGuard.wait(req, key);
      // Ook bij een onbekende code een wachtwoord controleren (gelijke looptijd).
      const password = String(req.body?.password ?? '').slice(0, 1024);
      let user = await store.authenticate(home?.id || null, username, password);
      // Hoofdbeheerders horen bij de hoofdtenant, maar loggen ook in als er
      // nog een andere organisatiecode in het veld staat (de browser onthoudt
      // de vorige) of als ze de naam van de hoofdtenant intypen.
      // Die poging telt mee voor de gebruikersnaam in de hoofdtenant, los van
      // de ingevulde code (anders geeft elke verzonnen code nieuwe pogingen).
      const mainKey = `${tenant.id}:${username}`;
      if (!user && home?.id !== tenant.id && !loginGuard.blocked(req, mainKey)) {
        // Ook hier de oplopende vertraging, met de teller van het hoofdaccount (wisselende codes omzeilen hem niet).
        await loginGuard.wait(req, mainKey);
        const admin = await store.authenticate(tenant.id, username, password);
        if (admin?.platform_admin) { user = admin; home = tenant; loginGuard.clear(req, mainKey); }
        else if (!admin) loginGuard.fail(req, mainKey);
      }
      // Testaccounts hebben platformbreed unieke namen: met een verkeerde of
      // vergeten organisatiecode (de browser onthoudt de vorige) zoeken we in de
      // testomgeving waar de naam bij hoort, met een eigen blokkering per omgeving.
      let testAccount = !user ? store.loginTenantOfTestAccount(username) : null;
      if (testAccount && !inScope(testAccount.home)) testAccount = null;
      if (testAccount && testAccount.home.id !== home?.id) {
        const testKey = `${testAccount.home.id}:${username}`;
        if (loginGuard.blocked(req, testKey)) {
          audit(req, 'inloggen_geblokkeerd', { username, organisatie: orgCode }, null, testAccount.home.id);
          return res.status(429).json({ error: 'locked', message: 'Te veel mislukte pogingen voor deze gebruiker. Probeer het over een kwartier opnieuw.' });
        }
        await loginGuard.wait(req, testKey);
        const testUser = await store.authenticate(testAccount.home.id, username, password);
        if (testUser) { user = testUser; home = testAccount.home; loginGuard.clear(req, testKey); }
        else loginGuard.fail(req, testKey);
      } else if (!user && !testAccount) {
        // Onbekende naam: toch een hash uitrekenen, zodat de looptijd niet verraadt of een testaccount bestaat.
        await store.authenticate(null, username, password);
      }
      if (!user) {
        loginGuard.fail(req, key);
        audit(req, 'inloggen_mislukt', { username, organisatie: orgCode }, null, home?.id);
        return res.status(401).json({ error: 'wrong_login', message: 'Onjuiste organisatiecode, gebruikersnaam of wachtwoord.' });
      }
      loginGuard.clear(req, `${home?.id || orgCode}:${username}`);
      // Tweede stap (5 uit de audit van 1.7.3): met tweestapsverificatie aan moet er een code uit de app of een
      // herstelcode bij. Verkeerde codes tellen apart per account, met dezelfde blokkering en vertraging.
      const totpKey = `totp:${user.id}`;
      /**
       * Of de tweede stap voor dit account geblokkeerd is (10 verkeerde codes); zo ja, staat het antwoord 429 al klaar.
       * @returns {boolean} true als het verzoek is afgewezen.
       */
      const totpLocked = () => {
        if (!loginGuard.blocked(req, totpKey, 10, 10)) return false;
        audit(req, 'inloggen_geblokkeerd', { username, via: 'tweestaps' }, user.id, user.tenant_id);
        res.status(429).json({ error: 'locked', message: 'Te veel verkeerde codes. Probeer het over een kwartier opnieuw.' });
        return true;
      };
      if (totpLocked()) return undefined;
      await loginGuard.wait(req, totpKey);
      // Opnieuw na het wachten: een gelijktijdig verzoek kan intussen de tiende fout hebben vastgelegd.
      if (totpLocked()) return undefined;
      const second = twoFactor.check(user, String(req.body?.totp ?? '').slice(0, 40));
      if (!second.ok) {
        if (second.missing) {
          res.locals.refundLoginLimit = true;
          return res.status(401).json({ error: 'totp_required', message: 'Vul de code uit je authenticator-app in.' });
        }
        loginGuard.fail(req, totpKey);
        audit(req, 'inloggen_mislukt', { username, via: 'tweestaps' }, user.id, user.tenant_id);
        return res.status(401).json({ error: 'totp_wrong', message: 'De code klopt niet. Gebruik de nieuwste code uit de app of een herstelcode.' });
      }
      if (second.required) loginGuard.clear(req, totpKey);
      if (second.recoveryUsed) audit(req, 'herstelcode_gebruikt', {}, user.id, user.tenant_id);
      // Testaccounts horen bij een testomgeving van de organisatie.
      if ((home.disabled || !organizationActive(user.tenant_id)) && !user.platform_admin) {
        audit(req, 'inloggen_geweigerd', { username, reden: 'tenant_uitgeschakeld' }, user.id, user.tenant_id);
        return res.status(403).json({ error: 'tenant_disabled', message: 'Deze organisatie is uitgeschakeld. Neem contact op met de beheerder van het platform.' });
      }
      // Een webshopklant logt pas in na het bevestigen van zijn e-mailadres (aanvalsanalyse AV-02; shopAccounts staat hieronder).
      if (shopAccounts.needsVerification(user)) {
        const refused = shopAccounts.refuseUnverified(req, user, 'app');
        return res.status(refused.status).json({ error: refused.code, message: refused.error });
      }
      impersonation.stop(req, res, 'opnieuw_ingelogd');
      auth.setCookie(req, res, user.id);
      clearEnvironment(req, res);
      audit(req, 'ingelogd', { via: 'account' }, user.id, user.tenant_id);
      return res.json({ ok: true, tenant: home.slug === 'default' ? '' : home.slug });
    }
    if (!getAccessCode()) {
      return res.status(400).json({ error: 'username_required', message: 'Vul je gebruikersnaam en wachtwoord in.' });
    }
    // Drie grenzen: per bezoeker (10), voor alle mislukte pogingen samen (30) en, daarboven, een kleine gedeelde extra ruimte
    // (20) voor bezoekers zonder eigen mislukte poging. Zonder die ruimte houdt één anonieme bezoeker de code-login voor
    // iedereen dicht (audit B-21); met een onbegrensde uitzondering zou raden vanaf steeds nieuwe adressen weer kunnen. Zo
    // zijn er per kwartier hoogstens 50 gokken te doen (30 + 20), ook met veel adressen, en komt een juiste code van een verse
    // bezoeker binnen zolang die extra ruimte niet is opgebruikt. Een mislukte poging telt voor alle grenzen waar ze onder valt.
    const visitorKey = `${CODE_KEY}@${clientKey(req)}`;
    const jointLocked = lockedOut(CODE_KEY, CODE_MAX_FAILURES);
    const usesExtra = jointLocked && !lockedOut(visitorKey, 10) && !(failures.get(visitorKey)?.count > 0);
    if (lockedOut(visitorKey, 10) || (jointLocked && !usesExtra) || (usesExtra && lockedOut(CODE_EXTRA_KEY, CODE_EXTRA_FAILURES))) {
      audit(req, 'inloggen_geblokkeerd', { via: 'toegangscode' }, null);
      return res.status(429).json({ error: 'locked', message: 'Te veel mislukte pogingen met de toegangscode. Probeer het over een kwartier opnieuw.' });
    }
    if (!auth.checkCode(String(req.body?.code ?? req.body?.password ?? ''))) {
      failed(CODE_KEY);
      failed(visitorKey);
      if (usesExtra) failed(CODE_EXTRA_KEY);
      audit(req, 'inloggen_mislukt', { via: 'toegangscode' }, null);
      return res.status(401).json({ error: 'wrong_code', message: 'Onjuiste toegangscode.' });
    }
    impersonation.stop(req, res, 'opnieuw_ingelogd');
    auth.setCookie(req, res);
    clearEnvironment(req, res);
    audit(req, 'ingelogd', { via: 'toegangscode' }, null);
    res.json({ ok: true });
  }));

  app.post('/api/auth/logout', (req, res) => {
    impersonation.stop(req, res, 'uitgelogd');
    const session = auth.session(req);
    if (session) audit(req, 'uitgelogd', {}, session.user?.id || session.row.user_id, session.row.tenant_id);
    auth.clearCookie(req, res);
    clearEnvironment(req, res);
    res.json({ ok: true });
  });

  // ---------- Eerste start: het eerste beheerdersaccount ----------
  // Zolang er geen beheerder met een eigen account is, krijgt elke bezoeker
  // die niet is ingelogd het instelscherm (setup.html). Met een ingestelde
  // toegangscode moet die code erbij, anders kan iedereen met de URL het
  // eerste account claimen.
  app.get('/api/setup', (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.json({ required: needsSetup(), codeRequired: true, codeKind: getAccessCode() ? 'toegangscode' : 'installatiecode' });
  });

  app.post('/api/setup', loginLimiter, wrap(async (req, res) => {
    if (!req.is('application/json')) return res.status(415).json({ error: 'json_required', message: 'Verwacht JSON.' });
    if (!needsSetup()) return res.status(409).json({ error: 'already_setup', message: 'Er is al een beheerder. Log in met je account.' });
    const code = String(req.body?.code ?? '');
    if (getAccessCode() ? !auth.checkCode(code) : !auth.safeEqual(normalizeCode(code), normalizeCode(installCode))) {
      audit(req, 'installatie_mislukt', {}, null);
      return res.status(401).json({ error: 'wrong_code', message: getAccessCode() ? 'Onjuiste toegangscode.' : 'Onjuiste installatiecode. Je vindt die in het serverlog (docker compose logs).' });
    }
    const { username, displayName, password } = req.body || {};
    // De eerste beheerder is ook hoofdbeheerder (alle tenants).
    const out = await store.createAccount(tenant.id, { username: String(username || '').trim().toLowerCase(), displayName, role: 'beheerder', password }, { platformAdmin: true });
    if (out.error) return res.status(400).json({ error: 'invalid_user', message: out.error });
    console.log(`Eerste beheerder aangemaakt: ${out.user.username}`);
    auth.setCookie(req, res, out.user.id);
    audit(req, 'eerste_beheerder', { username: out.user.username }, out.user.id);
    res.status(201).json({ ok: true, user: store.publicUser(out.user) });
  }));

  // ---------- Wie is er ingelogd? ----------
  // Toegangscode = beheerder; een account = die gebruiker; staan gasten aan
  // (Beheer > Instellingen) en is er geen code, dan is iedereen anders een gast
  // met een eigen (anonieme) gebruiker per browser. Een gast wordt pas
  // aangemaakt bij het eerste opslaan (ensureUser), niet bij elk bezoek.
  //
  // req.user is daarna de gebruiker zoals die in de gekozen omgeving werkt:
  // tenant_id = de actieve omgeving (live of test), home_tenant_id = de tenant
  // waar het account bij hoort. req.tenantId = de actieve omgeving (zonder
  // inlog de hoofdtenant). Alle gegevens (plannen, historie, instellingen)
  // gaan via req.tenantId; gebruikersbeheer via usersTenantOf(req).
  /**
   * Of de tenant van een account in gebruik is: bestaat, niet uitgeschakeld, en
   * bij een testomgeving ook de organisatie erboven niet uitgeschakeld.
   * @param {string} tenantId Id van de eigen tenant van het account.
   * @returns {boolean} true als het account mag werken.
   */
  function organizationActive(tenantId) {
    const home = store.getTenant(tenantId);
    if (!home || home.disabled || !inScope(home)) return false;
    if (!home.parent_id) return true;
    const parent = store.getTenant(home.parent_id);
    return Boolean(parent && !parent.disabled);
  }

  /**
   * Bepaalt wie het verzoek doet en zet req.user en req.tenantId.
   * @param {object} req Het verzoek.
   * @returns {object|null} De gebruiker, of null.
   */
  function identify(req) {
    if (req.user !== undefined) return req.user;
    const session = auth.session(req);
    let user = null;
    if (session?.via === 'code') user = store.systemUser(tenant.id, 'beheerder', 'Beheerder (toegangscode)');
    else if (session?.via === 'user') user = session.user;
    else if (guestsAllowed()) {
      const gid = auth.guestId(req);
      const guest = gid && store.getUser(gid);
      user = guest && guest.kind === 'gast' && guest.tenant_id === tenant.id && !guest.disabled ? guest : null;
    }
    if (user && !organizationActive(user.tenant_id) && !(user.platform_admin && store.getTenant(user.tenant_id))) user = null;
    if (user) {
      store.touchUser(user);
      // Een hoofdbeheerder kan tijdelijk als een andere gebruiker werken, een
      // beheerder in een testomgeving als een klant (zie impersonation.js).
      const as = session?.via === 'user' ? impersonation.resolve(req, user) : null;
      user = as || actingUser(req, user);
      user = withRights(user);
    }
    req.user = user;
    req.tenantId = user ? user.tenant_id : tenant.id;
    // Vanaf hier ziet de database (PostgreSQL, policies) alleen de omgevingen van de eigen organisatie; een
    // hoofdbeheerder werkt platformbreed (2 uit de audit van 1.7.3, database/tenant-scope.js).
    if (user && !user.platform_admin) limitTo(store.familyIds(user.home_tenant_id || user.tenant_id));
    return user;
  }

  // ---------- Omgevingen: live en test, wisselen zonder opnieuw inloggen ----------
  // De keuze staat in een ondertekende cookie die aan de gebruiker vastzit
  // (`<user-id>:<tenant-id>`); bij elk verzoek wordt opnieuw gecontroleerd of
  // de gebruiker daar nog mag komen. De tweede cookie (leesbaar voor de
  // frontend, niet beveiligend) toont de testbalk en scheidt het lokale
  // concept van de planner per omgeving.
  const ENV_COOKIE = 'aquatech_env';
  const ENV_HINT = 'aquatech_env_hint';

  /**
   * Rechten van de eigen rol zoals de organisatie die heeft ingesteld (Beheer
   * > Rollen); roles.js valt terug op de standaard.
   * @param {object} user De gebruiker.
   * @returns {object} De gebruiker met rights.
   */
  function withRights(user) {
    if (user.platform_admin) return user;
    return { ...user, rights: store.roles.rightsFor(user.home_tenant_id || user.tenant_id, user.role) };
  }

  /**
   * De gebruiker zoals die in de gekozen omgeving werkt (cookie aquatech_env).
   * @param {object} req Het verzoek.
   * @param {object} user Het account.
   * @returns {object} De gebruiker met tenant_id = actieve omgeving en home_tenant_id = eigen tenant.
   */
  function actingUser(req, user) {
    const base = { ...user, home_tenant_id: user.tenant_id };
    const raw = auth.readSigned(req, ENV_COOKIE, 'env');
    if (!raw) return base;
    const [cookieUserId, cookieTenantId] = raw.split(':');
    if (cookieUserId !== user.id || !cookieTenantId || cookieTenantId === user.tenant_id) return base;
    if (!inScopeOnly(store.accessibleTenants(user)).some((accessible) => accessible.id === cookieTenantId)) return base;
    return { ...base, tenant_id: cookieTenantId, role: user.platform_admin ? 'beheerder' : user.role };
  }

  /**
   * Toegankelijke omgevingen van een (werkende) gebruiker: op basis van het
   * account in de eigen tenant, niet van de omgeving waar die nu werkt.
   * @param {object} user De gebruiker.
   * @returns {object[]} De omgevingen.
   */
  const accessibleFor = (user) => inScopeOnly(store.accessibleTenants({ ...user, tenant_id: user.home_tenant_id || user.tenant_id }));

  /**
   * Wist de omgevingscookies; alleen wat er is (de sessie-cookie blijft zo de eerste Set-Cookie).
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @returns {void}
   */
  function clearEnvironment(req, res) {
    const cookies = parseCookies(req.headers.cookie);
    if (cookies[ENV_COOKIE]) auth.clearNamed(res, ENV_COOKIE);
    if (cookies[ENV_HINT]) auth.clearNamed(res, ENV_HINT);
  }

  /**
   * Een omgeving voor de frontend, met de naam van de live-tenant.
   * @param {object|null} tenantRow De tenant.
   * @returns {object|null} De omgeving, of null.
   */
  function environmentInfo(tenantRow) {
    if (!tenantRow) return null;
    const parent = tenantRow.parent_id ? store.getTenant(tenantRow.parent_id) : null;
    return { ...store.tenantRow(tenantRow), parentName: parent ? parent.name : null };
  }


  const guestLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 60, keyFn: clientKey });
  /**
   * De gebruiker, of (met gasten aan) een nieuwe gast; begrensd per IP.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @returns {object|null|undefined} De gebruiker; null zonder; undefined als de limiet al heeft geantwoord.
   */
  function ensureUser(req, res) {
    const user = identify(req);
    if (user || !guestsAllowed()) return user;
    // De limiter roept next() direct aan, of beantwoordt zelf met 429.
    let allowed = false;
    guestLimiter(req, res, () => { allowed = true; });
    if (!allowed) return undefined;
    const guest = store.createGuest(tenant.id);
    auth.setGuestCookie(req, res, guest.id);
    req.user = withRights(guest);
    return req.user;
  }

  /**
   * Middleware: alleen met een gebruiker (of nieuwe gast).
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {Function} next Volgende stap.
   * @returns {void}
   */
  const requireUser = (req, res, next) => {
    const user = ensureUser(req, res);
    if (user === undefined) return; // limiet al beantwoord
    if (!user) return res.status(401).json({ error: 'not_logged_in', message: 'Log eerst in.' });
    next();
  };
  // Rechten per rol staan in frontend/shared/roles.js; een hoofdbeheerder mag alles.
  const FORBIDDEN = {
    beheer: 'Alleen voor beheerders.',
    offertes: 'Alleen voor beheerders en installateurs.',
    klanten: 'Alleen voor medewerkers met toegang tot de klanten.',
    'offertes.alle': 'Alleen voor beheerders en installateurs.',
    'plannen.alle': 'Alleen voor beheerders en installateurs.',
    werkorders: 'Alleen voor medewerkers met toegang tot werkorders.',
    planning: 'Alleen voor medewerkers met toegang tot de planning.',
    uitbesteden: 'Je rol heeft geen toegang tot uitbesteden.',
    nieuws: 'Je rol mag geen nieuwsberichten plaatsen.',
    voorraad: 'Je rol heeft geen toegang tot Artikelen.',
    orderpick: 'Je rol mag geen orders picken.',
    portaal: 'Het klantportaal is er voor klanten.',
    plannen: 'Je rol heeft geen toegang tot de beregeningsplanner.',
  };
  /**
   * Middleware die een recht eist (rechten per rol in frontend/shared/roles.js).
   * @param {string} right Het recht.
   * @returns {import("express").RequestHandler} Middleware.
   */
  const requireRight = (right) => (req, res, next) => {
    const user = identify(req);
    if (!user) return res.status(401).json({ error: 'not_logged_in', message: 'Log eerst in.' });
    if (!Roles.can(user, right)) return res.status(403).json({ error: 'forbidden', message: FORBIDDEN[right] || 'Geen toegang.' });
    next();
  };
  /**
   * Middleware die minstens één van de rechten eist.
   * @param {string[]} rights De rechten.
   * @returns {import("express").RequestHandler} Middleware.
   */
  const requireAnyRight = (rights) => (req, res, next) => {
    const user = identify(req);
    if (!user) return res.status(401).json({ error: 'not_logged_in', message: 'Log eerst in.' });
    if (!rights.some((right) => Roles.can(user, right))) return res.status(403).json({ error: 'forbidden', message: FORBIDDEN[rights[0]] || 'Geen toegang.' });
    next();
  };
  const requireAdmin = requireRight('beheer');
  /**
   * Middleware: een gebruiker (of nieuwe gast) met het recht plannen.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {Function} next Volgende stap.
   * @returns {void}
   */
  const requirePlans = (req, res, next) => requireUser(req, res, () => {
    if (!Roles.can(req.user, 'plannen')) return res.status(403).json({ error: 'forbidden', message: FORBIDDEN.plannen });
    next();
  });
  /**
   * Middleware: alleen voor hoofdbeheerders.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {Function} next Volgende stap.
   * @returns {void}
   */
  const requirePlatformAdmin = (req, res, next) => {
    const user = identify(req);
    if (!user) return res.status(401).json({ error: 'not_logged_in', message: 'Log eerst in.' });
    if (!user.platform_admin) return res.status(403).json({ error: 'forbidden', message: 'Alleen voor hoofdbeheerders.' });
    next();
  };
  /**
   * Middleware: schrijven alleen met JSON (geen cross-site formulieren).
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {Function} next Volgende stap.
   * @returns {void}
   */
  const requireJson = (req, res, next) => {
    if (req.is('application/json')) return next();
    res.status(415).json({ error: 'json_required', message: 'Verwacht JSON.' });
  };
  /**
   * Het IP-adres van de bezoeker (CF-Connecting-IP achter de tunnel).
   * @param {object} req Het verzoek.
   * @returns {string} Het adres.
   */
  const ipOf = (req) => remoteIp(req);

  /**
   * De organisatiecode waarmee de gebruiker inlogt (leeg voor de hoofdtenant).
   * @param {object|null} user De gebruiker.
   * @returns {string} De code.
   */
  const loginCodeOf = (user) => {
    const tenantRow = user && store.getTenant(user.home_tenant_id || user.tenant_id);
    return !tenantRow || tenantRow.slug === 'default' || !multitenancyOn() ? '' : tenantRow.slug;
  };

  registerAccountRoutes(app, { store, auth, identify, audit, requireJson, wrap, lockedOut, failed, failures });

  app.get('/api/me', (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const user = identify(req);
    const via = auth.session(req)?.via || (user ? 'gast' : null);
    const active = environmentInfo(store.getTenant(req.tenantId));
    // De leesbare hint-cookie volgt de werkelijke omgeving (bijv. na het
    // verwijderen van een testomgeving valt de gebruiker terug op live).
    const hint = parseHint(req);
    const wanted = user && active && active.environment === 'test' ? `${active.slug}|${active.name}` : null;
    if (hint !== wanted) {
      if (wanted) auth.setPlain(req, res, ENV_HINT, wanted, { httpOnly: false });
      else auth.clearNamed(res, ENV_HINT);
    }
    impersonation.syncHint(req, res, user);
    const imp = user?.impersonation;
    res.json({
      user: user ? store.publicUser(user) : null,
      via,
      // Persoonlijke voorkeuren (Mijn profiel), alleen voor een eigen account.
      preferences: user?.kind === 'account' && !user.impersonation ? preferencesOf(user) : null,
      tenant: active,
      platformAdmin: Boolean(user?.platform_admin),
      // Mag het systeem bijwerken vanuit Beheer > Updates (zie canUpdate).
      systemUpdate: Boolean(user) && canUpdate(req),
      // Of meer organisaties naast elkaar draaien; zo niet, dan verbergt de frontend het tenant-specifieke deel.
      multitenancy: multitenancyOn(),
      // Organisatiecode waarmee de gebruikers van deze organisatie inloggen
      // (leeg voor de hoofdtenant).
      loginCode: loginCodeOf(user),
      // Wat deze gebruiker mag (zie roles.js); een nog niet bewaarde gast is een klant.
      rights: user ? Roles.rightsOf(user) : guestsAllowed() ? store.roles.rightsFor(tenant.id, 'klant') : [],
      // Tijdens een impersonatie wordt er niet gewisseld (eerst terug naar het eigen account).
      environments: user && !imp ? accessibleFor(user).length : 0,
      impersonation: imp ? { by: user.impersonator.display_name, expiresAt: imp.expiresAt, live: imp.live, environment: imp.tenantName, mode: imp.mode } : null,
      // Aantal nieuwe berichten en versies sinds het vorige bezoek aan Nieuws
      // (alleen met een eigen account; uit het geheugen, zie news.js).
      news: user?.kind === 'account' && !imp
        ? unreadCount({ marks: newsStore.marks(req.tenantId), prefs: preferencesOf(user), user, rights: Roles.rightsOf(user), customer: isCustomer(req, user) })
        : 0,

      // Staan gasten aan, dan werkt iedereen zonder inloggen als (nieuwe) gast.
      guest: !user && guestsAllowed(),
      accessCodeConfigured: Boolean(getAccessCode()),
      setupRequired: needsSetup(),
    });
  });

  /**
   * De leesbare omgevingscookie (testlabel).
   * @param {object} req Het verzoek.
   * @returns {string|null} '<slug>|<naam>', of null.
   */
  function parseHint(req) {
    const raw = parseCookies(req.headers.cookie)[ENV_HINT];
    return typeof raw === 'string' && raw ? raw : null;
  }

  // Omgevingen waarin deze gebruiker mag werken, en wisselen.
  app.get('/api/environments', (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const user = identify(req);
    if (!user) return res.status(401).json({ error: 'not_logged_in', message: 'Log eerst in.' });
    res.json({ current: req.tenantId, home: user.home_tenant_id, items: accessibleFor(user).map(environmentInfo) });
  });

  app.post('/api/environment', requireJson, (req, res) => {
    const user = identify(req);
    if (!user || user.kind === 'gast') return res.status(401).json({ error: 'not_logged_in', message: 'Log eerst in.' });
    if (user.impersonator) return res.status(409).json({ error: 'impersonating', message: 'Ga eerst terug naar je eigen account.' });
    const requestedId = String(req.body?.tenantId || '');
    const target = accessibleFor(user).find((environment) => environment.id === requestedId);
    if (!target) return res.status(404).json({ error: 'not_found', message: 'Omgeving niet gevonden.' });
    clearEnvironment(req, res);
    if (target.id !== user.home_tenant_id) {
      auth.setSigned(req, res, ENV_COOKIE, `${user.id}:${target.id}`, 'env');
      if (target.environment === 'test') auth.setPlain(req, res, ENV_HINT, `${target.slug}|${target.name}`, { httpOnly: false });
    }
    console.log(`${user.display_name} werkt nu in ${target.name} (${target.environment})`);
    res.json({ ok: true, tenant: environmentInfo(target) });
  });


  // ---------- Plannen: alleen de eigen plannen ----------
  const planLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 900, keyFn: (req) => req.user?.id || clientKey(req) });
  /**
   * Is dit een plan (object met areas)?
   * @param {*} data De invoer.
   * @returns {boolean} true als het een plan is.
   */
  const validPlan = (data) => data && typeof data === 'object' && !Array.isArray(data) && Array.isArray(data.areas) && !hasUnsafePlanFields(data);

  // Eigen plannen; beheerders en installateurs met ?all=1 alle plannen van
  // de organisatie (zonder historie: die is alleen voor beheerders).
  app.get('/api/plans', (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const user = identify(req);
    if (!user || !Roles.can(user, 'plannen')) return res.json({ items: [] });
    const all = req.query.all === '1' && Roles.can(user, 'plannen.alle');
    res.json({ items: store.listPlans(req.tenantId, { ownerId: all ? null : user.id, reviewStatus: req.query.review || null, archive: archiveModeOf(req.query.archief) }) });
  });

  app.get('/api/plans/:id', (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const user = identify(req);
    if (user && !Roles.can(user, 'plannen')) return res.status(403).json({ error: 'forbidden', message: FORBIDDEN.plannen });
    // Alleen de eigenaar (of beheerder/installateur); anders 404, zodat niet te zien is
    // of een plan van iemand anders bestaat.
    const plan = user && store.getPlan(user, req.params.id);
    if (!plan) return res.status(404).json({ error: 'not_found', message: 'Plan niet gevonden.' });
    res.json(plan);
  });

  app.post('/api/plans', requireJson, requirePlans, planLimiter, (req, res) => {
    const data = req.body?.data;
    if (!validPlan(data)) return res.status(400).json({ error: 'invalid_plan', message: 'Ongeldig plan.' });
    res.status(201).json(store.savePlan(req.user, null, data, ipOf(req)));
  });

  app.put('/api/plans/:id', requireJson, requirePlans, planLimiter, (req, res) => {
    const data = req.body?.data;
    if (!validPlan(data)) return res.status(400).json({ error: 'invalid_plan', message: 'Ongeldig plan.' });
    const plan = store.savePlan(req.user, req.params.id, data, ipOf(req));
    if (!plan) return res.status(404).json({ error: 'not_found', message: 'Plan niet gevonden.' });
    res.json(plan);
  });

  app.delete('/api/plans/:id', (req, res) => {
    const user = identify(req);
    if (user && !Roles.can(user, 'plannen')) return res.status(403).json({ error: 'forbidden', message: FORBIDDEN.plannen });
    if (!user || !store.deletePlan(user, req.params.id, ipOf(req))) return res.status(404).json({ error: 'not_found', message: 'Plan niet gevonden.' });
    res.json({ ok: true });
  });

  // ---------- Beheer: historie, alle plannen, gebruikers ----------
  app.use('/api/admin', (req, res, next) => { res.setHeader('Cache-Control', 'no-store'); next(); }, requireAdmin);

  app.get('/api/admin/history', async (req, res) => {
    const { limit, offset, user, q: search, action } = req.query;
    res.json(await store.listHistoryAsync(req.tenantId, { limit, offset, userId: user, search, action }));
  });

  app.get('/api/admin/history/:id', (req, res) => {
    const entry = store.getHistory(req.tenantId, req.params.id);
    if (!entry) return res.status(404).json({ error: 'not_found', message: 'Niet gevonden.' });
    res.json(entry);
  });

  app.get('/api/admin/plans', (req, res) => {
    res.json({ items: store.listPlans(req.tenantId, {
      ownerId: req.query.owner ? String(req.query.owner) : null,
      includeDeleted: req.query.deleted === '1',
      withHistory: true,
      reviewStatus: req.query.review || null,
      archive: archiveModeOf(req.query.archief),
    }) });
  });

  // Tijdlijn van één plan (ook als het plan verwijderd is).
  app.get('/api/admin/plans/:id/history', (req, res) => {
    res.json(store.listHistory(req.tenantId, { planId: req.params.id, limit: 500 }));
  });

  app.get('/api/admin/plans/:id', (req, res) => {
    const plan = store.getPlan(req.user, req.params.id);
    if (!plan) return res.status(404).json({ error: 'not_found', message: 'Plan niet gevonden.' });
    res.json(plan);
  });

  /**
   * Waar de gebruikers staan: bij de live-tenant (ook in een testomgeving).
   * Testaccounts (zie test-data.js) horen bij de testomgeving zelf en beheren
   * alleen de gebruikers daarvan, nooit die van live.
   * @param {object} req Het verzoek.
   * @returns {string} Id van de tenant met de gebruikers.
   */
  const usersTenantOf = (req) => (req.user && req.user.home_tenant_id === req.tenantId ? req.tenantId : homeOf(req.tenantId));
  registerTwoFactorRoutes(app, { twoFactor, auth, store, identify, requireJson, requireRight, usersTenantOf, audit, guard: loginGuard });

  /**
   * Een hoofdbeheerder kan alleen door een (andere) hoofdbeheerder worden
   * gewijzigd, uitgeschakeld of uitgelogd, niet door een beheerder van de tenant.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {string} userId Id van de gebruiker.
   * @returns {boolean} true als het geweigerd is (antwoord al verstuurd).
   */
  function guardPlatformAdmin(req, res, userId) {
    const target = store.getUser(userId);
    if (!target || !target.platform_admin || req.user.platform_admin) return false;
    res.status(403).json({ error: 'forbidden', message: 'Alleen een hoofdbeheerder kan een hoofdbeheerder wijzigen.' });
    return true;
  }

  app.get('/api/admin/users', async (req, res) => {
    const home = usersTenantOf(req);
    // Zonder limit komt alles (zoals voorheen); Beheer vraagt met zoektekst, groep, rol en pagina.
    const options = { search: String(req.query.q || '').trim().slice(0, 100), group: String(req.query.groep || ''), role: String(req.query.rol || ''), customerKeys: store.roles.keysOfKind(home, 'klant'), limit: req.query.limit, offset: req.query.offset };
    if (!(Number(options.limit) > 0)) return res.json({ items: await store.listUsersAsync(home, options), roles: store.roles.list(home) });
    const [items, total] = await Promise.all([store.listUsersAsync(home, options), store.countUsersAsync(home, options)]);
    res.json({ items, total, roles: store.roles.list(home) });
  });

  // ---------- Rollen (Beheer > Rollen, zie platform/roles-routes.js) ----------
  registerRoleRoutes(app, { store, audit, requireJson });

  app.post('/api/admin/users', requireJson, wrap(async (req, res) => {
    const { username, displayName, role, password } = req.body || {};
    const home = usersTenantOf(req);
    const out = await store.createAccount(home, { username: String(username || '').trim().toLowerCase(), displayName, role, password },
      { mustChangePassword: req.body?.mustChangePassword !== false });
    if (out.error) return res.status(400).json({ error: 'invalid_user', message: out.error });
    audit(req, 'gebruiker_aangemaakt', { userId: out.user.id, username: out.user.username, role: out.user.role }, undefined, home);
    res.status(201).json(store.publicUser(out.user));
  }));

  app.patch('/api/admin/users/:id', requireJson, wrap(async (req, res) => {
    const input = {};
    for (const field of ['displayName', 'role', 'disabled', 'password', 'username', 'customerGroup', 'wholesale', 'wholesaleDiscount']) if (req.body?.[field] !== undefined) input[field] = req.body[field];
    withMustChange(input, req.body);
    const home = usersTenantOf(req);
    // Een deel van de velden (bijvoorbeeld alleen het btw-nummer) vult het bestaande profiel aan; een onbekend account geeft hieronder 404.
    const existing = store.businessProfile(home, req.params.id);
    if (existing && ['companyName', 'kvkNumber', 'vatNumber'].some((field) => req.body?.[field] !== undefined)) {
      const checked = sanitizeBusinessProfile({ companyName: existing.companyName, kvkNumber: existing.kvkNumber, vatNumber: existing.vatNumber, ...req.body });
      if (checked.error) return res.status(400).json({ error: 'invalid_user', message: checked.error, field: checked.field });
      input.business = checked.profile;
    }
    if (guardPlatformAdmin(req, res, req.params.id)) return;
    const out = await store.updateAccount(home, req.params.id, input);
    if (out.error) return res.status(out.status || 400).json({ error: 'invalid_user', message: out.error });
    auditUserChange(req, out.user, input, home);
    res.json(store.publicUser(out.user));
  }));

  /**
   * Wachtwoord wijzigen na de eerste aanmelding: aan/uit te zetten, en standaard
   * aan als een beheerder een nieuw wachtwoord instelt.
   * @param {object} input De wijzigingen (wordt aangevuld).
   * @param {object} body Het verzoek.
   * @returns {object} input.
   */
  function withMustChange(input, body) {
    if (body?.mustChangePassword !== undefined) input.mustChangePassword = Boolean(body.mustChangePassword);
    else if (input.password !== undefined) input.mustChangePassword = true;
    return input;
  }

  /**
   * Auditregel voor een gewijzigde gebruiker: welke velden, nooit de waarden van een wachtwoord.
   * @param {object} req Het verzoek.
   * @param {object} user De gewijzigde gebruiker.
   * @param {object} input De wijzigingen.
   * @param {string} tenantId Tenant van de gebruiker.
   * @returns {void}
   */
  function auditUserChange(req, user, input, tenantId) {
    audit(req, 'gebruiker_gewijzigd', { userId: user.id, username: user.username, fields: Object.keys(input),
      ...(input.role !== undefined ? { role: input.role } : {}), ...(input.disabled !== undefined ? { disabled: Boolean(input.disabled) } : {}),
      ...(input.platformAdmin !== undefined ? { hoofdbeheerder: Boolean(input.platformAdmin) } : {}),
      ...(input.mustChangePassword !== undefined ? { wachtwoordWijzigen: input.mustChangePassword } : {}),
      ...(input.customerGroup !== undefined ? { klantgroep: input.customerGroup || 'particulier' } : {}),
      ...(input.wholesale !== undefined ? { groothandel: Boolean(input.wholesale) } : {}), ...(input.wholesaleDiscount !== undefined ? { groothandelskorting: input.wholesaleDiscount } : {}) }, undefined, tenantId);
  }

  // Gebruiker op alle toestellen uitloggen.
  app.post('/api/admin/users/:id/logout', (req, res) => {
    const home = usersTenantOf(req);
    const target = store.getUser(req.params.id);
    if (!target || target.tenant_id !== home) return res.status(404).json({ error: 'not_found', message: 'Gebruiker niet gevonden.' });
    if (guardPlatformAdmin(req, res, target.id)) return;
    const revoked = store.revokeSessions(home, target.id);
    audit(req, 'sessies_ingetrokken', { userId: target.id, username: target.username, count: revoked }, undefined, home);
    res.json({ ok: true, revoked });
  });

  /**
   * Gebruiker definitief verwijderen. Niet jezelf (dan zit je zonder account),
   * en een hoofdbeheerder alleen door een andere hoofdbeheerder.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {string} tenantId Tenant van de gebruiker.
   * @param {string} userId Id van de gebruiker.
   * @param {object} [extra] Extra details voor het auditlog.
   * @returns {void}
   */
  function deleteUser(req, res, tenantId, userId, extra = {}) {
    if (req.user && (req.user.id === userId || req.user.impersonator?.id === userId)) {
      return res.status(409).json({ error: 'invalid_user', message: 'Je kunt je eigen account niet verwijderen.' });
    }
    const out = store.deleteAccount(tenantId, userId);
    if (out.error) return res.status(out.status || 400).json({ error: out.status === 404 ? 'not_found' : 'invalid_user', message: out.error });
    audit(req, 'gebruiker_verwijderd', { userId: out.user.id, username: out.user.username, role: out.user.role, ...extra,
      ...(out.user.platform_admin ? { hoofdbeheerder: true } : {}), overgedragen: out.moved }, undefined, tenantId);
    res.json({ ok: true, moved: out.moved });
  }

  app.delete('/api/admin/users/:id', (req, res) => {
    if (guardPlatformAdmin(req, res, req.params.id)) return;
    deleteUser(req, res, usersTenantOf(req), req.params.id);
  });

  // Plan definitief wissen, inclusief de inhoud van de historie (AVG).
  app.delete('/api/admin/plans/:id', (req, res) => {
    const out = store.purgePlan(req.tenantId, req.params.id);
    if (out) recognitions.removePlan(req.tenantId, req.params.id);
    if (!out) return res.status(404).json({ error: 'not_found', message: 'Plan niet gevonden.' });
    audit(req, 'plan_gewist', { planId: req.params.id, historyRows: out.history });
    res.json({ ok: true, ...out });
  });

  // ---------- Beheer: systeemupdate (zie platform/system-update.js en deploy/apps01/update.sh) ----------
  /**
   * Mag dit verzoek het systeem bijwerken? Alleen een eigen account (geen toegangscode, geen impersonatie) in de live
   * hoofdtenant, met beheerrechten; draaien er meer organisaties (multitenancy), dan alleen een hoofdbeheerder.
   * @param {object} req Het verzoek.
   * @returns {boolean} true als het mag.
   */
  const canUpdate = (req) => {
    const user = req.user !== undefined ? req.user : identify(req);
    if (!user || user.kind !== 'account' || user.impersonation || user.impersonator) return false;
    if (req.tenantId !== tenant.id || (user.home_tenant_id || user.tenant_id) !== tenant.id) return false;
    return Boolean(user.platform_admin) || (!multitenancyOn() && Roles.can(user, 'beheer'));
  };
  // Servertaken (afvinklijst voor wat op de Proxmox-host moet gebeuren; platform/host-tasks.js).
  const hostTasks = createHostTasks({ statusDir: env.UPDATE_STATUS_DIR || '', settings: settingsFor(tenant.id) });
  registerHostTaskRoutes(app, { hostTasks, audit, mainTenantId: tenant.id, canUpdate });
  // Hersteltest van de back-up (platform/restore-test.js; het hostscript deploy/apps01/restore-test.sh doet het werk).
  const restoreTest = createRestoreTest({ statusDir: env.UPDATE_STATUS_DIR || '', requestDir: env.UPDATE_REQUEST_DIR || '' });
  registerRestoreTestRoutes(app, { restoreTest, audit, mainTenantId: tenant.id, canUpdate });
  app.locals.restoreTest = restoreTest;
  // Proefomgeving van de nieuwe stack verversen (platform/proefomgeving.js; servertaak 025 en ops/servertaken/0003 doen het werk).
  const proefomgeving = createProefomgeving({ statusDir: env.UPDATE_STATUS_DIR || '', requestDir: env.UPDATE_REQUEST_DIR || '' });
  registerProefomgevingRoutes(app, { proefomgeving, audit, mainTenantId: tenant.id, canUpdate });
  const walArchive = createWalArchive({ statusDir: env.UPDATE_STATUS_DIR || '' });
  app.locals.systemUpdate = systemUpdate;
  app.locals.recordSystemUpdate = registerSystemUpdateRoutes(app, { systemUpdate, store, audit, mainTenantId: tenant.id, canUpdate }).recordFinished;

  // ---------- Beheer: bewaking en meldingen (platform/monitoring.js) ----------
  // Controles en incidenten; de controles zelf worden onderaan geregistreerd (ze hebben stores nodig die hier nog niet bestaan).
  const monitor = createMonitor({
    appLog, db: database, settingsFor: (id) => settingsFor(id), mainTenantId: tenant.id, mailerFor,
    listTenantIds: () => allEnvironmentIds(),
    /**
     * Link naar Beheer > Bewaking voor in een melding.
     * @param {string} tenantId De omgeving.
     * @returns {string} De link, of '' zonder ingesteld webadres.
     */
    publicUrl: (tenantId) => {
      const base = appBaseOf(settingsFor(tenantId)).replace(/\/+$/, '');
      return base ? `${base}/app/beheer/#bewaking` : '';
    },
  });
  app.locals.monitor = monitor;
  registerAppLogRoutes(app, { appLog, canPlatform: canUpdate, environmentIds: () => allEnvironmentIds() });
  registerGraphSetupRoutes(app, { setup: graphSetup, settingsFor: (id) => settingsFor(id), requireAdmin, audit });
  registerMonitoringRoutes(app, { monitor, settingsFor: (id) => settingsFor(id), audit, requireJson, canPlatform: canUpdate, mainTenantId: tenant.id, mailerFor });
  mailOutbox = createMailOutbox({ db: database, vault, mailerFor: rawMailerFor, settingsFor: (id) => settingsFor(id), monitor });
  /**
   * Nieuwe poging voor uitgaande mail die door een tijdelijke storing is blijven liggen (elke 5 minuten vanuit main).
   * @returns {Promise<{ sent: number, waiting: number, failed: number }>} Aantallen van deze ronde.
   */
  app.locals.mailOutboxRun = () => mailOutbox.runDue();

  // ---------- Beheer: back-ups ----------
  // Alleen versleutelde bestanden; downloaden is dus veilig voor een kopie
  // elders (zonder de hoofdsleutel onleesbaar). Een back-up bevat de hele
  // database (alle tenants), dus alleen voor hoofdbeheerders.
  app.use('/api/admin/backups', (req, res, next) => {
    const user = req.user;
    if (user.platform_admin) return next();
    res.status(403).json({ error: 'forbidden', message: 'Alleen voor hoofdbeheerders.' });
  });
  // Kopie van de back-ups naar Google Drive (platform/drive-backup.js): instelbaar en met overzicht in Beheer > Back-ups.
  const driveBackup = createDriveBackup({ settings, backupDir, listBackups: backups.listBackups, ...(googleFetch ? { fetchImpl: googleFetch } : {}) });
  app.locals.driveBackup = driveBackup;
  let backupRunning = null;
  /**
   * Maakt een versleutelde back-up (één tegelijk) en ruimt oude op.
   * @param {object|null} [req] Het verzoek (null = automatisch).
   * @returns {Promise<object>} De back-up (name, size).
   */
  async function runBackup(req = null) {
    if (!backupDir) throw Object.assign(new Error('Back-ups zijn niet ingesteld.'), { status: 501 });
    if (backupRunning) return backupRunning;
    backupRunning = (async () => {
      try {
        // In productie in een eigen proces, zodat het kopiëren van de hele database de verzoeken niet stilzet.
        const backup = backupInChild
          ? await backups.createBackupInChild({ dir: backupDir, env })
          : await backups.createBackup({ db: database, dir: backupDir, vault });
        backups.pruneBackups(backupDir, Math.max(1, settings.get('backupKeepDays')));
        if (req) audit(req, 'backup_gemaakt', { name: backup.name, size: backup.size }, undefined, tenant.id);
        else store.audit({ tenantId: tenant.id, action: 'backup_gemaakt', detail: { name: backup.name, size: backup.size, automatisch: true } });
        // Naar Google Drive op de achtergrond (een fout daar blokkeert de back-up nooit; de uitkomst staat in het overzicht).
        driveBackup.sync({ source: req ? 'handmatig' : 'automatisch' }).catch((error) => console.warn(`Google Drive: ${error.message}`));
        return backup;
      } finally {
        backupRunning = null;
      }
    })();
    return backupRunning;
  }

  app.get('/api/admin/backups', (req, res) => {
    res.json({ enabled: Boolean(backupDir), keepDays: settings.get('backupKeepDays'), keyFingerprint: vault.fingerprint(), items: backupDir ? backups.listBackups(backupDir) : [] });
  });

  app.post('/api/admin/backups', wrap(async (req, res) => {
    if (!backupDir) return res.status(501).json({ error: 'not_supported', message: 'Back-ups zijn niet ingesteld.' });
    res.status(201).json(await runBackup(req));
  }));

  // ----- Back-ups naar Google Drive (platform/drive-backup-routes.js; vóór /:name) -----
  registerDriveBackupRoutes(app, { driveBackup, settings, audit, requireJson, mainTenantId: tenant.id, confirmIdentity: createIdentityConfirm({ store, loginGuard, twoFactor, audit, auditAction: 'backup_beheer_wachtwoord_fout' }) });
  // ----- DPD (webshop/dpd.js): verzendlabels in de orderpick-app; instellingen in Beheer > Koppelingen -----
  const dpd = createDpd({ settingsFor, ...(dpdFetch ? { fetchImpl: dpdFetch } : {}) });
  registerDpdRoutes(app, { dpd, settings, audit, requireJson, mainTenantId: tenant.id });
  // Hersteltest van de Google Drive-back-up: draait in de app zelf (platform/drive-restore-test.js), los van de lokale test.
  const driveRestoreTest = createDriveRestoreTest({ settings, driveBackup, backupDir, vault, database });
  registerDriveRestoreTestRoutes(app, { driveRestoreTest, audit, mainTenantId: tenant.id, canUpdate });
  app.locals.driveRestoreTest = driveRestoreTest;
  // Archief (platform/archive.js): plannen, offertes, werkorders, facturen, bestellingen en klanten uit het zicht halen, terughalen en definitief verwijderen.
  const archive = createArchive(db, { customerRoleKeys: (tenantId) => store.roles.keysOfKind(tenantId, 'klant'), purgePlan: (tenantId, id) => store.purgePlan(tenantId, id) });
  registerArchiveRoutes(app, { archive, audit, confirmIdentity: createIdentityConfirm({ store, loginGuard, twoFactor, audit, auditAction: 'archief_wachtwoord_fout' }), runBackup: backupDir ? runBackup : null });
  app.locals.archive = archive;

  // Terugzetten uit een back-up (volledig of per record/veld): platform/backup-restore.js.
  registerBackupRestoreRoutes(app, { backupDir, driveSource: backupDir ? createDriveRestoreSource({ driveBackup, backupDir }) : null, vault, database, store, audit, runBackup, requireJson, loginGuard, twoFactor, lineDeps: () => ({ QuoteCore: require(path.join(FRONTEND_DIR, 'offertes', 'quote-core.js')), totalsOf: webOrdersModule.totalsOf, stockLinesOf: webOrdersModule.stockLinesOf, stock: stockStore }) });

  app.get('/api/admin/backups/:name', (req, res) => {
    const name = req.params.name;
    if (!backupDir || !backups.isBackupName(name) || !fs.existsSync(path.join(backupDir, name))) {
      return res.status(404).json({ error: 'not_found', message: 'Back-up niet gevonden.' });
    }
    audit(req, 'backup_gedownload', { name }, undefined, tenant.id);
    res.download(path.join(backupDir, name), name);
  });

  // Een back-up verwijderen vraagt het wachtwoord (en de tweestapscode) opnieuw, net als terugzetten; de nieuwste blijft altijd staan
  // en elke handmatige verwijdering komt in het auditlog en als waarschuwing in Bewaking (audit B-17).
  const confirmBackupAction = createIdentityConfirm({ store, loginGuard, twoFactor, audit, auditAction: 'backup_beheer_wachtwoord_fout' });
  const backupDeleteLimiter = createRateLimiter({ windowMs: 15 * 60 * 1000, max: 20, keyFn: (req) => `backup-delete:${req.user ? req.user.id : ''}` });
  app.delete('/api/admin/backups/:name', requireJson, backupDeleteLimiter, wrap(async (req, res) => {
    const name = req.params.name;
    if (!backupDir || !backups.isBackupName(name) || !fs.existsSync(path.join(backupDir, name))) {
      return res.status(404).json({ error: 'not_found', message: 'Back-up niet gevonden.' });
    }
    if (!(await confirmBackupAction(req, res))) return undefined;
    const newest = backups.listBackups(backupDir)[0];
    if (newest && newest.name === name) {
      return res.status(409).json({ error: 'newest_backup', message: 'De nieuwste back-up kan niet handmatig worden verwijderd. Maak eerst een nieuwe back-up; oude worden vanzelf opgeruimd.' });
    }
    fs.rmSync(path.join(backupDir, name), { force: true });
    if (app.locals.backupOpenCache) app.locals.backupOpenCache.drop(`${name}`);
    console.log(`Back-up ${name} verwijderd door ${req.user.display_name}`);
    audit(req, 'backup_verwijderd', { name }, undefined, tenant.id);
    return res.json({ ok: true });
  }));

  // Auditlog: beveiligingsgebeurtenissen.
  app.get('/api/admin/audit', async (req, res) => {
    const { limit, offset, action } = req.query;
    res.json(await store.listAuditAsync(req.tenantId, { limit, offset, action }));
  });

  registerSettingsRoutes(app, { tenant, auth, audit, requireJson, settingsFor, aiTenantOf, currentAnalyzer, moduleFlagsOf, ModuleTools });
  registerModuleRoutes(app, { moduleSwitches, requireJson, audit });

  registerAiUsageRoutes(app, { store, aiUsage, settingsFor, aiTenantOf });

  // Onzichtbare captcha: controleert of Google een geheime sleutel kent (met een nepToken, er wordt niets bewaard). Zonder `secret` in de
  // aanvraag geldt het opgeslagen geheim van deze omgeving. Begrensd, want elke aanroep gaat naar Google.
  const captchaCheckLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 20, keyFn: (req) => `captcha-check:${req.user?.id || clientKey(req)}` });
  app.post('/api/admin/captcha/check', requireJson, captchaCheckLimiter, wrap(async (req, res) => {
    const typed = typeof req.body?.secret === 'string' ? req.body.secret.trim() : '';
    const secret = typed || settingsFor(req.tenantId).get('captchaSecret');
    if (!secret || secret.length > 100) return res.json({ result: 'not_set' });
    res.json({ result: await captcha.checkSecret(secret) });
  }));

  // WAN-IP van de server, voor een Exchange Online-connector op IP-basis
  // (Instellingen > E-mail). Voor alle tenants gelijk; een uur onthouden.
  app.get('/api/admin/wan-ip', async (req, res) => {
    try {
      res.json(await wanIp.get({ refresh: req.query.refresh === '1' }));
    } catch (error) {
      withCause(res, error).status(502).json({ error: 'unavailable', message: 'Het WAN-IP kon niet worden bepaald. Controleer of de server naar buiten kan, of zet WAN_IP in de Docker-omgeving.' });
    }
  });

  // Adres bij postcode + huisnummer (PDOK Locatieserver), voor de adresvelden
  // in de hele app en in de webshop (zie hieronder). Per ingelogde gebruiker
  // of IP begrensd; de uitkomsten worden onthouden.
  const addressLookup = createAddressLookup(addressFetch ? { fetchImpl: addressFetch } : {});
  // Adressen die formulieren opsturen moeten precies kloppen met wat PDOK bij postcode + huisnummer geeft.
  const addressGuard = createAddressGuard(addressLookup);
  registerAddressRoute(app, '/api/address-lookup', addressLookup, requireUser, createRateLimiter({ windowMs: 60 * 1000, max: 60, keyFn: (req) => req.user?.id || clientKey(req) }));

  // Automatisch herkennen van een plan. De URL is (zonder toegangscode)
  // openbaar, dus elke aanroep kost tegoed: per IP begrensd plus een
  // dagelijks maximum voor de hele app (beide in Beheer > Instellingen).
  // Limieten en dagteller per tenant (omgeving).
  const analyzeLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: (req) => settingsFor(req.tenantId || tenant.id).get('aiHourlyPerIp'), keyFn: (req) => `${req.tenantId || tenant.id}|${clientKey(req)}` });
  const dailyCounts = new Map();
  /**
   * De datum van vandaag (UTC).
   * @returns {string} Datum als JJJJ-MM-DD.
   */
  const today = () => new Date().toISOString().slice(0, 10);
  /**
   * De teller van AI-herkenningen van vandaag. Hij hoort bij de omgeving die de AI-sleutel levert (aiTenantOf): een
   * testomgeving zonder eigen sleutel deelt de teller en de limiet van haar live-omgeving, zodat ze geen extra tegoed verbruikt.
   * @param {string} tenantId Id van de omgeving die het verzoek doet.
   * @returns {{ day: string, count: number }} De teller.
   */
  function dailyFor(tenantId) {
    const keyTenantId = aiTenantOf(tenantId);
    let counter = dailyCounts.get(keyTenantId);
    if (!counter || counter.day !== today()) {
      counter = { day: today(), count: 0 };
      dailyCounts.set(keyTenantId, counter);
    }
    return counter;
  }
  /**
   * Het dagmaximum voor AI-verzoeken: de instelling van de omgeving die de AI-sleutel levert (zie dailyFor).
   * @param {string} tenantId Id van de omgeving die het verzoek doet.
   * @returns {number} Het maximum per dag.
   */
  const dailyLimitOf = (tenantId) => settingsFor(aiTenantOf(tenantId)).get('aiDailyLimit');
  /**
   * Middleware: ingelogd, of gasten staan aan.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {Function} next Volgende stap.
   * @returns {void}
   */
  const requireAppAccess = (req, res, next) => {
    if (identify(req)) return next();
    // Een sessie die identify() afwijst (uitgeschakelde organisatie) is geen gast.
    if (guestsAllowed() && !auth.session(req)) return next();
    res.status(401).json({ error: 'not_logged_in', message: 'Log eerst in.' });
  };

  app.get('/api/plan/status', requireAppAccess, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const settings = settingsFor(req.tenantId);
    res.json({ available: Boolean(aiAvailable(req.tenantId)), remainingToday: Math.max(0, dailyLimitOf(req.tenantId) - dailyFor(req.tenantId).count) });
  });

  app.post('/api/plan/analyze', requireAppAccess, analyzeLimiter, async (req, res, next) => {
    res.setHeader('Cache-Control', 'no-store');
    const { image, width, height } = req.body || {};
    const match = /^data:(image\/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=]+)$/.exec(String(image || ''));
    const imageWidth = Number(width), imageHeight = Number(height);
    if (!match || !(imageWidth > 0 && imageHeight > 0 && imageWidth <= 8000 && imageHeight <= 8000)) {
      return res.status(400).json({ error: 'invalid_image', message: 'Ongeldige afbeelding.' });
    }
    const settings = settingsFor(req.tenantId);
    if (!settings.get('aiEnabled')) {
      return res.status(409).json({ error: 'disabled', message: 'Automatisch herkennen met AI staat uit (Beheer → Integraties → AI-herkenning). De lokale herkenning en tekenen werken wel.' });
    }
    const planAnalyzer = currentAnalyzer(req.tenantId);
    if (!planAnalyzer.available) {
      return res.status(409).json({ error: 'not_configured', message: 'Automatisch herkennen is niet ingesteld: een beheerder kan de API-sleutel invullen bij Beheer → Integraties → AI-herkenning.' });
    }
    // Dezelfde tekening (zelfde afbeelding, model en opdracht) geeft altijd
    // hetzelfde resultaat: de eerder bewaarde herkenning, zonder AI-kosten.
    // Met fresh: true herkent de AI opnieuw; die uitkomst geldt daarna.
    const hash = imageHash(match[1], match[2]);
    const aiModel = planAnalyzer.model || settingsFor(aiTenantOf(req.tenantId)).get('aiModel');
    if (req.body.fresh !== true) {
      const known = recognitions.findAi(req.tenantId, hash, aiModel, PROMPT_VERSION);
      if (known) return res.json({ ...known.result, recognition: { id: known.id, cached: true, learned: known.learned } });
    }
    const daily = dailyFor(req.tenantId);
    if (daily.count >= dailyLimitOf(req.tenantId)) {
      return res.status(429).json({ error: 'daily_limit', message: 'Het dagelijkse maximum voor automatisch herkennen is bereikt. Probeer het morgen opnieuw of teken het plan zelf.' });
    }
    daily.count += 1;
    const started = Date.now();
    /**
     * Elk verzoek dat de AI-dienst bereikt komt in het kostenoverzicht, ook
     * als het mislukt (een weigering of te lang antwoord kost ook tokens).
     * @param {object|null} user Wie het vroeg.
     * @param {{ model?: string, usage?: object, status?: string, detail?: object }} result Model, verbruik, status en details.
     * @returns {void}
     */
    const logUsage = (user, { model, usage, status = 'ok', detail = {} }) => {
      try {
        aiUsage.record({ tenantId: req.tenantId || tenant.id, userId: user ? user.id : null, feature: 'plan_analyse',
          model: model || planAnalyzer.model || settingsFor(aiTenantOf(req.tenantId)).get('aiModel'), status, usage: usage || {}, durationMs: Date.now() - started,
          eurCentsPerUsd: settingsFor(aiTenantOf(req.tenantId)).get('aiEurCentsPerUsd'), detail: { width: imageWidth, height: imageHeight, ...detail } });
      } catch (err) {
        console.warn(`AI-verbruik niet vastgelegd: ${err.message}`);
      }
    };
    try {
      const result = await planAnalyzer.analyze({ mediaType: match[1], data: match[2], width: imageWidth, height: imageHeight });
      console.log(`Plan geanalyseerd: ${result.areas.length} vlakken, schaal ${result.scale.method || '-'} (${result.scale.confidence || '-'})`);
      const user = identify(req) || (guestsAllowed() ? ensureUser(req, res) : null);
      logUsage(user, { model: result.model, usage: result.usage,
        detail: { areas: result.areas.length, elements: (result.elements || []).length, scale: result.scale.method || null } });
      if (res.headersSent) return;
      if (user) {
        store.record({ tenantId: req.tenantId, userId: user.id, action: 'analyse', title: 'Plan herkend',
          summary: { areas: result.areas.length, elements: (result.elements || []).length, scale: result.scale.method || null, confidence: result.scale.confidence || null }, ip: ipOf(req) });
      }
      // usage/model horen bij de kosten, niet bij de bewaarde herkenning
      const { usage, ...kept } = result;
      let recognition = null;
      try {
        recognition = { id: recognitions.saveAi({ tenantId: req.tenantId || tenant.id, userId: user ? user.id : null, hash, model: aiModel, version: PROMPT_VERSION, result: kept }), cached: false, learned: false };
      } catch (err) {
        console.warn(`Herkenning niet bewaard: ${err.message}`);
      }
      res.json({ ...result, recognition });
    } catch (err) {
      if (err instanceof AnalyzeError) {
        if (err.code !== 'not_configured') logUsage(identify(req), { model: err.model, usage: err.usage, status: err.code });
        console.warn(`Plananalyse mislukt: ${err.code} – ${err.message}`);
        return res.status(err.status).json({ error: err.code, message: err.message });
      }
      logUsage(identify(req), { status: 'error' });
      next(err);
    }
  });

  // Leren van herkende plannen (zie recognitions.js en localrecog.js). De
  // planner haalt de geleerde kleuren op voor de lokale herkenning, en stuurt
  // na een AI-herkenning of een goedkeuring alleen kleurtellingen (geen beeld).
  const learnLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 60, keyFn: (req) => `${req.tenantId || tenant.id}|${clientKey(req)}` });
  app.get('/api/plan/learned', requireAppAccess, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.json(recognitions.learned(req.tenantId || tenant.id));
  });
  app.post('/api/plan/learn', requireAppAccess, learnLimiter, (req, res) => {
    const samples = sanitizeSamples(req.body && req.body.samples);
    if (!samples) return res.status(400).json({ error: 'invalid_samples', message: 'Ongeldige gegevens.' });
    const tid = req.tenantId || tenant.id;
    const user = identify(req);
    if (req.body.recognitionId) {
      // alleen bij een AI-herkenning van deze omgeving die deze gebruiker liet doen, en maar één keer (B-18)
      if (!recognitions.addSamples(tid, req.body.recognitionId, samples, user ? user.id : null)) return res.status(404).json({ error: 'not_found', message: 'Herkenning niet gevonden.' });
      return res.json({ ok: true });
    }
    if (req.body.planId) {
      // een goedgekeurd plan: alleen wie plannen mag goedkeuren
      if (!user) return res.status(401).json({ error: 'not_logged_in', message: 'Log eerst in.' });
      if (!Roles.can(user, 'plannen.goedkeuren')) return res.status(403).json({ error: 'forbidden', message: 'Geen toegang.' });
      if (store.planReviewStatus(tid, req.body.planId) !== 'goedgekeurd') return res.status(404).json({ error: 'not_found', message: 'Geen goedgekeurd plan gevonden.' });
      recognitions.savePlanSamples({ tenantId: tid, userId: user.id, planId: String(req.body.planId), samples });
      return res.json({ ok: true });
    }
    res.status(400).json({ error: 'invalid_samples', message: 'Ongeldige gegevens.' });
  });

  // Meetcorpus (instelling planCorpus, standaard uit): bij een goedgekeurd plan bewaart de organisatie de tekening (versleuteld)
  // en het eindplan, zodat de lokale herkenning ermee gemeten en verbeterd kan worden (tools/recog-bench.js, tools/corpus-export.js).
  const corpusLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 20, keyFn: (req) => `${req.tenantId || tenant.id}|${clientKey(req)}` });
  app.post('/api/plan/corpus', requireAppAccess, corpusLimiter, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const tid = req.tenantId || tenant.id;
    if (!settingsFor(tid).get('planCorpus')) return res.status(409).json({ error: 'disabled', message: 'Het meetcorpus staat uit (Beheer → Koppelingen → AI-herkenning).' });
    const user = identify(req);
    if (!user) return res.status(401).json({ error: 'not_logged_in', message: 'Log eerst in.' });
    if (!Roles.can(user, 'plannen.goedkeuren')) return res.status(403).json({ error: 'forbidden', message: 'Geen toegang.' });
    const planId = String((req.body && req.body.planId) || '');
    if (!planId || store.planReviewStatus(tid, planId) !== 'goedgekeurd') return res.status(404).json({ error: 'not_found', message: 'Geen goedgekeurd plan gevonden.' });
    const bytes = fromBase64(req.body.image);
    const image = bytes && bytes.length <= 8 * 1024 * 1024 ? inspectImage(bytes) : null;
    if (!image || image.width > 8000 || image.height > 8000) return res.status(400).json({ error: 'invalid_image', message: 'Ongeldige afbeelding.' });
    const finalPlan = sanitizeFinalPlan(req.body.final, image.width, image.height);
    if (!finalPlan || !finalPlan.areas.length) return res.status(400).json({ error: 'invalid_plan', message: 'Ongeldig plan.' });
    recognitions.saveCorpus({ tenantId: tid, userId: user.id, planId, sealedImage: vault.sealBytes(image.body, `${tid}:plan-corpus:${planId}`), width: image.width, height: image.height, finalPlan });
    audit(req, 'plan_corpus_bewaard', { plan: planId }, user.id);
    res.json({ ok: true });
  });

  // Opslag van offertes, werkorders en webshop (ook gebruikt door de testdata).
  const quoteStore = createQuoteStore(database, { vault });
  const workOrderStore = createWorkOrderStore(database, {
    vault, staffRoles: (tid) => store.roles.keysWith(tid, 'uitvoerder'),
    // Waar de klanten van een omgeving wonen (de live-tenant en de eigen omgeving) en welke rollen klant zijn: voor het automatisch koppelen op naam.
    customerScopeOf: (tid) => { const home = homeOf(tid); return { tenantIds: home === tid ? [tid] : [home, tid], roleKeys: store.roles.keysOfKind(home, 'klant') }; },
  });
  const shopStore = createShopStore(database);
  const photoStore = createPhotoStore(database, { vault });
  // Uren en materiaalverbruik op werkorders; voorraadbeheer haakt in via workLogStore.hook().
  const workLogStore = createWorkLogStore(database);
  const dossierStore = createDossierStore(database, { photos: photoStore });
  const outsourcingStore = createOutsourcingStore(database, { workorders: workOrderStore });
  const newsStore = createNewsStore(database);
  const sprinklerStore = createSprinklerStore(database);
  const stockStore = createStockStore(database);
  const relatedStore = createRelatedStore(database);
  // Orderhistorie uit de oude WordPress-webshop voor Vaak samen besteld (alleen lezen uit WordPress); na elke ronde wordt Vaak samen besteld opnieuw berekend.
  const wpOrderHistory = createWpOrderHistory({
    db: database, settingsFor: (id) => settingsFor(id), fetchImpl: shopFetch, customers: store,
    afterImport: (tenantId) => asSystem(() => { if (ModuleTools.isOn(moduleFlagsOf(tenantId), 'gerelateerde-artikelen')) relatedStore.refreshTogether(tenantId); }),
  });
  const itemImageStore = createItemImageStore(database, { vault, fetchImpl: imageFetch });
  const itemDocumentStore = createItemDocumentStore(database, { vault });
  const orderDocumentStore = createOrderDocumentStore(database, { vault });
  const supplierStore = createSupplierStore(database);
  const codeGroupStore = createCodeGroupStore(database);
  const itemCategoryStore = createItemCategoryStore(database);
  const packagingStore = createPackagingStore(database);
  /**
   * Of de automatische bestelvoorstellen in een omgeving aan staan: de instelling `purchaseProposals.enabled` en de
   * module Artikelen (voorraad) moeten allebei aan staan. Of de organisatie zelf actief is, controleert de uurlijkse
   * taak (`purchaseProposalsAll`); een uitgeschakelde organisatie kan niet inloggen.
   * @param {string} tenantId Id van de omgeving.
   * @returns {boolean} true als er voorstellen gemaakt mogen worden.
   */
  const proposalsEnabled = (tenantId) => {
    try {
      return settingsFor(tenantId).get('purchaseProposals').enabled !== false && ModuleTools.isOn(moduleFlagsOf(tenantId), 'voorraad');
    } catch (error) {
      console.warn(`Instelling bestelvoorstellen niet te lezen: ${error.message}`);
      return false;
    }
  };
  const stockCounts = createStockCounts(database, { stock: stockStore });
  const purchaseOrderStore = createPurchaseOrderStore(database, { stock: stockStore, suppliers: supplierStore, freight: () => freightStore, backorders: (tenantId) => webOrders.backorderDemand(tenantId) });
  // Prijs en voorraad in twee richtingen met de webshop (shop-sync.js); na een
  // wijziging gaan de gewijzigde artikelen enkele seconden later mee.
  const shopSync = createShopSync({ db: database, shop: shopStore, stock: stockStore, settingsFor: (id) => settingsFor(id), fetchImpl: shopFetch });
  stockStore.onDirty((tid) => shopSync.schedule(tid));
  const debtorStore = createDebtorStore(database);
  const invoiceStore = createInvoiceStore(database, { stock: stockStore, debtors: debtorStore });
  /**
   * De kleuren van het thema van een omgeving, voor de PDF-documenten (factuur, pakbon).
   * @param {string} id Id van de omgeving.
   * @returns {{ navy: string, green: string, greenSoft: string, teal: string }} De kleuren.
   */
  const documentColorsOf = (id) => {
    const cssVars = Theme.vars(themeFor(id));
    return { navy: cssVars['--at-navy'], green: cssVars['--at-green'], greenSoft: cssVars['--at-green-soft'], teal: cssVars['--at-teal'] };
  };
  // Facturen per e-mail met PDF (invoice-mail.js) en webshopbestellingen als factuur (shop-orders.js).
  const invoiceSender = createInvoiceSender({
    invoices: invoiceStore, settingsFor: (id) => settingsFor(id), mailerFor, mailBody,
    colorsOf: documentColorsOf,
    // De betaallink in de mail (invoice-payments.js); de betaalfuncties worden verderop gemaakt, de aanroep komt pas later.
    payLinkOf: (tenantId, invoice) => invoicePayments.linkFor(tenantId, invoice),
  });
  // Aanbetalingsfactuur bij akkoord op een offerte met aanbetaling (deposit-invoices.js).
  const depositInvoices = createDepositInvoices({
    invoices: invoiceStore, sender: invoiceSender, settingsFor: (id) => settingsFor(id),
    enabled: (tenantId) => ModuleTools.isOn(moduleFlagsOf(tenantId), 'aanbetaling-automatisch'),
    audit: (entry) => store.audit(entry),
  });
  const paymentReminderStore = createPaymentReminderStore(database);
  const shopOrders = createShopOrders({
    db: database, invoices: invoiceStore, debtors: debtorStore, stock: stockStore, sender: invoiceSender,
    settingsFor: (id) => settingsFor(id), fetchImpl: shopFetch,
  });
  // Definitieve facturen als verkoopfactuur naar Visma eAccounting (visma.js).
  const vismaLog = createVismaLog(database);
  const visma = createVisma({
    db: database, settingsFor: (id) => settingsFor(id), vismaLog,
    debtors: debtorStore, invoices: invoiceStore, ...(vismaFetch ? { fetchImpl: vismaFetch } : {}),
  });
  invoiceStore.onFinalized((tid) => { if (ModuleTools.isOn(moduleFlagsOf(tid), 'visma')) visma.schedule(tid); });
  // Materiaalverbruik op de werkorder boekt de voorraad af, in dezelfde
  // transactie als de verbruiksregel (zie stock.syncUsage).
  workLogStore.hook((tid, row, user) => stockStore.syncUsage(tid, {
    usageId: row.id, workOrderId: row.work_order_id, code: row.code, qty: row.deleted ? 0 : row.qty, user,
  }, { nested: true }));
  const serviceRequestStore = createServiceRequestStore(database, { vault, workorders: workOrderStore, photos: photoStore });
  /**
   * Klant (of gast): ziet alleen berichten voor iedereen.
   * @param {object} req Het verzoek.
   * @param {object|null} user De gebruiker.
   * @returns {boolean} true voor een klant of gast.
   */
  const isCustomer = (req, user) => !user || user.kind === 'gast' || (!user.platform_admin && store.roles.get(req.tenantId || user.tenant_id, user.role)?.kind === 'klant');

  /**
   * Openbare links (offerte, afspraak): zonder inlog, dus de tenant volgt uit
   * de offerte of werkorder, en een uitgeschakelde tenant geeft niets prijs.
   * @param {string} id Id van de omgeving.
   * @returns {boolean} true als de omgeving en haar live-tenant aan staan.
   */
  const tenantActive = (id) => {
    const tenantRow = store.getTenant(id);
    const live = tenantRow && tenantRow.parent_id ? store.getTenant(tenantRow.parent_id) : tenantRow;
    return Boolean(tenantRow && !tenantRow.disabled && live && !live.disabled && inScope(tenantRow));
  };
  let shopFamily = { ids: [], until: 0 };
  /**
   * De omgevingen van de hoofdtenant voor de webshop, 30 s onthouden: een warme shop-pagina kost geen enkele query.
   * @returns {string[]} Id's van de hoofdtenant en zijn testomgevingen.
   */
  const shopFamilyIds = () => {
    if (shopFamily.until <= Date.now()) shopFamily = { ids: store.familyIds(tenant.id), until: Date.now() + 30000 };
    return shopFamily.ids;
  };
  /**
   * Beperkt de rest van een openbaar verzoek (zonder inlog) tot de organisatie van de gevonden offerte, afspraak of
   * tekening, zodat de database-afscherming (RLS) ook daar geldt (B-12 uit de audit van 1.33.0).
   * @param {string} tenantId Id van de omgeving van de gevonden rij.
   * @returns {void}
   */
  const scopeToTenant = (tenantId) => limitTo(store.familyIds(tenantId));
  const publicLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 300, keyFn: clientKey });

  // ---------- Tekening indienen zonder inloggen, plan ter controle, goedkeuren.
  registerDrawingRoutes(app, {
    store, identify, requireUser, requirePlans, requireRight, requireJson, audit, remoteIp, tenantActive, scopeToTenant, publicLimiter, planLimiter, mailerFor,
    settingsFor: (id) => settingsFor(id), canApprove: (user) => Roles.can(user, 'plannen.goedkeuren'), captcha, captchaGate,
    /**
     * Catalogus voor de planner zonder account; bestellen (winkelwagen) alleen bij de hoofdtenant met een open webshop en bestellen aan.
     * @param {string} tenantId Organisatie waarvan de catalogus gevraagd wordt.
     * @returns {object} Artikelen, assortiment en of bestellen mag.
     */
    plannerCatalogOf: (tenantId) => {
      const mainSettings = settingsFor(tenant.id);
      const ordering = tenantId === tenant.id && Boolean(mainSettings.get('storefront')) && mainSettings.get('shopOrdering') === true;
      return { ...shopRoutes.publicCatalogOf(tenantId, settingsFor(tenantId)), ordering };
    },
    /**
     * Concept-offerte bij een ingediende tekening (alleen met de module Offertes aan); materiaal en arbeid uit het plan, eigenaar is het gastaccount van de indiener.
     * @param {string} tenantId Organisatie van de tekening.
     * @param {{plan: object, planData: object, customer: object}} details Het ingediende plan, de plangegevens en de contactgegevens.
     * @returns {Promise<{id: string, number: string}|null>} De offerte, of null als er geen kwam.
     */
    createLeadQuote: async (tenantId, { plan, planData, customer }) => {
      if (!ModuleTools.isOn(moduleFlagsOf(tenantId), 'offertes')) return null;
      const profile = settingsFor(tenantId).get('quoteProfile');
      if (!planWithinLimits(planData)) return null;
      const converted = await runPlanTask('quoteLinesFromPlan', [{ ...planData, background: undefined }, planTenantData(tenantId), profile], 'lead');
      if (converted.problems || !(converted.lines || []).length) return null;
      const date = new Date().toISOString().slice(0, 10);
      const note = [`Lead via de planner zonder account (plan ${plan.reference}). Controleer regels en aantallen, vul het adres aan en verstuur de offerte zelf.`, ...(converted.warnings || [])].join('\n');
      const quote = quoteStore.create({ id: plan.ownerId, tenant_id: tenantId }, {
        title: plan.title || 'Beregening', intro: profile.intro || '', terms: profile.terms || '', customer: { name: customer.name, email: customer.email, phone: customer.phone, address: customer.address || '' },
        lines: converted.lines, date, validUntil: QuoteCore.addDays(date, profile.validDays || 30), internalNote: note,
      }, { status: 'concept', prefix: profile.numberPrefix, customerId: null });
      return { id: quote.id, number: quote.number };
    },
  });

  // ---------- Offertes (module Offertes, zie quotes.js) ----------
  // ---------- Klanten (module Klanten, zie customers.js) ----------
  registerCustomerRoutes(app, {
    store, customers: createCustomerStore(database), requireRight, requireJson, audit, addressGuard,
    // Bulkacties vanuit het klantenoverzicht (archiveren, terughalen, verwijderen) gebruiken het archief; verwijderen vraagt het wachtwoord opnieuw.
    archive,
    confirmIdentity: createIdentityConfirm({ store, loginGuard, twoFactor, audit, auditAction: 'klanten_wachtwoord_fout' }),
    // VIES wordt hieronder gemaakt; de verwijzing wordt pas bij een verzoek gebruikt.
    checkVat: (req, vatNumber) => {
      const requester = normalizeVatNumber(settingsFor(req.tenantId || tenant.id).get('quoteProfile').vatNumber);
      return vies.check(vatNumber, validVatNumber(requester) ? requester : '');
    },
    vatChecks: { lookup: (...args) => vatChecks.lookup(...args), record: (...args) => vatChecks.record(...args) },
    can: (user, right) => Roles.can(user, right),
    // De standaard betaaltermijn (factuurinstellingen) voor klanten zonder eigen termijn.
    defaultPaymentDays: (req) => InvoiceCore.sanitizeSettings(settingsFor(req.tenantId || tenant.id).get('invoicing')).paymentDays,
    // Klanten horen bij de live-tenant; in een testomgeving komen de testklanten daarvan erbij (zoals customersOf).
    tenantsOf: (req) => {
      const tenantId = req.tenantId || tenant.id;
      const home = homeOf(tenantId);
      return home === tenantId ? [tenantId] : [home, tenantId];
    },
    // De uitnodiging gebruikt de wachtwoordlink van de webshop; shopAccounts wordt pas hieronder gemaakt.
    inviteReady: (customer) => shopAccounts.inviteProblem(customer),
    invite: (customer) => shopAccounts.invite(customer),
  });
  registerPersonDataRoutes(app, {
    store, personData: createPersonData(database, store), requireRight, requireJson, audit, twoFactor,
    tenantsOf: (req) => {
      const tenantId = req.tenantId || tenant.id;
      const home = homeOf(tenantId);
      return home === tenantId ? [tenantId] : [home, tenantId];
    },
    organizationName: (req) => String(settingsFor(req.tenantId || tenant.id).get('quoteProfile').companyName || 'AquaTech'),
  });

  // Globaal zoeken (platform/global-search.js): klanten, offertes, werkorders, facturen en artikelen in één zoekveld.
  const globalSearch = createGlobalSearch(database, {
    // Een uitgezette module (Modules aan/uit) wordt niet doorzocht.
    moduleOn: (tenantId, moduleId) => ModuleTools.isOn(moduleFlagsOf(tenantId), moduleId),
    // Klanten horen bij de live-tenant; in een testomgeving komen de testklanten daarvan erbij (zoals tenantsOf hierboven).
    searchCustomers: (user, text, limit) => {
      const home = homeOf(user.tenant_id);
      return store.listCustomerPage(home === user.tenant_id ? [home] : [home, user.tenant_id], { search: text, limit }).items;
    },
  });
  registerSearchRoutes(app, {
    search: globalSearch.search, identify,
    limiter: createRateLimiter({ windowMs: 60 * 1000, max: 120, keyFn: (req) => `zoeken:${req.user?.id || clientKey(req)}` }),
  });

  // De btw-controle bij VIES: gedeeld door de offertes (btw verleggen) en de webshop.
  const vies = createVies(viesFetch ? { fetchImpl: viesFetch } : {});
  // De uitslag van die controle bij klanten en leveranciers (TAK-0024).
  const vatChecks = createVatChecks({ db: database, vies, requesterOf: (tenantId) => (settingsFor(tenantId).get('quoteProfile') || {}).vatNumber || '' });

  /**
   * Wat er al aan een geaccordeerde offerte hangt: een werkorder en/of een geldige aanbetalingsfactuur (FU-07, FU-08, FU-10).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} quoteId Id van de offerte.
   * @returns {{ workOrder: boolean, deposit: boolean }} Of er een niet-verwijderde werkorder is en of er een niet-gecrediteerde aanbetalingsfactuur is.
   */
  const followUpsOf = (tenantId, quoteId) => ({
    workOrder: Boolean(database.prepare('SELECT 1 AS found FROM work_orders WHERE tenant_id = ? AND quote_id = ? AND deleted_at IS NULL LIMIT 1').get(tenantId, String(quoteId))),
    deposit: invoiceStore.depositsOf(tenantId, quoteId).length > 0,
  });
  /**
   * Zet bij een geaccordeerde offerte automatisch een werkorder klaar (status open = In te plannen) en reserveert het materiaal.
   * Doet niets als de organisatie het uit heeft staan, of als er al een werkorder van de offerte is.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} quoteId Id van de geaccordeerde offerte.
   * @returns {void}
   */
  const createWorkOrderOnAccept = (tenantId, quoteId) => {
    if (!ModuleTools.isOn(moduleFlagsOf(tenantId), 'werkorder-automatisch')) return;
    const created = workOrderStore.createForAcceptedQuote(tenantId, quoteId);
    if (!created) return;
    store.audit({ tenantId, userId: created.owner.id, action: 'werkorder_automatisch_aangemaakt', detail: { workOrderId: created.workOrder.id, number: created.workOrder.number, quoteId } });
    try {
      stockStore.onWorkOrderChange(tenantId, created.workOrder.id, created.owner);
    } catch (error) {
      // De werkorder staat er al; de reservering komt bij de eerstvolgende wijziging van de werkorder alsnog.
      console.warn(`Reservering voor automatische werkorder ${created.workOrder.id} (offerte ${quoteId}) mislukt: ${error.message}`);
    }
  };
  registerQuoteRoutes(app, {
    followUpsOf,
    // Na een akkoord: de werkorder klaarzetten en, bij een offerte met aanbetaling, de aanbetalingsfactuur versturen.
    onAccepted: (tenantId, quoteId) => {
      // Elke stap op zichzelf: faalt de werkorder, dan komt de aanbetalingsfactuur toch (TE-10).
      try {
        createWorkOrderOnAccept(tenantId, quoteId);
      } catch (error) {
        console.warn(`Werkorder bij akkoord op offerte ${quoteId} niet klaargezet: ${error.message}`);
      }
      depositInvoices.onAccepted(tenantId, quoteId);
    },
    quotes: quoteStore, vies, identify, requireUser, requireAdmin, requireRight, requireJson, audit,
    // Een offerte uit een plan alleen als dat plan is goedgekeurd.
    planReviewOf: (tenantId, planId) => store.planReviewStatus(tenantId, planId),
    tenantOf: (req) => req.tenantId || tenant.id, settingsOf: (req) => settingsFor(req.tenantId || tenant.id),
    settingsForTenant: (id) => settingsFor(id), remoteIp, mailerFor, tenantActive, scopeToTenant, publicLimiter, addressGuard,
    themeOf: (id) => Theme.vars(themeFor(id)),
    // Klantaccounts horen bij de live-tenant (ook als er in test gewerkt
    // wordt); in een testomgeving komen de testklanten daarvan erbij.
    customersOf: (req) => {
      const tid = req.tenantId || tenant.id;
      const home = homeOf(tid);
      return store.listCustomers(home === tid ? [tid] : [home, tid]);
    },
    /**
     * Zoekt klanten voor de klantkeuze in de offerte (tot 20, alleen actieve klanten), met de gegevens die de offerte invult.
     * Een zoekopdracht in plaats van de hele lijst, want die is bij honderden klanten te groot.
     * @param {object} req Het verzoek (bepaalt de organisatie).
     * @param {string} search De zoektekst.
     * @returns {Promise<object[]>} De klanten met id, gebruikersnaam, naam, bedrijf, e-mail, telefoon en adres.
     */
    searchCustomers: async (req, search) => {
      const tid = req.tenantId || tenant.id;
      const home = homeOf(tid);
      return (await store.listCustomerPageAsync(home === tid ? [tid] : [home, tid], { search, limit: 20, activeOnly: true })).items
        .map((customer) => ({ id: customer.id, username: customer.username, displayName: customer.displayName, companyName: customer.companyName,
          email: customer.email, phone: customer.phone, address: customer.address, vatNumber: customer.vatNumber, paymentDays: customer.paymentDays, documentLanguage: customer.documentLanguage }));
    },
  });

  // ---------- Werkorders (module Werkorders, zie workorders.js) ----------
  const workOrderRoutes = registerWorkOrderRoutes(app, {
    workorders: workOrderStore, requireRight, requireAdmin, requireJson, audit, addressGuard,
    settingsOf: (req) => settingsFor(req.tenantId || tenant.id), settingsForTenant: (id) => settingsFor(id),
    remoteIp, mailerFor, tenantActive, scopeToTenant, publicLimiter,
    themeOf: (id) => Theme.vars(themeFor(id)),
    photoCounts: (tid, ids) => photoStore.counts(tid, ids),
    loggedOf: (tid, ids) => workLogStore.counts(tid, ids),
    invoiceCountOf: (tid, workOrderId) => invoiceStore.list(tid, { workOrderId, archive: 'toon' }).length,
    outsourcingOf: (tid) => outsourcingStore.marks(tid),
    can: (user, right) => Roles.can(user, right),
    // Klantrecords voor de klantkeuze en de controle op een gekozen klant (zoals bij de offerte).
    searchCustomers: async (req, search) => {
      const tid = req.tenantId || tenant.id;
      const home = homeOf(tid);
      return (await store.listCustomerPageAsync(home === tid ? [tid] : [home, tid], { search, limit: 20, activeOnly: true })).items
        .map((customer) => ({ id: customer.id, username: customer.username, displayName: customer.displayName, companyName: customer.companyName, email: customer.email, phone: customer.phone, address: customer.address }));
    },
    customerOf: (req, id) => {
      const tid = req.tenantId || tenant.id;
      const home = homeOf(tid);
      return store.getCustomer(home === tid ? [tid] : [home, tid], id);
    },
    // Voorraad: reserveren na elke wijziging, afboeken bij Gereed (zie stock.js).
    onChange: (tid, id, user) => stockStore.onWorkOrderChange(tid, id, user),
    // Bij Gereed een conceptfactuur klaarzetten (instelling Facturen > Instellingen); invoiceRoutes bestaat pas na het registreren van de facturen.
    onDone: (req, id) => invoiceRoutes.draftOnDone(req, id),
    // Medewerkers horen bij de live-tenant; in een testomgeving komen de
    // testaccounts daarvan erbij (net als bij de klantaccounts hierboven).
    staffTenantsOf: (req) => {
      const tid = req.tenantId || tenant.id;
      return [homeOf(tid), tid];
    },
  });

  // ---------- Voorraadbeheer: reserveren en afboeken op werkorders (zie stock.js) ----------
  // Een artikel heeft een categorie (TAK-0005): nieuw en bij elke wijziging verplicht. Noodschakelaar: omgeving ITEM_CATEGORY_REQUIRED=0.
  const itemCategoryRequired = env.ITEM_CATEGORY_REQUIRED !== '0' && process.env.ITEM_CATEGORY_REQUIRED !== '0';
  registerStockRoutes(app, { stock: stockStore, priceFor: (tenantId, item) => priceFactorStore.priceFor(tenantId, item), itemCategories: itemCategoryStore, categoryRequired: itemCategoryRequired, codeGroups: codeGroupStore, suppliers: supplierStore, purchaseOrders: purchaseOrderStore, pruneImages: (tid) => itemImageStore.prune(tid), treeOf: (tid) => shopContentStore.publicContent(tid).tree, requireRight, requireAnyRight, requireJson, audit, shopProductsOf: (tid) => shopStore.products(tid),
    syncShop: (tid, user, options = {}) => shopSync.run(tid, { full: true, user, ...options }),
    backorders: (tenantId) => webOrders.backorderDemandAsync(tenantId),
    rematchWpOrders: (tenantId) => wpOrderHistory.rematch(tenantId),
    publishToShop: (tid, itemId) => shopSync.publish(tid, itemId),
    shopMatchOf: (tid) => shopSync.matcher(shopStore.products(tid), (settingsFor(tid).get('shopSource') || {}).mapping),
    shopCanPublish: (tid) => shopSync.canPublish(tid),
    shopExclusive: (tid, work) => shopSync.exclusive(tid, work),
    publishMergedLocked: (tid, parentId, productIds) => shopSync.publishMergedNow(tid, parentId, productIds),
    shopMirrorOn: (tid) => { const source = settingsFor(tid).get('shopSource'); return Boolean(source && source.url && source.mirror === true); },
    importLimiter: createRateLimiter({ windowMs: 60 * 60 * 1000, max: 20, keyFn: (req) => req.tenantId || tenant.id }) });
  // ---------- AI-koppeling: Claude of ChatGPT maakt een concept-offerte (zie mcp/) ----------
  const oauthGrants = createOAuthGrants(database);
  /**
   * De omgevingen van de organisatie van een gebruiker (live-tenant en testomgevingen).
   * @param {object} user De gebruiker.
   * @returns {string[]} De id's.
   */
  const familyOfUser = (user) => store.familyIds(user.home_tenant_id || user.tenant_id);
  /**
   * Of de AI-koppeling in een omgeving aan staat (Beheer > Instellingen > AI-koppeling).
   * @param {string} tenantId De omgeving.
   * @returns {boolean} true als hij aan staat.
   */
  const connectorOn = (tenantId) => settingsFor(tenantId).get('aiConnector') === true;
  /**
   * De gebruiker van een toestemming van de AI-koppeling, zoals hij nu werkt in de omgeving van die toestemming. Null als
   * het account niet meer mag (uitgeschakeld, ander wachtwoord, nieuw wachtwoord verplicht, organisatie of omgeving uit,
   * omgeving niet meer bereikbaar, koppeling uitgezet).
   * @param {object} grant De toestemming (oauth-grants.js).
   * @returns {object|null} De gebruiker met tenant_id = omgeving van de toestemming en de rechten van zijn rol, of null.
   */
  function userForGrant(grant) {
    const account = store.getUser(grant.userId);
    if (!account || account.disabled || account.kind !== 'account' || account.must_change_password || !account.password_hash) return null;
    if (needsTotpSetup(account)) return null;
    if (!auth.safeEqual(grant.fingerprint, fingerprintOf(account.password_hash))) return null;
    if (!organizationActive(account.tenant_id)) return null;
    const environment = store.getTenant(grant.tenantId);
    if (!environment || environment.disabled || !inScope(environment)) return null;
    const home = { ...account, home_tenant_id: account.tenant_id };
    if (grant.tenantId !== account.tenant_id && !accessibleFor(home).some((accessible) => accessible.id === grant.tenantId)) return null;
    if (!connectorOn(grant.tenantId)) return null;
    const user = withRights({ ...home, tenant_id: grant.tenantId, role: account.platform_admin && grant.tenantId !== account.tenant_id ? 'beheerder' : account.role });
    // Alleen intern: een klant (ook als de rol later van het soort klant is geworden) kan de AI-koppeling nooit gebruiken.
    if (isCustomer({ tenantId: grant.tenantId }, user)) return null;
    return user;
  }
  const oauth = registerOAuthRoutes(app, {
    grants: oauthGrants, signValue: auth.signValue, identify, connectorOn, userForGrant, familyOf: familyOfUser, audit,
    isCustomer: (req, user) => isCustomer(req, user),
    /**
     * Het openbare adres van de app uit Beheer > Instellingen (hoofdtenant; terugval het webadres van de webshop), alleen de
     * origin; leeg = de Host-kop van het verzoek.
     * @returns {string} Het adres, of een lege tekst.
     */
    publicOrigin: () => {
      const publicUrl = appBaseOf(settingsFor(tenant.id));
      return publicUrl ? new URL(publicUrl).origin : '';
    },
    can: (user, right) => Roles.can(user, right),
    accountOf: (userId) => store.getUser(userId),
    fingerprintOf,
    environmentName: (tenantId) => {
      const environmentRow = store.getTenant(tenantId);
      if (!environmentRow) return '';
      return environmentRow.environment === 'test' ? `${environmentRow.name} (testomgeving)` : environmentRow.name;
    },
    themeCss: (tenantId) => Theme.css(themeFor(tenantId || tenant.id)),
    /**
     * Niet ingelogd op het toestemmingsscherm: de gewone inlogpagina op hetzelfde adres (na inloggen herlaadt die).
     * @param {object} req Het verzoek.
     * @param {object} res Het antwoord.
     * @returns {void}
     */
    sendLogin: (req, res) => {
      res.status(401);
      res.setHeader('Cache-Control', 'no-store');
      sendAuthPage(res, needsSetup() ? SETUP_PAGE : LOGIN_PAGE);
    },
  });
  let shopRoutes = null;
  /**
   * Assortiment, prijzen en eigen sproeiers van de omgeving, voor het bouwen en samenvatten van plannen.
   * @param {string} tenantId De omgeving.
   * @returns {{ catalog: object, library: object|null }} De gegevens voor plan-builder.
   */
  const planTenantData = (tenantId) => ({ catalog: shopRoutes.catalogOf(tenantId, settingsFor(tenantId)), library: sprinklerStore.get(tenantId).own });
  const mcpLookups = createMcpLookups(database);
  const mcpDownloads = createDownloadStore();
  registerDownloadRoute(app, { downloads: mcpDownloads, requireUser, audit });
  const mcpCustomers = createCustomerStore(database);
  registerMcpRoutes(app, {
    requireRight, grants: oauthGrants, userForGrant, connectorOn, familyOf: familyOfUser, originOf: oauth.originOf, resourceOf: oauth.resourceOf, version,
    tools: createMcpTools({
      can: (user, right) => Roles.can(user, right),
      /**
       * Zoekt actieve klanten van de organisatie (zoals de klantkeuze in de offerte).
       * @param {object} req Het verzoek.
       * @param {string} search De zoektekst.
       * @returns {object[]} De klanten.
       */
      searchCustomers: (req, search) => {
        const home = homeOf(req.tenantId);
        return store.listCustomerPage(home === req.tenantId ? [req.tenantId] : [home, req.tenantId], { search, limit: 20, activeOnly: true }).items;
      },
      /**
       * Eén klant van de organisatie.
       * @param {object} req Het verzoek.
       * @param {string} id Id van de klant.
       * @returns {object|null} De klant.
       */
      getCustomer: (req, id) => {
        const home = homeOf(req.tenantId);
        return store.getCustomer(home === req.tenantId ? [req.tenantId] : [home, req.tenantId], id);
      },
      /**
       * Maakt een particuliere klant zonder inlog in de actieve omgeving (zoals Klanten > Nieuwe klant).
       * @param {object} req Het verzoek.
       * @param {{ displayName: string, email?: string, phone?: string, address?: string }} input De gegevens (adres al bij PDOK gecontroleerd).
       * @returns {{ customer: object }|{ error: string }} De klant of de fout.
       */
      createCustomer: (req, input) => {
        const contact = sanitizeContact({ email: input.email ?? '', phone: input.phone ?? '', address: input.address ?? '' });
        if (contact.error) return { error: contact.error };
        const out = store.createCustomer(req.tenantId, { displayName: input.displayName, ...contact.contact, business: null });
        if (out.error) return { error: out.error };
        audit(req, 'klant_aangemaakt', { userId: out.user.id, zakelijk: false, uitgenodigd: false, via: 'ai-koppeling' });
        return { customer: store.getCustomer([req.tenantId], out.user.id) };
      },
      lookupAddress: (input) => addressLookup.lookup(input),
      verifyAddress: (text) => addressGuard.verify(text),
      articleChoices: (tenantId) => stockStore.articleChoices(tenantId),
      quoteProfile: (req) => settingsFor(req.tenantId).get('quoteProfile'),
      /**
       * Maakt de offerte als concept (status vast op concept, nummer zoals in de app).
       * @param {object} req Het verzoek.
       * @param {object} data De inhoud.
       * @param {string|null} customerId Het klantaccount.
       * @returns {object} De offerte.
       */
      createDraft: (req, data, customerId) => {
        const profile = settingsFor(req.tenantId).get('quoteProfile');
        const date = new Date().toISOString().slice(0, 10);
        return quoteStore.create(req.user, { ...data, date, validUntil: QuoteCore.addDays(date, profile.validDays || 30) }, { status: 'concept', prefix: profile.numberPrefix, customerId });
      },
      quoteUrl: (req, id) => `${oauth.originOf(req)}/app/offertes/?id=${encodeURIComponent(id)}`,
      appUrl: (req, page) => `${oauth.originOf(req)}/app/${page}`,
      /**
       * De uren en het materiaal over een periode (zoals de urenstaat in de app).
       * @param {object} req Het verzoek.
       * @param {{ from: string, to: string, userId: string|null, limit?: number }} range Periode, eventueel één medewerker en hoogstens zoveel regels per soort.
       * @returns {{ hours: object[], materials: object[], totals: object }} De regels en de totalen over de hele periode.
       */
      periodLog: (req, range) => ({ ...workLogStore.period(req.tenantId, range), totals: workLogStore.periodTotals(req.tenantId, range) }),
      openInvoiceRows: (req, limit) => mcpLookups.openInvoiceRows(req.tenantId, limit),
      buildPlan: (req, input) => runPlanTask('buildPlan', [input, planTenantData(req.tenantId)]),
      /**
       * Bewaart een plan als concept van de gebruiker (nieuw, of een eigen bestaand plan bijwerken).
       * @param {object} req Het verzoek.
       * @param {string|null} planId Id van het plan, of leeg voor een nieuw plan.
       * @param {object} data Het plan.
       * @returns {object|null} Het bewaarde plan, of null als het niet bestaat of niet van de gebruiker is.
       */
      savePlan: (req, planId, data) => store.savePlan({ ...req.user, tenant_id: req.tenantId }, planId, data, ipOf(req)),
      planLines: (req, planData, profile) => runPlanTask('quoteLinesFromPlan', [{ ...planData, background: undefined }, planTenantData(req.tenantId), profile]),
      getPlan: (req, planId) => store.getPlan({ ...req.user, tenant_id: req.tenantId }, planId),
      summarizePlan: (req, data) => runPlanTask('summarizePlan', [{ ...data, background: undefined }, planTenantData(req.tenantId)]),
      /**
       * Zet een Excel-rapport klaar voor download door deze gebruiker (15 minuten, alleen ingelogd).
       * @param {object} req Het verzoek.
       * @param {string} fileName De bestandsnaam.
       * @param {Buffer} buffer Het .xlsx-bestand.
       * @returns {{ url: string, fileName: string, expiresAt: number }|{ error: string }} De link, of de reden (te_groot of vol).
       */
      storeReport: (req, fileName, buffer) => {
        const stored = mcpDownloads.put(req.tenantId, req.user.id, fileName, buffer);
        return stored.error ? stored : { url: `${oauth.originOf(req)}/app/api/mcp-download/${stored.token}`, fileName: stored.fileName, expiresAt: stored.expiresAt };
      },
      /**
       * Maakt een werkorder zonder offerte (status Nieuw, niet ingepland, geen uitvoerder) en reserveert het materiaal.
       * @param {object} req Het verzoek.
       * @param {object} data De werkorderdata (titel, klant, instructies, stappen, materiaal, interne notitie).
       * @param {string|null} [customerId] Id van het klantrecord (al gecontroleerd), of null.
       * @returns {object} De werkorder.
       */
      createWorkOrder: (req, data, customerId = null) => {
        const workOrder = workOrderStore.createReceived({ id: req.user.id, tenant_id: req.tenantId }, data, { customerId });
        try { stockStore.onWorkOrderChange(req.tenantId, workOrder.id, req.user); } catch (error) { console.warn(`Voorraad bij werkorder ${workOrder.id} niet bijgewerkt: ${error.message}`); }
        return workOrder;
      },
      /**
       * De offertes en werkorders van een klant in de actieve omgeving (zoals de klantkaart).
       * @param {object} req Het verzoek.
       * @param {string} customerId Id van de klant.
       * @param {{ quotes: boolean, workOrders: boolean, invoices: boolean }} wanted Welke soorten.
       * @returns {object} De regels per soort (null = niet gevraagd).
       */
      customerOverview: (req, customerId, wanted) => mcpCustomers.overview(req.tenantId, customerId, wanted),
      defaultPaymentDays: (req) => InvoiceCore.sanitizeSettings(settingsFor(req.tenantId).get('invoicing')).paymentDays,
      customerBalance: (req, customerId) => mcpLookups.customerBalance(req.tenantId, customerId),
      /**
       * Prijst artikelen zoals de webshop dat voor deze klant doet (zakelijke prijs, staffel- en groothandelskorting).
       * @param {object} req Het verzoek.
       * @param {{ code: string, qty: number }[]} wanted De artikelen en aantallen.
       * @param {object} customer De klant (store.getCustomer).
       * @returns {object} De uitkomst van priceCart.
       */
      priceCart: (req, wanted, customer) => {
        const group = customer.customerGroup === 'zakelijk' ? 'zakelijk' : '';
        return webOrders.priceCart(req.tenantId, wanted, { group, wholesale: group && customer.wholesale ? { discountPct: customer.wholesaleDiscount } : null });
      },
      findWorkOrder: (req, number) => mcpLookups.workOrderByNumber(req.tenantId, number),
      workLogOf: (req, workOrderId) => workLogStore.list(req.tenantId, workOrderId),
      /**
       * Boekt uren voor de gebruiker zelf (zoals POST /api/workorders/:id/hours).
       * @param {object} req Het verzoek.
       * @param {string} workOrderId Id van de werkorder.
       * @param {object} input De urenregel.
       * @returns {object} { entry } of { error, message }.
       */
      bookHours: (req, workOrderId, input) => workLogStore.addHours(req.tenantId, workOrderId, input, { actor: req.user, forUser: { id: req.user.id, displayName: req.user.display_name } }),
      /**
       * Boekt materiaalverbruik voor de gebruiker zelf (zoals POST /api/workorders/:id/materials); de voorraad volgt via de hook.
       * @param {object} req Het verzoek.
       * @param {string} workOrderId Id van de werkorder.
       * @param {object} input De materiaalregel.
       * @returns {object} { entry } of { error, message }.
       */
      bookMaterial: (req, workOrderId, input) => workLogStore.addMaterial(req.tenantId, workOrderId, input, { actor: req.user, forUser: { id: req.user.id, displayName: req.user.display_name } }),
      today: () => new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Amsterdam' }),
      documentStatus: (req, kind, number, options) => mcpLookups.documentStatus(req.tenantId, kind, number, options),
      webOrderList: (req, options) => mcpLookups.webOrderList(req.tenantId, options),
      openInvoices: (req, options) => mcpLookups.openInvoices(req.tenantId, options),
      audit,
    }),
  });

  // Etiketten met streepjescode: sjablonen en een PDF op het etiketformaat (zie labels.js).
  registerLabelRoutes(app, { db: database, requireRight, audit, settingsOf: (req) => settingsFor(req.tenantId),
    limiter: createRateLimiter({ windowMs: 60 * 60 * 1000, max: 120, keyFn: (req) => `etiketten:${req.tenantId}|${req.user ? req.user.id : ''}` }) });

  // Leveranciers en welke leverancier welk artikel levert (zie suppliers.js).
  registerSupplierRoutes(app, { suppliers: supplierStore, requireRight, requireJson, audit, vatChecks });
  // Hoofdgroepen (merken), subgroepen (soorten), het codevoorstel en oude nummers (zie code-groups.js).
  registerCodeGroupRoutes(app, { codeGroups: codeGroupStore, requireRight, requireJson, audit });
  registerItemCategoryRoutes(app, { itemCategories: itemCategoryStore, treeOf: (tid) => shopContentStore.publicContent(tid).tree, requireRight, requireJson, audit });
  // Bestaande artikelen omzetten naar sprekende codes (zie code-conversion.js).
  registerCodeConversionRoutes(app, { codeConversion: createCodeConversion(database, { resync: (tenantId) => stockStore.resyncOpen(tenantId) }), requireRight, audit });
  const priceFactorStore = createPriceFactorStore(database, { stock: stockStore, settingsOf: (tenantId) => settingsFor(tenantId), treeOf: (tenantId) => shopContentStore.publicContent(tenantId).tree });
  stockStore.setPricer((tenantId, item) => priceFactorStore.priceFor(tenantId, item));
  stockStore.setPriceLogger((entries) => store.auditMany(entries));
  registerPriceFactorRoutes(app, { priceFactors: priceFactorStore, suppliers: supplierStore, settingsOf: (tenantId) => settingsFor(tenantId), treeOf: (tenantId) => shopContentStore.publicContent(tenantId).tree, requireRight, requireJson, audit });
  // Bulk bewerken van artikelen (zie bulk-edit.js).
  registerBulkEditRoutes(app, { bulkEdit: createBulkEdit(database, { stock: stockStore, suppliers: supplierStore, priceFactors: priceFactorStore }), requireRight, requireJson, audit,
    limiter: createRateLimiter({ windowMs: 15 * 60 * 1000, max: 60, keyFn: (req) => `bulk-bewerken:${(identify(req) && identify(req).id) || clientKey(req)}` }) });
  // Vracht van inkomende zendingen in de kostprijs (zie freight.js).
  const freightStore = createFreightStore(database, { stock: stockStore, settingsOf: (tenantId) => settingsFor(tenantId) });
  registerFreightRoutes(app, { freight: freightStore, settingsOf: (tenantId) => settingsFor(tenantId), requireRight, requireJson, audit });
  // Producttekst door de AI: de browser vraagt per portie van 5 artikelen, dus ruimer dan de limiet voor plannen (de dagelijkse limiet telt per artikel).
  const itemTextLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 120, keyFn: (req) => `${req.tenantId || tenant.id}|${clientKey(req)}` });
  registerWpOrderHistoryRoutes(app, { history: wpOrderHistory, requireRight, requireJson, audit });
  registerRelatedRoutes(app, { related: relatedStore, requireRight, requireJson, audit, settingsFor, aiTenantOf, currentSpecResearcher, limiter: itemTextLimiter, aiUsage });
  const itemTextDrafts = createItemTextDraftStore(database);
  registerItemTextBulkRoutes(app, { drafts: itemTextDrafts, related: relatedStore, stock: stockStore, requireRight, requireJson, audit, settingsFor, aiTenantOf, currentItemTextWriter, currentSpecResearcher, aiUsage });
  registerItemTextRoutes(app, { drafts: itemTextDrafts, stock: stockStore, requireRight, requireJson, audit, settingsFor, aiTenantOf, currentItemTextWriter, dailyFor, limiter: itemTextLimiter, aiUsage });
  registerOrderReadRoute(app, { stock: stockStore, suppliers: supplierStore, purchaseOrders: purchaseOrderStore, requireRight, audit, settingsFor, aiTenantOf, currentOrderReader, dailyFor, limiter: analyzeLimiter, aiUsage });
  // Verpakkingseenheden per artikel (zie packagings.js).
  registerPackagingRoutes(app, { packagings: packagingStore, requireRight, requireJson, audit });
  const supplierFulfilment = createSupplierFulfilment({ stock: stockStore, suppliers: supplierStore, purchaseOrders: purchaseOrderStore, profileOf: (tenantId) => settingsFor(tenantId).get('quoteProfile') });
  registerPurchaseOrderRoutes(app, {
    purchaseOrders: purchaseOrderStore, requireRight, requireJson, audit, proposalsEnabled,
    mail: createPurchaseOrderMailer({ purchaseOrders: purchaseOrderStore, suppliers: supplierStore, settingsFor: (id) => settingsFor(id), mailerFor, mailBody, colorsOf: documentColorsOf }),
    // Een ontvangst kan een backorder leverbaar maken: zulke bestellingen krijgen een markering en staan weer in Te picken.
    afterReceive: (tenantId, itemIds) => { try { webOrders.markBackorderReady(tenantId, itemIds); } catch (error) { console.warn(`Backorders na ontvangst: ${error.message}`); } },
    // Leveranciersbestellingen bij klantorders (TAK-0022): concepten klaarzetten, en de volgcode van de leverancier naar de klant mailen.
    supplierFulfilment, webOrderOf: (tenantId, id) => webOrders.get(tenantId, id), profileOf: (tenantId) => settingsFor(tenantId).get('quoteProfile'),
    onSupplierTracking: (tenantId, supplierOrder) => webOrderMail.sendSupplierTracking(tenantId, webOrders.get(tenantId, supplierOrder.webOrderId), supplierOrder),
  });

  // Afbeeldingen bij artikelen: uploaden, verwijderen en overnemen uit de oude webshop (zie item-images.js).
  registerItemImageRoutes(app, { images: itemImageStore, requireRight, requireJson, audit,
    importLimiter: createRateLimiter({ windowMs: 60 * 60 * 1000, max: 300, keyFn: (req) => req.tenantId || tenant.id }) });
  // PDF's bij artikelen (productinformatie van de leverancier, zie item-documents.js).
  registerItemDocumentRoutes(app, { documents: itemDocumentStore, requireRight, requireJson, audit,
    uploadLimiter: createRateLimiter({ windowMs: 60 * 60 * 1000, max: 60, keyFn: (req) => req.tenantId || tenant.id }) });
  // Documenten bij een ontvangstbon of inkooporder (de ingelezen orderbevestiging, proforma of factuur, zie order-documents.js).
  registerOrderDocumentRoutes(app, { documents: orderDocumentStore, requireRight, audit,
    uploadLimiter: createRateLimiter({ windowMs: 60 * 60 * 1000, max: 120, keyFn: (req) => req.tenantId || tenant.id }) });
  registerItemPdfSpecsRoutes(app, { documents: itemDocumentStore, drafts: itemTextDrafts, related: relatedStore, stock: stockStore, requireRight, audit, settingsFor, aiTenantOf, currentSpecResearcher, aiUsage });

  // ---------- Facturen en export naar de boekhouding (zie invoices.js) ----------
  const invoiceRoutes = registerInvoiceRoutes(app, {
    invoices: invoiceStore, requireRight, requireJson, audit, addressGuard,
    settingsOf: (req) => settingsFor(req.tenantId || tenant.id),
    loggedOf: (tid, woId) => workLogStore.list(tid, woId),
    articlesOf: (tid) => stockStore.saleInfo(tid),
    invoicesEnabled: (tid) => ModuleTools.isOn(moduleFlagsOf(tid), 'facturen'),
    catalog: () => loadArticles(),
    sender: invoiceSender, shopOrders, paymentReminders: paymentReminderStore,
    mailConfigured: (req) => mailerFor(settingsFor(req.tenantId || tenant.id)).configured(),
    shopOf: (req) => settingsFor(req.tenantId || tenant.id).get('shopSource'),
    syncLimiter: createRateLimiter({ windowMs: 60 * 60 * 1000, max: 30, keyFn: (req) => req.tenantId || tenant.id }),
  });
  registerDepositRoutes(app, { deposits: depositInvoices, requireRight, requireJson, tenantOf: (req) => req.tenantId || tenant.id, invoicesEnabled: (tenantId) => ModuleTools.isOn(moduleFlagsOf(tenantId), 'facturen') });
  registerDebtorRoutes(app, { debtors: debtorStore, requireRight, requireJson, audit, addressGuard });
  // Nacalculatie per werkorder: begroot tegenover werkelijk, kosten en marge.
  registerCostingRoutes(app, {
    requireRight, invoices: invoiceStore,
    loggedOf: (tenantId, workOrderId) => workLogStore.list(tenantId, workOrderId),
    articlesOf: (tenantId, codes) => stockStore.saleInfo(tenantId, codes, { withCost: true }),
    profileOf: (req) => settingsFor(req.tenantId || tenant.id).get('quoteProfile'),
  });

  // ---------- Opdrachten uitbesteden aan andere organisaties (zie outsourcing.js) ----------
  app.use('/api/outsourcing', (req, res, next) => (multitenancyOn() ? next() : res.status(409).json({ error: 'multitenancy_off', message: 'Uitbesteden werkt alleen met multitenancy aan (Hoofdbeheer > Multitenancy).' })));
  registerOutsourcingRoutes(app, {
    outsourcing: outsourcingStore, store, requireRight, requireJson, audit, mailerFor, tenantActive,
    onWorkOrderCreated: (tenantId, workOrderId, user) => stockStore.onWorkOrderChange(tenantId, workOrderId, user),
    settingsForTenant: (id) => settingsFor(id),
  });

  // ---------- Nieuws: berichten van de organisatie en wat is nieuw (zie news.js) ----------
  registerNewsRoutes(app, {
    news: newsStore, store, requireUser, requireRight, requireJson, audit, isCustomer, mailerFor,
    settingsOf: (req) => settingsFor(req.tenantId || tenant.id),
    staffTenantsOf: (req) => { const tid = req.tenantId || tenant.id; return [homeOf(tid), tid]; },
  });

  // ---------- Sproeierbibliotheek: eigen behuizingen en nozzles (zie sprinklers.js) ----------
  registerSprinklerRoutes(app, { sprinklers: sprinklerStore, requireUser, requireRight, requireJson, audit });

  // ---------- Uren en materiaalverbruik op werkorders (zie worklog.js) ----------
  registerWorkLogRoutes(app, {
    worklog: workLogStore, requireRight, requireJson, audit,
    canManage: (user) => Roles.can(user, 'planning'),
    staffOf: (req) => { const tid = req.tenantId || tenant.id; return workOrderStore.staff([homeOf(tid), tid]); },
  });

  // ---------- Foto's bij werkorders en klantdossiers (zie photos.js) ----------
  registerPhotoRoutes(app, { photos: photoStore, dossiers: dossierStore, requireRight, requireUser, requireJson, identify, audit });

  // ---------- Installatiedossier per locatie (zie locations.js) ----------
  registerLocationRoutes(app, { locations: createLocationStore(database, { photos: photoStore }), requireRight, createRateLimiter, remoteIp });

  // ---------- Klantportaal (module Portaal, zie portal.js) ----------
  const portalStore = createPortalStore(database);
  // Verstuurde seizoensherinneringen (season-reminders.js; de verzendronde staat onderaan).
  const seasonReminderStore = createSeasonReminderStore(database, { roles: store.roles });
  // Facturen online betalen door de klant (Mollie, zie invoice-payments.js); de webhook is openbaar en vraagt de uitkomst zelf bij Mollie op.
  const invoicePayments = createInvoicePayments({ db: database, invoices: invoiceStore, mollie: createMollie(mollieFetch ? { fetchImpl: mollieFetch } : {}), settingsFor: (id) => settingsFor(id), linkKey: vault.derive('factuur-betaallink'), mainTenantId: tenant.id,
    switchedOn: (tenantId) => ModuleTools.isOn(moduleFlagsOf(tenantId), 'factuur-online-betalen') });
  registerInvoicePayLinkRoutes(app, { invoicePayments, tenantId: tenant.id, scopeToTenant, limiter: createRateLimiter({ windowMs: 60 * 60 * 1000, max: 60, keyFn: (req) => `factuur-betaallink:${clientKey(req)}` }) });
  invoicePayments.onPaid((tenantId, invoice) => store.audit({ tenantId, userId: null, action: 'factuur_betaald_online', detail: { number: invoice.number, total: invoice.total } }));
  // Een betaling die binnenkomt op een factuur die intussen gecrediteerd is: het geld moet met de hand terug, dus een auditregel en een melding in Bewaking.
  invoicePayments.onPaidAfterCredit((tenantId, invoice, payment) => {
    store.audit({ tenantId, userId: null, action: 'factuur_betaald_na_creditering', detail: { number: invoice.number, amount: payment.amount, paymentId: payment.id } });
    return monitor.report(tenantId, 'factuurbetaling-na-creditering', {
      ok: false, severity: 'warning', title: 'Betaling op een gecrediteerde factuur',
      message: `Op de gecrediteerde factuur ${invoice.number} is online een betaling van ${Number(payment.amount).toFixed(2)} euro binnengekomen. Betaal dit bedrag terug via Mollie.`,
    });
  });
  const invoiceWebhookLimiter = createRateLimiter({ windowMs: 60 * 1000, max: 120, keyFn: (req) => `mollie-factuur:${clientKey(req)}` });
  app.post('/api/public/invoice-payment/:invoiceId/webhook', invoiceWebhookLimiter, express.urlencoded({ extended: false, limit: '2kb' }), async (req, res) => {
    const paymentId = String(req.body && req.body.id || '');
    if (!validPaymentId(paymentId)) return res.status(200).end();
    // Online factuurbetalen werkt alleen in de hoofdtenant (mainTenantId in invoice-payments.js, T-03): het portaal van een andere omgeving biedt het niet aan.
    scopeToTenant(tenant.id);
    try {
      await invoicePayments.sync(tenant.id, String(req.params.invoiceId), { paymentId });
    } catch (failure) {
      console.error(`Webhook van Mollie voor factuurbetaling ${paymentId} mislukt: ${failure.message}`);
      return res.status(502).end();
    }
    res.status(200).end();
  });
  registerPortalRoutes(app, {
    portal: portalStore, store, quotes: quoteStore, workorders: workOrderStore, photos: photoStore, requests: serviceRequestStore, notifyAppointmentResponse: workOrderRoutes.notifyResponse,
    invoicePayments, invoiceSender, payLimiter: createRateLimiter({ windowMs: 60 * 60 * 1000, max: 40, keyFn: (req) => `factuur-betalen:${req.user ? req.user.id : clientKey(req)}` }),
    requireRight, requireJson, audit, remoteIp, settingsOf: (req) => settingsFor(req.tenantId || tenant.id),
  });

  // ---------- Meldingen: storing of onderhoud via het portaal (zie service-requests.js) ----------
  registerServiceRequestRoutes(app, {
    requests: serviceRequestStore, portal: portalStore, workorders: workOrderStore, requireRight, requireJson, audit, addressGuard,
    remoteIp, createRateLimiter, mailerFor, settingsOf: (req) => settingsFor(req.tenantId || tenant.id),
    staffTenantsOf: (req) => { const tid = req.tenantId || tenant.id; return [homeOf(tid), tid]; },
  });

  // ---------- Webshopkoppeling (zie shop.js) ----------
  shopRoutes = registerShopRoutes(app, {
    shop: shopStore, requireUser, requireJson, audit, fetchImpl: shopFetch,
    sync: (tid, user) => shopSync.run(tid, { full: true, user }),
    salePrices: (tid) => stockStore.saleInfo(tid),
    libraryCodes: (tid) => { const own = sprinklerStore.get(tid).own; return own ? [...own.bodies, ...own.nozzles].map((x) => x.code).filter(Boolean) : []; },
    tenantOf: (req) => req.tenantId || tenant.id, settingsOf: (req) => settingsFor(req.tenantId || tenant.id),
    syncLimiter: createRateLimiter({ windowMs: 60 * 60 * 1000, max: 20, keyFn: (req) => req.tenantId || tenant.id }),
  });

  const shopContentStore = createShopContentStore(database, { vault });
  // De catalogus van de shop (ook voor Beheer: welke categorieën staan nog niet in de menuboom) met de boom uit Beheer.
  const storefrontData = createStorefrontData(database, { treeOf: (tenantId, preview) => shopContentStore.publicContent(tenantId, { preview }).tree, discountsOf: (tenantId) => settingsFor(tenantId).get('categoryDiscounts'), relatedOf: (tenantId) => relatedStore.forShop(tenantId), relatedWarmOf: (tenantId) => relatedStore.forShopAsync(tenantId) });
  /**
   * De categoriekorting voor zakelijke klanten per artikelcode; die komt uit de catalogus (die houdt de boom en de kortingen bij). Zonder kortingen is geen catalogus nodig.
   * @param {string} tenantId De omgeving.
   * @returns {Map<string, number>} Het kortingspercentage per artikelcode.
   */
  const categoryDiscountsOf = (tenantId) => (sanitizeCategoryDiscounts(settingsFor(tenantId).get('categoryDiscounts')).rules.length ? storefrontData.catalogOf(tenantId).discountByCode : new Map());
  // Levermethoderegels per categorie (Beheer > Webshop > Levermethodes, zie delivery-rules.js): per artikelcode de regels van zijn diepste categorie met regels, onthouden zolang de catalogus en de instelling gelijk blijven.
  const deliveryRulesCache = new Map();
  /**
   * De levermethoderegels van de categorie per artikelcode.
   * @param {string} tenantId De omgeving.
   * @returns {Map<string, object[]>} De regels per artikelcode (leeg zonder regels per categorie).
   */
  const deliveryRulesOf = (tenantId) => {
    const clean = sanitizeCategoryRules(settingsFor(tenantId).get('deliveryRules'));
    if (!clean.categories.length) {
      deliveryRulesCache.delete(tenantId);
      return new Map();
    }
    const catalog = storefrontData.catalogOf(tenantId);
    const key = JSON.stringify(clean);
    const cached = deliveryRulesCache.get(tenantId);
    if (cached && cached.catalog === catalog && cached.key === key) return cached.rules;
    const resolve = resolveDeliveryRules(flattenCategories(shopContentStore.publicContent(tenantId).tree), clean);
    const rules = new Map();
    for (const product of [...catalog.products, ...catalog.subItemProducts]) {
      const found = resolve(product.treeSlug || product.categorySlug);
      if (found.length) rules.set(product.code, found);
    }
    deliveryRulesCache.set(tenantId, { catalog, key, rules });
    return rules;
  };
  const webOrders = createWebOrderStore(database, { stock: stockStore, categoryDiscountsOf, deliveryRulesOf });
  app.use('/api/admin/delivery-rules', express.json({ limit: '32kb' }));
  registerDeliveryPreviewRoutes(app, { db: database, requireRight, settingsFor, deliveryRulesOf, leadInfoOf: (tenantId, codes, options) => storefrontData.leadInfoOf(tenantId, codes, options) });
  registerDeliveryRuleRoutes(app, { settingsOf: (req) => settingsFor(req.tenantId), flatTreeOf: (tenantId) => flattenCategories(shopContentStore.publicContent(tenantId).tree), audit, requireJson });
  // Kortingen per productcategorie voor zakelijke klanten (Beheer > Webshop > Zakelijke kortingen, zie category-discounts.js).
  app.use('/api/admin/category-discounts', express.json({ limit: '32kb' }));
  registerCategoryDiscountRoutes(app, { settingsOf: (req) => settingsFor(req.tenantId), treeOf: (tenantId) => shopContentStore.publicContent(tenantId).tree, audit, requireJson });
  // Bestellen als gast: de toegang van een gast tot zijn bestelling (persoonlijke link, zie webshop/guest-orders.js).
  const guestOrders = createGuestOrders({ orders: webOrders, vault });
  const webOrderMail = createOrderMailer({ orders: webOrders, settingsFor: (id) => settingsFor(id), mailerFor, mailBody, guestLinkOf: guestOrders.linkOf });
  // Voorraadmeldingen: een bezoeker laat zijn adres achter bij een artikel dat niet op voorraad is en krijgt één mail zodra het terug is.
  const stockAlerts = createStockAlerts(database);
  // Zoektermen zonder resultaat (webshop/search-misses.js): voor het overzicht in Beheer.
  const searchMisses = createSearchMisses(database);
  // Eigen koopfunneltelling (webshop/funnel.js): tellers in het geheugen, elke minuut naar de database.
  const funnel = createFunnel(database);
  setInterval(() => { try { funnel.flush(); } catch (error) { console.error('Funneltelling wegschrijven mislukt:', error.message); } }, 60 * 1000).unref();
  /**
   * Wist funneltellingen van meer dan 400 dagen oud (elk uur).
   * @returns {number} Het aantal gewiste rijen.
   */
  app.locals.funnelPurge = () => funnel.purgeOld(tenant.id);
  app.locals.funnel = funnel;
  // Offerte aanvragen vanuit de winkelwagen van een zakelijke klant (webshop/quote-requests.js): maakt een conceptofferte in Offertes.
  const quoteRequests = createQuoteRequests({
    /**
     * Maakt de offerte als concept met het nummer en de geldigheid uit het bedrijfsprofiel.
     * @param {{ id: string, tenant_id: string }} user De klant die aanvraagt (eigenaar van het concept).
     * @param {object} data De inhoud van de offerte.
     * @param {string} customerId Het klantaccount.
     * @returns {object} De offerte.
     */
    createDraft: (user, data, customerId) => {
      const profile = settingsFor(user.tenant_id).get('quoteProfile');
      return quoteStore.create(user, { ...data, validUntil: QuoteCore.addDays(data.date, profile.validDays || 30) }, { status: 'concept', prefix: profile.numberPrefix, customerId });
    },
    /**
     * Zoekt een offerte van deze klant met het merkteken van een eerdere aanvraag (zelfde winkelwagen) sinds een moment.
     * @param {string} tenantId Id van de omgeving.
     * @param {string} ownerId Het klantaccount dat aanvroeg.
     * @param {string} marker Het merkteken in de interne notitie.
     * @param {string} since Tijdstip (ISO).
     * @returns {?{ id: string, number: string }} De offerte, of niets.
     */
    findRecent: (tenantId, ownerId, marker, since) => database.prepare("SELECT id, number FROM quotes WHERE tenant_id = ? AND owner_id = ? AND deleted_at IS NULL AND created_at > ? AND data->>'internalNote' LIKE ? LIMIT 1").get(tenantId, String(ownerId), since, `%${marker}%`) || null,
    settingsFor: (id) => settingsFor(id), mailerFor, mailBody,
  });
  /**
   * Wist zoektermen zonder resultaat die al 90 dagen niet meer zijn gezocht (elk uur).
   * @returns {number} Het aantal gewiste termen.
   */
  app.locals.searchMissesPurge = () => searchMisses.purgeOld(tenant.id);
  let stockAlertsBusy = false;
  /**
   * Mailt de voorraadmeldingen waarvan het artikel weer te bestellen is en wist ze daarna; een melding met een mislukte mail blijft staan voor de volgende ronde (elk uur).
   * @returns {Promise<{ sent: number, purged: number }>} Het aantal verstuurde en verlopen meldingen.
   */
  app.locals.stockAlertsRun = async () => {
    const result = { sent: 0, purged: 0 };
    if (stockAlertsBusy || !ModuleTools.isOn(moduleFlagsOf(tenant.id), 'webshop-voorraadmelding')) return result;
    stockAlertsBusy = true;
    try {
      result.purged = stockAlerts.purgeOld(tenant.id);
      for (const alert of stockAlerts.due(tenant.id)) {
        try {
          if (await webOrderMail.sendStockAlert(tenant.id, alert)) {
            stockAlerts.remove(tenant.id, alert.id);
            result.sent += 1;
          }
        } catch (failure) {
          console.error(`Voorraadmelding niet verstuurd voor ${alert.code}: ${mailFailure(failure)}`);
        }
      }
    } finally {
      stockAlertsBusy = false;
    }
    return result;
  };
  app.locals.stockAlerts = stockAlerts;
  const webReturns = createWebReturnStore(database, { orders: webOrders, stock: stockStore });
  const webReturnMail = createReturnMailer({ returns: webReturns, settingsFor: (id) => settingsFor(id), mailerFor, mailBody });
  const webOrderInvoices = createWebOrderInvoices({ orders: webOrders, invoices: invoiceStore, returns: webReturns, debtors: debtorStore, stock: stockStore, sender: invoiceSender, settingsFor: (id) => settingsFor(id) });
  const webPayments = createWebPayments({ orders: webOrders, mollie: createMollie(mollieFetch ? { fetchImpl: mollieFetch } : {}), settingsFor: (id) => settingsFor(id) });
  // Een online bestelling wordt pas bevestigd (mail aan klant en bedrijf) als hij betaald is.
  webPayments.onPaid((tenantId, order) => store.audit({ tenantId, userId: order.userId || null, action: 'webshop_bestelling_betaald', detail: { number: order.number, total: order.total } }));
  // De factuur van een online betaalde bestelling ontstaat al bij de betaling (definitief en betaald) en gaat zo ingesteld meteen naar de klant.
  // Met een sleutel onthoudt de bestelling of de stap gelukt is; een mislukte stap wordt later opnieuw geprobeerd (catchUpPaid, T-16).
  webPayments.onPaid(async (tenantId, order) => {
    const outcome = webOrderInvoices.ensureInvoice(tenantId, order.id, null);
    if (outcome.error) throw new Error(`Factuur bij ${order.number}: ${outcome.error}`);
    await webOrderInvoices.mailIfFinalized(tenantId, outcome);
  }, { key: 'factuur' });
  webPayments.onPaid(async (tenantId, order) => {
    await webOrderMail.sendPlaced(tenantId, order);
    // Een mislukte verzending telt als mislukte stap (opnieuw proberen); zonder mailserver valt er niets te herhalen.
    const sent = webOrders.get(tenantId, order.id);
    if (sent && sent.mail && !sent.mail.sent && webOrderMail.mailReady(tenantId)) throw new Error(`Bevestiging van ${order.number}: ${sent.mail.error || 'niet verstuurd'}`);
  }, { key: 'bevestiging' });
  // Een stap die na alle pogingen niet lukt: in het auditlogboek; de reden staat bij de bestelling (factuur- of mailfout).
  webPayments.onHookFailed((tenantId, order, key, message) => {
    console.error(`Stap '${key}' na het betalen van ${order.number} is definitief mislukt: ${message}`);
    store.audit({ tenantId, userId: null, action: 'webshop_betaalstap_mislukt', detail: { number: order.number, step: key, message: String(message || '').slice(0, 200) } });
  });
  // Betaald op een vervallen of geannuleerde bestelling, of een tweede keer betaald (T-08, T-17): auditregel, mail aan de klant en de stand in Bewaking.
  webPayments.onLatePayment(async (tenantId, order, event) => {
    store.audit({ tenantId, userId: null, action: 'webshop_betaling_teruggestort', detail: { number: order.number, reason: event.reason, amount: event.amount, paymentId: event.paymentId, refunded: Boolean(event.refunded) } });
    reportLateRefunds(tenantId);
    await webOrderMail.sendLatePayment(tenantId, order, event);
  });
  /**
   * Zet in Bewaking of er bestellingen zijn waar na een late of dubbele betaling nog geld terug moet; sluit de melding als dat is opgelost.
   * @param {string} tenantId Id van de omgeving.
   * @returns {void}
   */
  function reportLateRefunds(tenantId) {
    let numbers = [];
    try { numbers = webOrders.lateRefundsNeeded(tenantId, new Date(Date.now() - 60 * 24 * 60 * 60 * 1000).toISOString()); } catch (error) { console.error('Openstaande terugbetalingen tellen mislukt:', error.message); return; }
    monitor.report(tenantId, 'webshop-terugbetalen', {
      ok: !numbers.length, severity: 'warning', title: 'Webshop: betaling terugstorten',
      message: `Bij ${numbers.length === 1 ? 'bestelling' : 'bestellingen'} ${numbers.join(', ')} is betaald na het vervallen of twee keer betaald, en het automatisch terugstorten is niet gelukt. Betaal terug bij de bestelling (Webshopbestellingen).`,
    }).catch(() => {});
  }
  webPayments.onPaid((tenantId) => { funnel.count(tenantId, 'paid'); });
  /**
   * Laat onbetaalde online webshopbestellingen vervallen die langer wachten dan de bewaartijd (elk uur).
   * @returns {Promise<{ expired: number }>} Het aantal vervallen bestellingen.
   */
  app.locals.webPaymentsExpire = () => webPayments.expireUnpaid(tenant.id);
  /**
   * Geeft de voorraad vrij van online bestellingen die na de korte betaaltijd nog onbetaald zijn en werkt de melding over terugbetalen bij (elke 5 minuten).
   * @returns {Promise<{ released: number }>} Het aantal bestellingen waarvan de voorraad is vrijgegeven.
   */
  app.locals.webPaymentsRelease = async () => {
    const out = webPayments.releaseHolds(tenant.id);
    reportLateRefunds(tenant.id);
    return out;
  };
  /**
   * Stuurt de eenmalige betalingsherinnering bij online bestellingen die na een uur niet betaald zijn (elk uur).
   * @returns {Promise<{ sent: number }>} Het aantal verstuurde herinneringen.
   */
  app.locals.webPaymentsRemind = () => webPayments.remindUnpaid(tenant.id, { send: (order) => webOrderMail.sendPaymentReminder(tenant.id, order), canSend: () => webOrderMail.mailReady(tenant.id) });
  /**
   * Geeft de voorraad vrij van webshopbestellingen op rekening waarvan de reserveringstermijn voorbij is (elk uur).
   * @returns {{ released: number }} Het aantal vrijgegeven bestellingen.
   */
  app.locals.webOrdersRelease = () => webOrders.releaseExpired(tenant.id);
  webOrders.onShipped((tenantId, order, user) => webOrderInvoices.onShipped(tenantId, order, user));
  webOrders.onShipped((tenantId, order) => webOrderMail.sendShipment(tenantId, order));
  webOrders.onPartialShipped((tenantId, order, shipment) => webOrderMail.sendShipment(tenantId, order, { shipment }));
  webOrders.onCancelled((tenantId, order, user) => webOrderInvoices.creditCancelled(tenantId, order, user));
  // Een nieuwe klantorder met artikelen die de leverancier levert, krijgt per leverancier een concept-bestelling (nooit automatisch versturen).
  webOrders.onPlaced((tenantId, order) => { supplierFulfilment.generate(tenantId, order, null); });
  webOrders.onTracking((tenantId, order) => webOrderMail.sendShipment(tenantId, order, { onlyNewTracking: true }));
  // Pakbonnen en de lijst Te picken (webshop/packing-slips.js); vóór de routes met /:id.
  const orderSlips = createOrderSlips(database, { vault, orders: webOrders });
  const packingSlips = createPackingSlips(database, {
    orders: webOrders, slips: orderSlips, settingsFor: (id) => settingsFor(id),
    colorsOf: documentColorsOf,
  });
  registerPackingSlipRoutes(app, { slips: packingSlips, audit, requireJson });
  // Opmaak van de PDF-documenten per organisatie: logo, kop, kleuren, lettertype, voettekst en een voorbeeld (verkoop/document-layout.js).
  // Opmaak en teksten van de e-mails per organisatie (platform/mail-layout.js): kleuren van het thema als terugval.
  configureMailLayout({ colorsOf: documentColorsOf });
  registerMailLayoutRoutes(app, { settingsOf: (req) => settingsFor(req.tenantId), mailerFor, audit, requireJson });
  registerDocumentLayoutRoutes(app, { settingsOf: (req) => settingsFor(req.tenantId), colorsOf: documentColorsOf, invoicePdf, packingSlipsPdf, audit, requireJson });
  // Orderpick-app voor het magazijn (webshop/orderpick.js, recht orderpick); verzendlabels via een koppeling per vervoerder (DPD volgt).
  registerOrderpickRoutes(app, {
    orderpick: createOrderpick(database, { orders: webOrders, slips: packingSlips, labels: createShippingLabels({ providers: { dpd, ...shippingLabelProviders } }) }),
    requireRight, requireJson, audit,
    limiter: createRateLimiter({ windowMs: 60 * 1000, max: 60, keyFn: (req) => req.user?.id || clientKey(req) }),
  });
  // Goederenontvangst in dezelfde app (artikelen/goods-receipt.js, recht orderpick): een ontvangst boekt de voorraad en geeft backorders vrij.
  registerGoodsReceiptRoutes(app, {
    receipts: createGoodsReceipt(database, { purchaseOrders: purchaseOrderStore, release: (tenantId, itemIds) => webOrders.markBackorderReady(tenantId, itemIds) }),
    requireJson, audit,
  });
  // Voorraadtelling (artikelen/stock-counts.js): beheer onder recht voorraad, tellen blind onder recht orderpick.
  registerStockCountRoutes(app, {
    counts: stockCounts, getUser: (userId) => store.getUser(userId), requireRight, requireJson, audit,
    documentOptionsOf: (tenantId) => ({ profile: settingsFor(tenantId).get('quoteProfile'), colors: documentColorsOf(tenantId), layout: settingsFor(tenantId).get('documentLayout') }),
  });
  // Openstaande taken op het dashboard (volgen de rechten van de gebruiker).
  // KPI's voor beheerders op het dashboard (platform/kpis.js).
  registerKpiRoutes(app, { identify, db: database, settingsFor, isModuleOn: (tenantId, moduleId) => ModuleTools.isOn(moduleFlagsOf(tenantId), moduleId) });
  // Keuzescherm van de KPI's in Beheer: alle KPI's, aan/uit en of hun module aan staat.
  app.get('/api/admin/kpi-catalog', (req, res) => {
    const user = identify(req);
    if (!user) return res.status(401).json({ error: 'not_logged_in', message: 'Log eerst in.' });
    if (!Roles.can(user, 'beheer')) return res.status(403).json({ error: 'forbidden', message: 'Alleen voor beheerders.' });
    res.set('Cache-Control', 'no-store');
    res.json(describeKpiCatalog(settingsFor(req.tenantId).get('dashboardKpis'), (moduleId) => ModuleTools.isOn(moduleFlagsOf(req.tenantId), moduleId)));
  });
  registerOpenTaskRoutes(app, { identify, canUpdate, sources: { hostTasks, orders: webOrders, purchaseOrders: purchaseOrderStore, proposalsEnabled,
    shopEnabled: (tenantId) => Boolean(settingsFor(tenantId).get('storefront')), stockEnabled: (tenantId) => ModuleTools.isOn(moduleFlagsOf(tenantId), 'voorraad'),
    workorders: workOrderStore, planningEnabled: (tenantId) => ModuleTools.isOn(moduleFlagsOf(tenantId), 'planning'),
    invoices: invoiceStore, invoicesEnabled: (tenantId) => ModuleTools.isOn(moduleFlagsOf(tenantId), 'facturen'), itemCategories: itemCategoryStore } });

  registerWebOrderRoutes(app, { orders: webOrders, requireJson, audit, invoices: webOrderInvoices, payments: webPayments, returns: webReturns, vatChecks });
  // Offerte omzetten naar bestelling (verkoop/quote-orders.js).
  const quoteOrders = createQuoteOrders(database, { orders: webOrders, followUpsOf });
  registerQuoteOrderRoutes(app, {
    quoteOrders, requireRight, audit,
    customerOf: (req, customerId) => {
      const tid = req.tenantId || tenant.id;
      const home = homeOf(tid);
      return store.getCustomer(home === tid ? [tid] : [home, tid], customerId);
    },
  });
  webReturns.onRequested((tenantId, record) => webReturnMail.sendRequested(tenantId, record));
  webReturns.onDecided((tenantId, record) => webReturnMail.sendDecision(tenantId, record));
  /**
   * Of de bestelling van een retour online is betaald en of deze retour al via Mollie is terugbetaald (voor de knop in Beheer).
   * @param {string} tenantId Id van de omgeving.
   * @param {object} record De retour.
   * @returns {?{ orderId: string, refunded: ?object }} De terugbetaalstand, of null bij betalen op rekening.
   */
  const refundOfReturn = (tenantId, record) => {
    const order = webOrders.get(tenantId, record.orderId);
    if (!order || order.payment !== 'online' || !order.pay || order.pay.status !== 'betaald') return null;
    return { orderId: order.id, refunded: (order.pay.refunds || []).find((entry) => entry.key === `retour:${record.id}`) || null };
  };
  registerWebReturnRoutes(app, { returns: webReturns, requireJson, audit, credits: webOrderInvoices, mail: webReturnMail, refundOf: refundOfReturn });
  // Margerapportage van de webshop: omzet, inkoop (FIFO-voorraadlagen) en marge (web-sales.js).
  registerWebSalesRoutes(app, { sales: createWebSalesStore(database, { stock: stockStore }) });
  registerSearchMissRoutes(app, { misses: searchMisses });
  registerFunnelRoutes(app, { funnel });
  registerShopContentRoutes(app, { content: shopContentStore, requireJson, audit, mainTenantId: tenant.id, settingsOf: (req) => settingsFor(req.tenantId || tenant.id),
    unplacedOf: (tenantId) => storefrontData.catalogOf(tenantId, { preview: true }).categories.filter((category) => category.loose).map((category) => ({ name: category.name, count: category.count, groupSlug: category.groupSlug })) });
  // Openbare vlaggen voor het dashboard en de modules (geen geheimen).
  app.get('/api/config', (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    identify(req);
    // De eigen webshop hoort alleen bij de hoofdtenant: alleen daar een link terug naar de winkel en "in winkelwagen" vanuit de planner.
    const shopSettings = settingsFor(tenant.id);
    const shopOn = req.tenantId === tenant.id && Boolean(shopSettings.get('storefront'));
    // Uitbesteden werkt tussen organisaties: zonder multitenancy staat de module uit.
    const modules = moduleFlagsOf(req.tenantId);
    res.json({ modules, ai: Boolean(aiAvailable(req.tenantId)), planCorpus: settingsFor(req.tenantId).get('planCorpus') === true, shop: shopOn ? { ordering: shopSettings.get('shopOrdering') === true } : null });
  });

  // ---------- Hoofdbeheer: alle tenants en hun testomgevingen ----------
  /**
   * De live-tenant van een (test)omgeving.
   * @param {string} tenantId Id van de omgeving.
   * @returns {string} Id van de live-tenant.
   */
  function homeOf(tenantId) {
    const tenantRow = store.getTenant(tenantId);
    return tenantRow && tenantRow.environment === 'test' && tenantRow.parent_id ? tenantRow.parent_id : tenantId;
  }


  registerThemeRoutes(app, { store, tenant, settings, settingsFor, multitenancyOn, homeOf, audit, requireJson });

  // ---------- Visma eAccounting: koppeling en app-registratie per omgeving (Facturen → Visma) ----------
  registerVismaRoutes(app, {
    visma, requireRight, requireJson, audit, settingsFor: (id) => settingsFor(id),
    syncLimiter: createRateLimiter({ windowMs: 60 * 60 * 1000, max: 60, keyFn: (req) => req.tenantId || tenant.id }),
  });

  registerPlatformRoutes(app, {
    store, tenant, settings, settingsFor, settingsCache, dailyCounts, requirePlatformAdmin, requireJson, wrap, audit,
    inScope, inScopeOnly, multitenancyOn, itemImageStore, itemDocumentStore, orderDocumentStore, shopContentStore, database, quoteStore, quoteOrders,
    workOrderStore, shopStore, photoStore, workLogStore, outsourcingStore, newsStore, aiUsage, recognitions,
    stockStore, stockCounts, freightStore, supplierStore, codeGroupStore, itemCategoryStore, packagingStore, purchaseOrderStore, serviceRequestStore, invoiceStore, sprinklerStore,
    seasonReminderStore, paymentReminderStore, relatedStore, impersonation, withMustChange, auditUserChange, deleteUser,
  });

  impersonation.register(app, { identify, requireJson, clearEnvironment, wrap });

  app.use('/api', (req, res) => res.status(404).json({ error: 'not_found', message: 'Deze API-route bestaat niet.' }));

  /**
   * Niet ingelogd: eerst het instelscherm zolang er geen beheerder is, anders
   * de inlogpagina (op elk pad, zodat een herlaad na het inloggen meteen de
   * gevraagde pagina toont). Alleen met gasten aan is de app zonder inloggen
   * bereikbaar.
   * @param {object} req Het verzoek.
   * @returns {string} Pad van de pagina.
   */
  const authPage = (req) => (!auth.isAuthenticated(req) && needsSetup() ? SETUP_PAGE : LOGIN_PAGE);

  app.get('/login', (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    sendAuthPage(res, authPage(req));
  });

  // Eigen webshop (hoofdmap /, openbaar, zie webshop/storefront.js); uit
  // zolang de instelling `storefront` van de hoofdtenant uit staat.
  // Inloggen en registreren in de shop gebruiken dezelfde accounts (rol klant).
  const accountTokens = createAccountTokens(database);
  const shopAccounts = createShopAccounts({ store, auth, tenant, audit, clearEnvironment, impersonation, loginGuard, twoFactor, tokens: accountTokens, mailerFor, settingsFor: (id) => settingsFor(id), mailBody,
    // Noodschakelaar SHOP_EMAIL_VERIFICATION=0: registreren en inloggen zonder bevestigd e-mailadres (zoals vóór AV-02).
    verificationRequired: env.SHOP_EMAIL_VERIFICATION !== '0' && process.env.SHOP_EMAIL_VERIFICATION !== '0' });
  // Schakelaar ADR 0061: met SHOP_API_URL + shopsleutel haalt de shop catalogus, prijzen, bestellingen, betalingen en accounts bij de
  // webshop-API van de nieuwe stack; retouren, de factuur bij de bestelling en een account na een gastbestelling ook (ADR 0091).
  // Levermethodes en levertijd komen uit de catalogus en de prijzen van de API, de eigen pakbon bij dropshipping gaat naar de API
  // (ADR 0093). Bestelmail en offerteaanvraag doet de API zelf (of nog niet): die vallen in de shop weg. Zonder schakelaar blijft alles zoals het was.
  const shopApiSettings = shopApiConfig(env.SHOP_API_URL ? env : process.env);
  const shopApi = shopApiSettings ? createShopApi({ ...shopApiSettings, ...(shopApiFetch ? { fetchImpl: shopApiFetch } : {}) }) : null;
  // De inhoud (blokken, menu, pagina's, afbeeldingen) komt in API-stand ook uit de API (ADR 0137).
  const shopApiContent = shopApi ? createApiShopContent({ api: shopApi }) : null;
  const shopApiData = shopApi ? createApiStorefrontData({ api: shopApi, treeOf: (tenantId, preview) => shopApiContent.publicContent(tenantId, { preview }).tree, relatedWarmOf: (tenantId) => relatedStore.forShopAsync(tenantId) }) : null;
  /**
   * Houdt de catalogus uit de API vers, ook zonder bezoekers: anders wacht de eerste bezoeker na een stille periode op de API.
   * @returns {Promise<void>}
   */
  app.locals.shopApiWarm = () => (shopApiData && settingsFor(tenant.id).get('storefront') ? Promise.all([shopApiContent.warm(), shopApiData.warm(tenant.id)]).then(() => undefined) : Promise.resolve());
  const shopApiOrders = shopApi ? createApiOrders({ api: withVatNumberOnOrders(shopApi), local: webOrders }) : null;
  const shopApiMedia = shopApi ? createApiMedia({ api: shopApi }) : null;
  // In API-stand gaan zoektermen, funnelstappen en voorraadmeldingen naar de API (TAK-0130).
  const apiInsights = shopApi ? createApiInsights({ api: shopApi }) : null;
  storefrontRouter = createStorefront({
    addressLookup, addressGuard, db: database, tenantId: tenant.id, settingsFor: (id) => settingsFor(id), content: shopContentStore,
    ...(shopApi ? {
      content: shopApiContent, accounts: createApiShopAccounts({ api: shopApi }), data: shopApiData, itemImages: shopApiMedia.itemImages, itemDocuments: shopApiMedia.itemDocuments,
      orders: shopApiOrders, orderEdit: createOrderEdit({ api: shopApi }), projectLists: createProjectLists({ api: shopApi }), orderMail: null, orderInvoices: createApiOrderInvoices({ api: shopApi }), orderSlips: createApiOrderSlips({ api: shopApi }), returns: createApiReturns({ api: shopApi }), guestOrders: createApiGuestOrders({ orders: shopApiOrders }), quoteRequests: createApiQuoteRequests({ api: shopApi }), contact: createApiContact({ api: shopApi }),
      payments: createApiPayments({ api: shopApi, onlineOf: (tenantId) => shopApiData.onlinePayment(tenantId), local: webPayments, guestCheckoutOn: (tenantId) => sanitizePayment(settingsFor(tenantId).get('shopPayment')).guestCheckout }),
    } : {
      accounts: shopAccounts, data: storefrontData, itemImages: itemImageStore, itemDocuments: itemDocumentStore,
      orders: webOrders, orderMail: webOrderMail, orderInvoices: webOrderInvoices, orderSlips, returns: webReturns, guestOrders, quoteRequests, payments: webPayments,
      contact: createContact({ settingsFor: (id) => settingsFor(id), mailerFor, mailBody }),
      onContact: (req, subject) => audit(req, 'webshop_contactbericht', { onderwerp: subject }, null, tenant.id),
    }),
    ...(shopApi ? apiInsights : { stockAlerts, searchMisses, funnel }),
    featureOn: (id) => ModuleTools.isOn(moduleFlagsOf(tenant.id), id),
    vies, captcha, captchaGate,
    onOrder: (req, order) => audit(req, 'webshop_bestelling_geplaatst', { number: order.number, total: order.total, ...(order.guest ? { gast: true } : {}) }, order.userId, tenant.id),
    onQuoteRequest: (req, quote, viewer, mailed) => audit(req, 'webshop_offerte_aangevraagd', { number: quote.number, mailed: Boolean(mailed) }, viewer.id, tenant.id),
    onGuestAccount: (req, order, user) => audit(req, 'webshop_gastbestelling_gekoppeld', { number: order.number }, user.id, tenant.id),
    onReturn: (req, record) => audit(req, 'webshop_retour_aangevraagd', { number: record.number }, record.userId, tenant.id),
    onSlip: (req, order, action) => audit(req, `webshop_pakbon_${action}`, { number: order.number }, order.userId, tenant.id),
    // Een beheerder van de hoofdorganisatie bekijkt het concept met ?voorbeeld=1.
    previewAllowed: (req) => {
      const user = identify(req);
      return Boolean(user) && Roles.can(user, 'beheer') && user.tenant_id === tenant.id;
    },
  });

  // Scripts, stylesheets, lettertypen en afbeeldingen (geen HTML, geen API).
  const STATIC_ASSET = /\.(js|css|png|jpe?g|svg|webp|gif|ico|woff2?|map|json|traineddata(\.gz)?|wasm)$/i;
  app.use((req, res, next) => {
    const asset = (req.method === 'GET' || req.method === 'HEAD') && !isApiPath(req.path) && STATIC_ASSET.test(req.path);
    const authenticated = asset ? auth.isAuthenticatedForAsset(req) : auth.isAuthenticated(req);
    if (authenticated || (guestsAllowed() && !needsSetup()) || isPublicAsset(req) || isPublicPlanner(req)) return next();
    if (req.method !== 'GET' && req.method !== 'HEAD') return res.status(401).end();
    res.status(401);
    res.setHeader('Cache-Control', 'no-store');
    sendAuthPage(res, needsSetup() ? SETUP_PAGE : LOGIN_PAGE);
  });

  // Het actieve kleurthema als stylesheet (na brand.css op elke pagina). Ook
  // zonder inloggen bereikbaar: dan het thema van de hoofdtenant.
  app.get('/shared/theme.css', (req, res) => {
    identify(req);
    res.setHeader('Cache-Control', 'no-cache');
    res.type('css').send(`/* Kleurthema (Beheer > Kleuren). */\n${Theme.css(themeFor(req.tenantId))}`);
  });

  /**
   * Startpagina uit Mijn profiel (voorkeur startPage) als module-URL
   * ('planning/'), alleen als die module er voor deze gebruiker is. Het
   * dashboard krijgt hem mee in de pagina; shared/common.js gaat er de eerste
   * keer in een tabblad meteen heen, zonder het overzicht eerst op te bouwen.
   * @param {object} req Het verzoek.
   * @returns {string|null} De module-URL, of null.
   */
  function startPageOf(req) {
    const user = identify(req);
    if (!user || user.kind !== 'account' || user.impersonation) return null;
    const id = preferencesOf(user).startPage;
    const startModule = id && MODULES.find((candidate) => candidate.id === id && candidate.status === 'actief' && candidate.href);
    if (!startModule || !/^[a-z0-9-]+\/$/.test(startModule.href)) return null;
    const rights = Roles.rightsOf(user);
    if (startModule.right && ![].concat(startModule.right).some((right) => rights.includes(right))) return null;
    if (!ModuleTools.isOn(moduleFlagsOf(req.tenantId), startModule.id)) return null;
    return startModule.href;
  }

  // Eigen wachtwoord wijzigen (ingelogd met een account).
  app.get('/wachtwoord', (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    identify(req);
    sendAuthPage(res, PASSWORD_PAGE, req.tenantId);
  });

  // no-cache: de browser controleert bij elke start of er een nieuwe versie is
  // (na een update meteen de nieuwe planner, zonder harde refresh).
  // redirect: false -- express zou `/beregening` absoluut doorsturen naar
  // `/beregening/`, wat achter een proxy met een padprefix buiten de app
  // uitkomt; dat doen we hieronder zelf, relatief.
  // Pagina's zelf (map met index.html of een .html-bestand) met geversioneerde
  // verwijzingen naar CSS en JS; overige bestanden via express.static.
  app.get(/(\/|\.html)$/, (req, res, next) => {
    const rel = req.path.endsWith('/') ? `${req.path}index.html` : req.path;
    const file = path.join(FRONTEND_DIR, rel);
    if (!file.startsWith(FRONTEND_DIR + path.sep)) return next();
    const start = rel === '/index.html' ? startPageOf(req) : null;
    const head = start ? `<meta name="aquatech-start" content="${start}">` : '';
    fs.stat(file, (err, st) => (err || !st.isFile() ? next() : sendPage(res, file, version, head)));
  });
  app.use(express.static(FRONTEND_DIR, { index: 'index.html', redirect: false, setHeaders: staticHeaders(version) }));

  // Elke map in de frontend met een eigen index.html is een module van het
  // dashboard (zie frontend/dashboard/modules.js). De doorverwijzing naar de
  // module-URL met slash is relatief ("beregening/", niet "/beregening/"), zodat
  // de app ook onder een padprefix achter een reverse proxy werkt.
  // Oude adressen van Voorraadbeheer (module hernoemd naar Artikelen in 1.4.0):
  // `voorraad`, `voorraad/` en `voorraad/…` gaan relatief door naar `artikelen/…`.
  app.get(/^\/voorraad(\/.*)?$/, (req, res, next) => {
    const rest = req.path.slice('/voorraad'.length).replace(/\/index\.html$/, '/');
    if (/\.[a-z0-9]+$/i.test(rest)) return next();
    const qs = req.originalUrl.slice(req.path.length);
    const target = rest === '' ? 'artikelen/' : `${'../'.repeat((rest.match(/\//g) || []).length)}artikelen${rest}`;
    return res.redirect(302, `${target}${qs}`);
  });

  app.get('*', (req, res) => {
    const segs = req.path.split('/').filter(Boolean);
    const mod = segs.length && isModule(segs[0]) ? segs[0] : null;
    if (mod && segs.length === 1 && !req.path.endsWith('/')) {
      const qs = req.originalUrl.slice(req.path.length);
      return res.redirect(302, `${mod}/${qs}`);
    }
    // Elk ander pad dat geen bestand is: de module zelf, of anders het dashboard.
    sendPage(res, path.join(FRONTEND_DIR, mod || '', 'index.html'), version);
  });

  app.use(errorReport.handler);

  app.locals.settings = settings;
  app.locals.settingsFor = settingsFor;
  /**
   * Is er al een beheerder met een eigen account?
   * @returns {boolean} true als het instelscherm niet meer nodig is.
   */
  app.locals.hasAdminAccount = () => !needsSetup();
  app.locals.setupCode = installCode;
  /**
   * Alle omgevingen: elke live-tenant met zijn testomgevingen.
   * @returns {object[]} De tenants.
   */
  const allEnvironments = () => store.listTenants().flatMap((live) => [live, ...live.environments]);
  /**
   * De ids van alle omgevingen.
   * @returns {string[]} De ids.
   */
  const allEnvironmentIds = () => allEnvironments().map((environment) => environment.id);
  /**
   * Onderhoud (elk uur vanuit main): bewaartermijnen toepassen, per tenant en
   * testomgeving met de eigen bewaartermijnen.
   * @returns {Object<string, number>} Aantal opgeruimde regels per soort.
   */
  app.locals.maintenance = () => {
    app.locals.pruneLoginFailures();
    /** @type {Object<string, number>} */
    const total = {};
    for (const environment of allEnvironments()) {
      try {
        const environmentSettings = settingsFor(environment.id);
        const removed = store.applyRetention(environment.id, { ipDays: environmentSettings.get('ipRetentionDays'), auditDays: environmentSettings.get('auditRetentionDays') });
        removed.appLogs = appLog.prune(environment.id, environmentSettings.get('logRetentionDays'), environmentSettings.get('logErrorRetentionDays'));
        removed.aiUsage = aiUsage.prune(environment.id, environmentSettings.get('auditRetentionDays'));
        removed.drawings = store.purgeStaleDrawings(environment.id, DRAWING_RETENTION_DAYS);
        removed.guests = store.purgeStaleGuests(environment.id, GUEST_RETENTION_DAYS);
        removed.accountTokens = accountTokens.purgeExpired(environment.id);
        removed.vismaLog = vismaLog.prune(environment.id, environmentSettings.get('auditRetentionDays'));
        removed.oauthGrants = oauthGrants.purge(environment.id);
        for (const [kind, count] of Object.entries(removed)) total[kind] = (total[kind] || 0) + count;
      } catch (error) {
        // Eén omgeving die faalt mag het opruimen van de andere niet stoppen.
        console.error(`Onderhoud bewaartermijnen mislukt voor omgeving ${environment.id}:`, error.message);
      }
    }
    return total;
  };
  /**
   * Webshop: alle omgevingen met terugschrijven aan (elke 10 minuten vanuit main).
   * @returns {Promise<*>} Uitkomst per omgeving.
   */
  app.locals.shopSyncAll = () => shopSync.runAll(allEnvironmentIds());
  app.locals.shopSync = shopSync;
  /**
   * Webshopbestellingen als factuur: alle omgevingen waar dat aan staat.
   * @returns {Promise<*>} Uitkomst per omgeving.
   */
  app.locals.shopOrdersAll = () => shopOrders.runAll(allEnvironmentIds());
  app.locals.shopOrders = shopOrders;
  /**
   * Visma: omgevingen met automatisch doorsturen aan (vangnet naast het doorsturen direct na definitief).
   * @returns {Promise<*>} Uitkomst per omgeving.
   */
  app.locals.vismaAll = () => visma.runAll(allEnvironmentIds().filter((id) => ModuleTools.isOn(moduleFlagsOf(id), 'visma')));
  app.locals.visma = visma;
  // Seizoensherinneringen (season-reminders.js). Alleen klanten die in de
  // omgeving zelf wonen: een testomgeving mailt dus alleen haar testaccounts,
  // nooit echte klanten van de live-tenant.
  const seasonReminders = createSeasonReminderRunner(seasonReminderStore, {
    settingsFor: (id) => settingsFor(id), mailerFor, userTenantsOf: (id) => [id],
    // Zonder klantportaal (module uit) is er niets om naar te verwijzen: dan ook geen herinneringen.
    enabled: (id) => ModuleTools.isOn(moduleFlagsOf(id), 'portaal'),
  });
  /**
   * Seizoensherinneringen in alle actieve omgevingen versturen (elk uur vanuit main).
   * @param {Date} [today] De dag (tests).
   * @returns {Promise<object>} Aantallen per omgeving.
   */
  app.locals.seasonRemindersAll = async (today) => {
    // Uit één lijst (geen query per omgeving): een uitgeschakelde organisatie slaat ook haar testomgevingen over.
    const activeIds = inScopeOnly(store.listTenants()).filter((live) => !live.disabled)
      .flatMap((live) => [live, ...live.environments.filter((environment) => !environment.disabled)])
      .map((environment) => environment.id);
    return seasonReminders.runAll(activeIds, today);
  };
  // Betalingsherinneringen en aanmaningen voor vervallen facturen (payment-reminders.js), alleen in omgevingen met de module Facturen aan.
  const paymentReminders = createPaymentReminderRunner(paymentReminderStore, {
    invoices: invoiceStore, sender: invoiceSender, settingsFor: (id) => settingsFor(id), mailerFor, mailBody, userTenantsOf: (id) => [id],
    enabled: (id) => ModuleTools.isOn(moduleFlagsOf(id), 'facturen'),
  });
  /**
   * Betalingsherinneringen in alle actieve omgevingen versturen (elk uur vanuit main).
   * @param {string} [today] De dag als JJJJ-MM-DD (tests).
   * @returns {Promise<object>} Aantallen per omgeving.
   */
  app.locals.paymentRemindersAll = async (today) => {
    const activeIds = inScopeOnly(store.listTenants()).filter((live) => !live.disabled)
      .flatMap((live) => [live, ...live.environments.filter((environment) => !environment.disabled)])
      .map((environment) => environment.id);
    return paymentReminders.runAll(activeIds, today);
  };
  // Offerte-opvolging (quote-follow-up.js): herinnering aan klanten die niet op een gemailde offerte reageren.
  const quoteFollowUp = createQuoteFollowUpRunner(quoteStore, {
    settingsFor: (id) => settingsFor(id), mailerFor,
    audit: (entry) => store.audit(entry),
    enabled: (id) => ModuleTools.isOn(moduleFlagsOf(id), 'offertes'),
  });
  /**
   * Offerte-opvolging in alle actieve omgevingen versturen (elk uur vanuit main).
   * @param {Date} [now] Het moment (tests).
   * @returns {Promise<object>} Aantallen per omgeving.
   */
  app.locals.quoteFollowUpAll = async (now) => {
    const activeIds = inScopeOnly(store.listTenants()).filter((live) => !live.disabled)
      .flatMap((live) => [live, ...live.environments.filter((environment) => !environment.disabled)])
      .map((environment) => environment.id);
    return quoteFollowUp.runAll(activeIds, now);
  };
  // Inkooporders, ook voor de uurlijkse bestelvoorstellen hieronder (tests kunnen autoPropose hier vervangen).
  app.locals.purchaseOrders = purchaseOrderStore;
  /**
   * Automatische bestelvoorstellen (elk uur vanuit main en kort na het opstarten): per actieve omgeving waar de instelling
   * en de module Artikelen aan staan, werkt `purchaseOrders.autoPropose` de concept-inkooporders met herkomst 'voorstel'
   * bij. Er wordt nooit besteld: de beheerder keurt een voorstel zelf goed. Een fout in één omgeving stopt de rest niet.
   * @returns {Promise<object>} Per omgeving met een wijziging (of een fout) de samenvatting van autoPropose.
   */
  app.locals.purchaseProposalsAll = () => asSystem(async () => {
    const purchaseOrders = app.locals.purchaseOrders;
    if (!purchaseOrders || typeof purchaseOrders.autoPropose !== 'function') return {};
    // Zelfde lijst als de seizoensherinneringen: een uitgeschakelde organisatie slaat ook haar testomgevingen over.
    const activeIds = inScopeOnly(store.listTenants()).filter((live) => !live.disabled)
      .flatMap((live) => [live, ...live.environments.filter((environment) => !environment.disabled)])
      .map((environment) => environment.id);
    const summary = {};
    for (const tenantId of activeIds) {
      if (!proposalsEnabled(tenantId)) continue;
      try {
        const result = (await purchaseOrders.autoPropose(tenantId)) || {};
        const changes = ['created', 'updated', 'removed'].reduce((sum, key) => sum + (Array.isArray(result[key]) ? result[key].length : Number(result[key]) || 0), 0);
        if (changes) summary[tenantId] = result;
      } catch (error) {
        console.error(`Bestelvoorstellen voor omgeving ${tenantId} mislukt:`, error.message);
        summary[tenantId] = { error: error.message };
      }
    }
    return summary;
  });
  /**
   * Hervat na een herstart van de server de achtergrondtaken met AI (omschrijvingen in bulk, Past bij) die liepen: ze staan in de instelling
   * `backgroundJobs` en gaan verder met wat nog aan de beurt is. Een omgeving zonder bewaarde taak doet niets; een fout in één omgeving stopt de rest niet.
   * @returns {Promise<string[]>} De hervatte taken als "soort|omgeving".
   */
  app.locals.resumeBackgroundJobs = () => asSystem(async () => {
    const resumed = [];
    const activeIds = inScopeOnly(store.listTenants()).filter((live) => !live.disabled)
      .flatMap((live) => [live, ...live.environments.filter((environment) => !environment.disabled)])
      .map((environment) => environment.id);
    for (const tenantId of activeIds) {
      try {
        const saved = sanitizeBackgroundJobs(settingsFor(tenantId).get('backgroundJobs'));
        if (saved.omschrijvingen && app.locals.resumeItemTextJob(tenantId, saved.omschrijvingen)) resumed.push(`omschrijvingen|${tenantId}`);
        if (saved.pastbij && app.locals.resumeRelatedJob(tenantId, saved.pastbij)) resumed.push(`pastbij|${tenantId}`);
      } catch (error) {
        console.error(`Achtergrondtaak hervatten voor omgeving ${tenantId} mislukt:`, error.message);
      }
    }
    return resumed;
  });
  /**
   * Voert de klaargezette prijzen van prijslijsten door die vandaag of eerder ingaan (TAK-0015), in elke actieve omgeving.
   * @returns {Promise<object>} Per omgeving het aantal doorgevoerde prijzen.
   */
  app.locals.supplierPricesDueAll = () => asSystem(async () => {
    const activeIds = inScopeOnly(store.listTenants()).filter((live) => !live.disabled)
      .flatMap((live) => [live, ...live.environments.filter((environment) => !environment.disabled)])
      .map((environment) => environment.id);
    const summary = {};
    for (const tenantId of activeIds) {
      try {
        const applied = applyDueSupplierPrices({ stock: stockStore, suppliers: supplierStore, tenantId });
        if (applied) summary[tenantId] = applied;
      } catch (error) {
        console.error(`Klaargezette leveranciersprijzen voor omgeving ${tenantId} mislukt:`, error.message);
      }
    }
    return summary;
  });
  /**
   * Zet de verkoopprijs van artikelen met prijs volgens factor goed in elke actieve omgeving (vangt wijzigingen van leverancier,
   * categorie of webshopmenu en oude open prijsvoorstellen op); elke wijziging staat in het auditlog.
   * @returns {Promise<object>} Per omgeving het aantal bijgewerkte prijzen.
   */
  app.locals.pricesRefreshAll = () => asSystem(async () => {
    const activeIds = inScopeOnly(store.listTenants()).filter((live) => !live.disabled)
      .flatMap((live) => [live, ...live.environments.filter((environment) => !environment.disabled)])
      .map((environment) => environment.id);
    const summary = {};
    for (const tenantId of activeIds) {
      try {
        const changed = priceFactorStore.repriceAll(tenantId, null, 'onderhoud');
        if (changed) summary[tenantId] = changed;
      } catch (error) {
        console.error(`Verkoopprijzen bijwerken voor omgeving ${tenantId} mislukt:`, error.message);
      }
    }
    return summary;
  });
  /**
   * Werkt de WordPress-orderhistorie bij voor omgevingen waar dat aan staat (alleen lezen uit WordPress, uurlijks vanuit het onderhoud).
   * @returns {Promise<object>} Uitkomst per omgeving.
   */
  app.locals.wpOrderHistoryAll = () => asSystem(() => wpOrderHistory.runAll(allEnvironmentIds().filter((tenantId) => ModuleTools.isOn(moduleFlagsOf(tenantId), 'gerelateerde-artikelen'))));
  /**
   * Berekent "vaak samen besteld" opnieuw voor elke actieve omgeving waar de module Artikelen en het onderdeel gerelateerde artikelen aan staan.
   * @returns {Promise<object>} Per omgeving het aantal artikelen en paren.
   */
  app.locals.relatedTogetherAll = () => asSystem(async () => {
    const activeIds = inScopeOnly(store.listTenants()).filter((live) => !live.disabled)
      .flatMap((live) => [live, ...live.environments.filter((environment) => !environment.disabled)])
      .map((environment) => environment.id);
    const summary = {};
    for (const tenantId of activeIds) {
      if (!ModuleTools.isOn(moduleFlagsOf(tenantId), 'gerelateerde-artikelen')) continue;
      try {
        summary[tenantId] = relatedStore.refreshTogether(tenantId);
      } catch (error) {
        console.error(`Vaak samen besteld voor omgeving ${tenantId} mislukt:`, error.message);
      }
    }
    return summary;
  });
  /**
   * Automatische back-up als de nieuwste ouder is dan een dag.
   * @returns {Promise<object|null>} De back-up, of null als het niet nodig was.
   */
  app.locals.backupIfDue = async () => {
    if (!backupDir || settings.get('backupKeepDays') === 0) return null;
    const newest = backups.listBackups(backupDir)[0];
    if (newest && Date.now() - Date.parse(newest.createdAt) < 23 * 3600 * 1000) return null;
    return runBackup();
  };
  /**
   * Zet back-ups die nog niet op Google Drive staan alsnog daarheen (elk uur, ook na een eerdere fout).
   * @returns {Promise<object>} Zie driveBackup.sync.
   */
  app.locals.driveBackupSync = () => driveBackup.sync({ source: 'automatisch' });
  // De controles van de bewaking; elke ontbrekende afhankelijkheid slaat zijn controle over.
  createMonitoringChecks({
    db: database, settingsFor: (id) => settingsFor(id), dataDir: env.DATA_DIR || (backupDir ? path.dirname(backupDir) : ''), backupDir,
    trustedProxiesSet: () => Boolean(String(process.env.TRUSTED_PROXIES || '').trim()),
    listBackups: backups.listBackups, systemUpdate, driveBackup, restoreTest, walArchive, driveRestoreTest, errorCounter, mailerFor,
    mollie: createMollie(mollieFetch ? { fetchImpl: mollieFetch } : {}), visma, shop: shopStore,
    tenantIsolation: { rlsOn: () => Boolean(database.tenantRls), multitenancyOn },
  }).forEach((check) => monitor.register(check));
  /**
   * Voert de controles van de bewaking uit die aan de beurt zijn (elke 5 minuten vanuit main) en ruimt oude incidenten op.
   * @returns {Promise<object>} Zie monitor.runAll.
   */
  app.locals.monitorRun = async () => {
    const out = await monitor.runAll({});
    for (const environment of allEnvironments()) monitor.prune(environment.id, settingsFor(environment.id).get('auditRetentionDays'));
    return out;
  };
  return app;
}

if (require.main === module) {
  // Omgevingsvariabelen controleren (H-19): een foute waarde stopt het opstarten (fataal) of komt als waarschuwing in het log.
  const configCheck = readConfig(process.env);
  for (const problem of configCheck.problems) console[problem.fatal ? 'error' : 'warn'](`Omgevingsvariabele ${problem.name} ${problem.message}`);
  if (configCheck.problems.some((problem) => problem.fatal)) process.exit(1);
  console.log(describeConfig(process.env));
  const dataDir = process.env.DATA_DIR || path.join(__dirname, '..', '..', '..', 'data');
  fs.mkdirSync(dataDir, { recursive: true });
  dropPrivileges(dataDir);
  const secret = loadOrCreateSecret(dataDir);
  const master = loadOrCreateMasterKey(dataDir);
  console.log(`Hoofdsleutel voor versleuteling: ${master.source}`);
  const port = Number(process.env.PORT) || 3300;
  const db = openDatabase();
  console.log(`Database: PostgreSQL (schema ${db.schema})`);
  const backupDir = process.env.BACKUP_DIR || path.join(dataDir, 'backups');
  const app = createApp({ secret, db, env: process.env, vault: createVault(master.key), backupDir, backupInChild: true });
  const { settings, slowLog } = app.locals;
  // Elke externe aanroep telt mee bij het verzoek dat hem deed; stilstand van de hoofdthread komt in het log van trage verzoeken.
  globalThis.fetch = timedFetch(globalThis.fetch);
  slowLog.startStallWatch();

  if (!app.locals.hasAdminAccount()) {
    console.log('Nog geen beheerder: open de app in de browser en maak het eerste beheerdersaccount aan.');
    if (!settings.get('accessCode')) console.log(`Installatiecode voor het eerste beheerdersaccount: ${app.locals.setupCode}`);
  }
  /**
   * Werkt de automatische bestelvoorstellen bij en logt alleen als er iets veranderde (of misging). Niet tijdens een
   * systeemupdate.
   * @returns {Promise<void>}
   */
  const runPurchaseProposals = () => (app.locals.systemUpdate.maintenance().active ? Promise.resolve() : slowLog.trackTask('bestelvoorstellen', () => app.locals.purchaseProposalsAll()))
    .then((changed) => { if (changed && Object.keys(changed).length) console.log(`Bestelvoorstellen bijgewerkt: ${JSON.stringify(changed)}`); })
    .catch((error) => console.error('Bestelvoorstellen bijwerken mislukt:', error.message));
  /**
   * Bewaartermijnen toepassen en zo nodig een back-up maken (elk uur).
   * @returns {void}
   */
  const runMaintenance = () => {
    // Tijdens een systeemupdate niets op de achtergrond; de volgende ronde (na de update) haalt het in.
    if (app.locals.systemUpdate.maintenance().active) return;
    try {
      const removed = slowLog.trackTask('onderhoud bewaartermijnen', () => app.locals.maintenance());
      const total = Object.values(removed).reduce((sum, count) => sum + count, 0);
      if (total) console.log(`Bewaartermijnen toegepast: ${JSON.stringify(removed)}`);
    } catch (err) {
      console.error('Onderhoud mislukt:', err);
    }
    try {
      // Resten van een afgebroken back-up, terugzetten of hersteltest (onversleutelde kopieën, tijdelijke schema's) opruimen (audit B-01).
      const leftovers = backupDir ? backups.sweepLeftovers(backupDir) : [];
      const schemas = slowLog.trackTask('tijdelijke schema\'s opruimen', () => dropStaleScratch(db));
      if (leftovers.length || schemas.length) console.log(`Achtergebleven tijdelijke bestanden gewist: ${leftovers.length}, tijdelijke schema's verwijderd: ${schemas.length}`);
    } catch (error) {
      console.error('Tijdelijke resten opruimen mislukt:', error.message);
    }
    try {
      const freed = slowLog.trackTask('reserveringen vrijgeven', () => app.locals.webOrdersRelease());
      if (freed.released) console.log(`Reserveringen van webshopbestellingen op rekening vrijgegeven: ${freed.released}`);
    } catch (error) {
      console.error('Reserveringen van webshopbestellingen vrijgeven mislukt:', error.message);
    }
    slowLog.trackTask('onbetaalde bestellingen laten vervallen', () => app.locals.webPaymentsExpire())
      .then((out) => { if (out.expired) console.log(`Onbetaalde webshopbestellingen vervallen: ${out.expired}`); })
      .catch((error) => console.error('Onbetaalde webshopbestellingen laten vervallen mislukt:', error.message));
    slowLog.trackTask('betalingsherinneringen', () => app.locals.webPaymentsRemind())
      .then((out) => { if (out.sent) console.log(`Betalingsherinneringen verstuurd: ${out.sent}`); })
      .catch((error) => console.error('Betalingsherinneringen mislukt:', error.message));
    slowLog.trackTask('voorraadmeldingen', () => app.locals.stockAlertsRun())
      .then((out) => { if (out.sent || out.purged) console.log(`Voorraadmeldingen: ${out.sent} verstuurd, ${out.purged} verlopen`); })
      .catch((error) => console.error('Voorraadmeldingen mislukt:', error.message));
    slowLog.trackTask('oude funneltellingen', async () => app.locals.funnelPurge())
      .catch((error) => console.error('Oude funneltellingen wissen mislukt:', error.message));
    slowLog.trackTask('oude zoektermen', async () => app.locals.searchMissesPurge())
      .catch((error) => console.error('Oude zoektermen wissen mislukt:', error.message));
    slowLog.trackTask('betalingsherinneringen facturen', () => app.locals.paymentRemindersAll())
      .then((sent) => { if (Object.keys(sent).length) console.log(`Betalingsherinneringen facturen: ${JSON.stringify(sent)}`); })
      .catch((error) => console.error('Betalingsherinneringen facturen mislukt:', error.message));
    slowLog.trackTask('seizoensherinneringen', () => app.locals.seasonRemindersAll())
      .then((sent) => { if (Object.keys(sent).length) console.log(`Seizoensherinneringen: ${JSON.stringify(sent)}`); })
      .catch((error) => console.error('Seizoensherinneringen mislukt:', error.message));
    slowLog.trackTask('offerte-opvolging', () => app.locals.quoteFollowUpAll())
      .then((sent) => { if (Object.keys(sent).length) console.log(`Offerte-opvolging: ${JSON.stringify(sent)}`); })
      .catch((error) => console.error('Offerte-opvolging mislukt:', error.message));
    slowLog.trackTask('klaargezette leveranciersprijzen', () => app.locals.supplierPricesDueAll())
      .then((applied) => { if (applied && Object.keys(applied).length) console.log(`Leveranciersprijzen doorgevoerd: ${JSON.stringify(applied)}`); })
      .catch((error) => console.error('Klaargezette leveranciersprijzen doorvoeren mislukt:', error.message));
    slowLog.trackTask('verkoopprijzen volgens factor', () => app.locals.pricesRefreshAll())
      .then((changed) => { if (changed && Object.keys(changed).length) console.log(`Verkoopprijzen automatisch bijgewerkt: ${JSON.stringify(changed)}`); })
      .catch((error) => console.error('Verkoopprijzen bijwerken mislukt:', error.message));
    slowLog.trackTask('WordPress-orders ophalen', () => app.locals.wpOrderHistoryAll())
      .catch((error) => console.error('WordPress-orders ophalen mislukt:', error.message))
      .then(() => slowLog.trackTask('vaak samen besteld', () => app.locals.relatedTogetherAll()))
      .catch((error) => console.error('Vaak samen besteld berekenen mislukt:', error.message));
    // Een halve minuut later, zodat de server bij het opstarten eerst luistert (niet blokkerend).
    setTimeout(runPurchaseProposals, 30 * 1000).unref();
    slowLog.trackTask('back-up', () => app.locals.backupIfDue())
      .then((backup) => { if (backup) console.log(`Versleutelde back-up gemaakt: ${backup.name} (${backup.size} bytes) in ${backupDir}`); })
      .catch((err) => console.error('Back-up mislukt:', err.message))
      .then(() => slowLog.trackTask('back-up naar Google Drive', () => app.locals.driveBackupSync()))
      .then((out) => { if (out && out.uploaded.length) console.log(`Back-ups naar Google Drive: ${out.uploaded.join(', ')}`); })
      .catch((err) => console.error('Back-up naar Google Drive mislukt:', err.message))
      .then(() => slowLog.trackTask('hersteltest Google Drive', () => app.locals.driveRestoreTest.tick()))
      .catch((err) => console.error('Hersteltest Google Drive mislukt:', err.message));
  };
  runMaintenance();
  setInterval(runMaintenance, 60 * 60 * 1000).unref();
  app.locals.shopApiWarm();
  setInterval(() => { app.locals.shopApiWarm(); }, 20 * 1000).unref();
  setInterval(() => {
    if (app.locals.systemUpdate.maintenance().active) return;
    slowLog.trackTask('uitgaande mail opnieuw proberen', () => app.locals.mailOutboxRun())
      .then((out) => { if (out.sent || out.failed) console.log(`Uitgaande mail: ${out.sent} alsnog verstuurd, ${out.failed} definitief mislukt`); })
      .catch((error) => console.error('Uitgaande mail opnieuw proberen mislukt:', error.message));
  }, 5 * 60 * 1000).unref();
  // Een achtergrondtaak met AI die liep toen de server stopte (update, herstart) gaat na een halve minuut vanzelf verder; tijdens een update later opnieuw proberen.
  /**
   * Hervat de bewaarde achtergrondtaken, of probeert het over een minuut opnieuw als er een systeemupdate loopt.
   * @returns {void}
   */
  const resumeJobs = () => {
    if (app.locals.systemUpdate.maintenance().active) { setTimeout(resumeJobs, 60 * 1000).unref(); return; }
    slowLog.trackTask('achtergrondtaken hervatten', () => app.locals.resumeBackgroundJobs())
      .then((resumed) => { if (resumed && resumed.length) console.log(`Achtergrondtaken hervat: ${resumed.join(', ')}`); })
      .catch((error) => console.error('Achtergrondtaken hervatten mislukt:', error.message));
  };
  setTimeout(resumeJobs, 30 * 1000).unref();
  // Bewaking: elke 5 minuten (de monitor slaat zelf de eerste twee minuten na het starten en onderhoudsmodus over).
  setInterval(() => (app.locals.systemUpdate.maintenance().active ? Promise.resolve() : slowLog.trackTask('bewaking', () => app.locals.monitorRun())
    .catch((error) => console.error('Bewaking mislukt:', error.message))), 5 * 60 * 1000).unref();
  // Voorraad van onbetaalde online bestellingen vrijgeven: elke 5 minuten, zodat de korte betaaltijd van een half uur ook echt kort is (B-13).
  setInterval(() => (app.locals.systemUpdate.maintenance().active ? Promise.resolve() : slowLog.trackTask('voorraad onbetaalde bestellingen', () => app.locals.webPaymentsRelease())
    .then((out) => { if (out && out.released) console.log(`Voorraad van onbetaalde online bestellingen vrijgegeven: ${out.released}`); })
    .catch((error) => console.error('Voorraad van onbetaalde bestellingen vrijgeven mislukt:', error.message))), 5 * 60 * 1000).unref();
  // Eerst prijs en voorraad, daarna de bestellingen (dan is de verkoop al afgeboekt).
  try {
    app.locals.recordSystemUpdate();
  } catch (error) {
    console.error('Afgeronde systeemupdate vastleggen mislukt:', error.message);
  }
  setInterval(() => (app.locals.systemUpdate.maintenance().active ? Promise.resolve() : slowLog.trackTask('webshopsynchronisatie', () => app.locals.shopSyncAll())
    .catch((err) => console.error('Webshopsynchronisatie mislukt:', err.message))
    .then(() => slowLog.trackTask('webshopbestellingen ophalen', () => app.locals.shopOrdersAll()))
    .catch((err) => console.error('Webshopbestellingen ophalen mislukt:', err.message))
    .then(() => slowLog.trackTask('doorsturen naar Visma', () => app.locals.vismaAll()))
    .catch((err) => console.error('Doorsturen naar Visma mislukt:', err.message))), 10 * 60 * 1000).unref();
  if (!settings.get('anthropicApiKey')) console.log('Geen API-sleutel ingesteld: automatisch herkennen met AI staat uit (tekenen, lokale herkenning en de toverstaf werken wel).');

  const server = app.listen(port, () => {
    console.log(`Aquatech ${readVersion()} luistert op poort ${port}`);
    // Na het starten de belangrijkste shoppagina's alvast opvragen, zodat de eerste bezoeker niet op een koude cache wacht.
    if (process.env.WARM_UP !== '0') {
      setTimeout(() => warmShop({ baseUrl: `http://127.0.0.1:${port}`, log: (message) => console.warn(message) })
        .then((visited) => { if (visited.length) console.log(`Webshop opgewarmd: ${visited.length} pagina's`); })
        .catch((error) => console.warn('Opwarmen van de webshop mislukt:', error.message)), 2000).unref();
    }
  });
  // Vangnet voor niet-afgevangen fouten in timers en achtergrondtaken (T-14): logboek + Bewaking, uitzondering stopt gecontroleerd.
  installProcessGuard({ appLog: app.locals.appLog, errorCounter, server });
  // Netjes stoppen bij `docker stop` (SIGTERM) in plaats van na 10 s geforceerd.
  for (const sig of ['SIGTERM', 'SIGINT']) {
    process.on(sig, () => {
      server.close(() => {
        try { app.locals.appLog.stop(); } catch { /* het logboek mag het afsluiten niet breken */ }
        try { db.close(); } catch { /* al dicht */ }
        process.exit(0);
      });
      setTimeout(() => process.exit(0), 5000).unref();
    });
  }
}

/**
 * Draait de container als root, dan krijgt de gewone gebruiker `node` de
 * datamap en gaat het proces als die gebruiker verder: een lek in de app
 * geeft dan geen rootrechten in de container. RUN_AS_ROOT=1 slaat dit over.
 * @param {string} dataDir De datamap.
 * @returns {void}
 */
function dropPrivileges(dataDir) {
  if (typeof process.getuid !== 'function' || process.getuid() !== 0 || process.env.RUN_AS_ROOT === '1') return;
  const uid = Number(process.env.APP_UID) || 1000;
  const gid = Number(process.env.APP_GID) || 1000;
  try {
    /**
     * Geeft een bestand of map (met alles erin) aan de gewone gebruiker.
     * @param {string} target Pad van het bestand of de map.
     * @returns {void}
     */
    const walk = (target) => {
      fs.lchownSync(target, uid, gid);
      if (fs.lstatSync(target).isDirectory()) for (const entry of fs.readdirSync(target)) walk(path.join(target, entry));
    };
    walk(dataDir);
    fs.chmodSync(dataDir, 0o700);
    process.setgid(gid);
    process.setuid(uid);
    console.log(`Draait als gebruiker ${uid} (geen root).`);
  } catch (err) {
    console.warn(`Kon niet overschakelen naar een gewone gebruiker (${err.code || err.message}); draait als root.`);
  }
}

module.exports = { versionAssets, createApp, FRONTEND_DIR };
