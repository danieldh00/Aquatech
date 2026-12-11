const { transaction } = require('../database/db');
const { createVault } = require('../beveiliging/vault');
const { sanitizeProfile } = require('../verkoop/quotes');
const { sanitizeMail } = require('./mailer');
const { sanitizeAppAddress } = require('./app-address');
const { sanitizeShop } = require('../webshop/woocommerce');
const { sanitizeShipping } = require('../webshop/shipping');
const { sanitizePayment } = require('../webshop/mollie');
const { sanitizeDpd } = require('../webshop/dpd');
const { sanitizeBackgroundJobs } = require('../artikelen/background-jobs');
const { sanitizeAnalytics, sanitizeClarity } = require('../webshop/shop-analytics');
const { sanitizeSeoSettings } = require('../webshop/seo');
const { sanitizeCaptcha } = require('../beveiliging/captcha');
const { sanitizeOutsourcing } = require('../uitvoering/outsourcing');
const { sanitizeInvoicing } = require('../verkoop/invoices');
const { sanitizeSeasonReminders } = require('../uitvoering/season-reminders');
const { sanitizePaymentReminders } = require('../verkoop/payment-reminders');
const { sanitizeQuoteFollowUp } = require('../verkoop/quote-follow-up');
const { sanitizeVisma, sanitizeVismaApp } = require('../verkoop/visma');
const { sanitizeDriveBackup, sanitizeDriveState } = require('./drive-backup');
const { sanitizeDriveRestoreTest } = require('./drive-restore-test');
const { sanitizeLabelTemplates } = require('../artikelen/labels');
const { sanitizeQuoteTemplates } = require('../verkoop/quote-templates');
const { sanitizeCategoryDiscounts } = require('../webshop/category-discounts');
const { sanitizeCategoryRules } = require('../webshop/delivery-rules');
const { sanitizePriceFactors } = require('../artikelen/price-factor');
const { sanitizeFreightSettings } = require('../artikelen/freight');
const { sanitizeDocumentLayout } = require('../verkoop/document-layout');
const { sanitizeMailLayout } = require('./mail-layout');
const { sanitizeMonitoring } = require('./monitoring-notify');
const { sanitizeHostTasks } = require('./host-tasks');
const path = require('path');
const { FRONTEND_DIR } = require('../paths');
const Theme = require(path.join(FRONTEND_DIR, 'shared', 'theme.js'));
const AiModels = require(path.join(FRONTEND_DIR, 'shared', 'ai-models.js'));
const { sanitizeDashboardKpis, DEFAULT_SETTING: DEFAULT_DASHBOARD_KPIS } = require('./kpi-catalog');

/**
 * Maakt de instelling voor de automatische werkorder bij akkoord schoon: alleen `enabled` (ja/nee), standaard aan.
 * @param {*} raw De ingevoerde of opgeslagen waarde.
 * @returns {{ enabled: boolean }} De schone instelling.
 */
function sanitizeAutoWorkOrder(raw) {
  // Een omgevingsvariabele (AUTO_WORK_ORDER=0 of false) is een tekst; in de database staat een object.
  if (typeof raw === 'string') return { enabled: !['0', 'false', 'nee', 'uit'].includes(raw.trim().toLowerCase()) };
  const enabled = raw && typeof raw === 'object' && typeof raw.enabled === 'boolean' ? raw.enabled : true;
  return { enabled };
}

/**
 * Maakt de instelling voor de automatische aanbetalingsfactuur schoon: alleen `enabled` (ja/nee); een omgevingsvariabele is tekst.
 * @param {*} raw De ingevoerde of opgeslagen waarde.
 * @returns {{ enabled: boolean }} De schone instelling (standaard aan).
 */
function sanitizeDepositInvoice(raw) {
  if (typeof raw === 'string') return { enabled: !['0', 'false', 'nee', 'uit'].includes(raw.trim().toLowerCase()) };
  return { enabled: raw && typeof raw === 'object' && typeof raw.enabled === 'boolean' ? raw.enabled : true };
}

/**
 * Maakt de instelling voor automatische bestelvoorstellen schoon: alleen `enabled` (ja/nee), al het andere valt weg.
 * Ontbreekt de waarde of is hij geen ja/nee, dan geldt de standaard (aan).
 * @param {*} raw De ingevoerde of opgeslagen waarde.
 * @returns {{ enabled: boolean }} De schone instelling.
 */
function sanitizePurchaseProposals(raw) {
  const enabled = raw && typeof raw === 'object' && typeof raw.enabled === 'boolean' ? raw.enabled : true;
  return { enabled };
}

// App-instellingen, te beheren door beheerders via Beheer > Instellingen. Ze
// staan per tenant in de database (tabel settings) en werken zonder herstart.
//
// Volgorde per instelling: database -> omgevingsvariabele -> standaardwaarde.
// De omgeving (docker-compose/.env) is dus alleen een startwaarde: wat in het
// instellingenscherm is opgeslagen gaat voor.
// Geheimen (API-sleutel, toegangscode) gaan nooit volledig terug naar de browser
// en staan versleuteld in de database (AES-256-GCM, zie vault.js).

const FIELDS = {
  // De toegangscode geeft zonder persoonlijk account volledige beheerrechten: daarom minstens 12 tekens.
  accessCode: { type: 'secret', env: 'ACCESS_CODE', default: '', min: 12 },
  // Zonder toegangscode mogen bezoekers zonder inloggen als gast werken.
  guestAccess: { type: 'bool', env: 'GUEST_ACCESS', default: false },
  // Bezoekers zonder account mogen een tekening maken en ter controle
  // indienen (knop op de inlogpagina, zie drawings.js). Standaard uit: een
  // organisatie zet het zelf aan (T-03, openbaar formulier dat opslag kost).
  drawingRequests: { type: 'bool', default: false },
  // Eigen webshop (webshop/storefront.js): openbare pagina's op /winkel/ met
  // de artikelen uit de voorraad. Standaard uit.
  storefront: { type: 'bool', default: false },
  // Vast kopje Planner in de navigatie van de webshop: een bezoeker maakt dan in
  // een paar velden een klantaccount en gaat door naar de planner.
  shopPlanner: { type: 'bool', default: true },
  // Bestellen in de eigen webshop (winkelwagen, afrekenen op rekening). Standaard uit.
  shopOrdering: { type: 'bool', default: false },
  // Verzending in de webshop: ophalen en DPD met tarieven per land en gewicht (webshop/shipping.js).
  shopShipping: { type: 'object', default: {}, sanitize: sanitizeShipping },
  // Betalen in de webshop (webshop/mollie.js): online betalen via Mollie, op rekening en de bewaartijd van onbetaalde bestellingen; de API-sleutel staat apart en versleuteld.
  shopPayment: { type: 'object', default: {}, sanitize: sanitizePayment },
  // Google Analytics (GA4) in de webshop: aan/uit en meet-ID; stuurt een extern systeem aan, dus alleen live (zie shop-analytics.js).
  shopAnalytics: { type: 'object', default: {}, sanitize: sanitizeAnalytics, liveOnly: true },
  // Microsoft Clarity in de webshop (sessie-inzichten): aan/uit en project-ID; laadt pas na toestemming voor analytisch (zie shop-analytics.js).
  // Standaard uit: elke organisatie vult het eigen project-ID in bij Beheer > Webshop.
  shopClarity: { type: 'object', default: {}, sanitize: sanitizeClarity, liveOnly: true },
  // Vrijgave voor zoekmachines (webshop/seo.js): zolang `indexing` uit staat, krijgt elke pagina noindex en blokkeert robots.txt alles; sitemap en feeds bestaan dan niet. Alleen live.
  shopSeo: { type: 'object', default: {}, sanitize: sanitizeSeoSettings, liveOnly: true },
  // Onzichtbare captcha (Google reCAPTCHA v3) op de openbare formulieren (beveiliging/captcha.js): aan/uit, sitesleutel, minimumscore en
  // gedrag bij een onbereikbaar Google; het geheim staat apart en versleuteld. Per omgeving, en alleen live (stuurt een extern systeem aan).
  captcha: { type: 'object', default: {}, sanitize: sanitizeCaptcha, liveOnly: true },
  captchaSecret: { type: 'secret', default: '', min: 20, max: 100, liveOnly: true },
  // DPD-koppeling voor verzendlabels (webshop/dpd.js): Delis ID, depot, afzender en testmodus; het wachtwoord staat apart en versleuteld. Alleen via /api/admin/dpd.
  dpd: { type: 'object', default: {}, sanitize: sanitizeDpd, internal: true, liveOnly: true },
  dpdPassword: { type: 'secret', default: '', min: 1, max: 200, internal: true, liveOnly: true },
  mollieApiKey: { type: 'secret', default: '', min: 10, max: 200, hint: true, liveOnly: true },
  anthropicApiKey: { type: 'secret', env: 'ANTHROPIC_API_KEY', default: '', min: 20, hint: true },
  aiEnabled: { type: 'bool', default: true },
  aiDailyLimit: { type: 'int', env: 'AI_DAILY_LIMIT', default: 30, min: 0, max: 500 },
  aiHourlyPerIp: { type: 'int', default: 10, min: 1, max: 100 },
  // Meetcorpus planherkenning: bewaart bij een goedgekeurd plan de tekening (versleuteld) en het eindplan, zodat de lokale herkenning ermee gemeten en verbeterd kan worden (zie recognitions.js).
  planCorpus: { type: 'bool', default: false },
  // Model voor AI-verzoeken (prijzen in shared/ai-models.js) en de koers
  // waarmee Beheer > AI-kosten de dollarprijzen in euro's omrekent
  // (eurocent per dollar).
  aiModel: { type: 'enum', values: AiModels.SELECTABLE, default: AiModels.DEFAULT },
  aiEurCentsPerUsd: { type: 'int', default: 86, min: 50, max: 200 },
  // Model voor het opzoeken van specificaties bij Past bij (Artikelen > Past bij); apart van aiModel omdat het zoekt op internet en veel artikelen in één ronde doet.
  relatedAiModel: { type: 'enum', values: AiModels.SELECTABLE, default: 'claude-sonnet-5-5' },
  // Model voor het schrijven van productomschrijvingen (Artikelen > Teksten), apart van aiModel zodat de dure standaard niet voor honderden artikelen draait.
  descriptionAiModel: { type: 'enum', values: AiModels.SELECTABLE, default: 'claude-sonnet-5-5' },
  // Hoeveel artikelen per dag in een bulkrun voor omschrijvingen mogen worden verwerkt (een rem op de kosten; zie artikelen/item-text-bulk.js).
  descriptionBulkDailyItems: { type: 'int', default: 2000, min: 10, max: 20000 },
  // Hoeveel artikelen per dag bij Past bij mogen worden opgezocht (rem op de kosten; zie artikelen/related-routes.js).
  relatedAiDailyItems: { type: 'int', default: 1000, min: 10, max: 20000 },
  // Lopende achtergrondtaken met AI (omschrijvingen in bulk, Past bij): zo hervat de server ze na een herstart (artikelen/background-jobs.js). Alleen intern.
  backgroundJobs: { type: 'object', default: {}, sanitize: sanitizeBackgroundJobs, internal: true, liveOnly: true },
  modules: { type: 'flags', default: {} },
  // Debugmodus (Beheer > Instellingen > Foutopsporing): beheerders zien bij een fout de details (soort fout,
  // databasecode, plek in de code) in plaats van alleen een algemene melding; zie platform/error-report.js.
  debugMode: { type: 'bool', default: false },
  // AI-koppeling (mcp/): medewerkers koppelen Claude of ChatGPT aan hun account en laten daar een concept-offerte maken.
  // Standaard uit; een beheerder zet hem per omgeving aan (Beheer > Instellingen > AI-koppeling).
  aiConnector: { type: 'bool', default: false },
  // Sessies: uitgelogd na zoveel dagen zonder gebruik, en hoe dan ook na de
  // maximale duur (opnieuw inloggen).
  sessionIdleDays: { type: 'int', default: 14, min: 1, max: 90 },
  sessionMaxDays: { type: 'int', default: 30, min: 1, max: 365 },
  // Bewaartermijnen (AVG): IP-adressen in historie en auditlog worden na
  // zoveel dagen gewist; regels in het auditlog na zoveel dagen verwijderd.
  ipRetentionDays: { type: 'int', default: 90, min: 1, max: 3650 },
  auditRetentionDays: { type: 'int', default: 365, min: 30, max: 3650 },
  // Applicatielogboek (platform/app-log.js): info en waarschuwingen zoveel dagen bewaren, fouten (minstens) zoveel dagen.
  logRetentionDays: { type: 'int', default: 14, min: 1, max: 90 },
  logErrorRetentionDays: { type: 'int', default: 30, min: 1, max: 180 },
  // Versleutelde back-ups van de database: dagelijks, zoveel dagen bewaren
  // (0 = geen automatische back-ups).
  backupKeepDays: { type: 'int', env: 'BACKUP_KEEP_DAYS', default: 14, min: 0, max: 365 },
  // Back-ups naar Google Drive (drive-backup.js), alleen in de hoofdtenant en alleen via /api/admin/backups/drive:
  // de instelling, de app-gegevens van Google (secret en refresh token versleuteld) en de stand (map, uploads, gebeurtenissen).
  backupDrive: { type: 'object', default: {}, sanitize: sanitizeDriveBackup, internal: true, liveOnly: true },
  backupDriveClientSecret: { type: 'secret', default: '', min: 8, internal: true, liveOnly: true },
  backupDriveRefreshToken: { type: 'secret', default: '', min: 1, max: 4000, internal: true, liveOnly: true },
  backupDriveState: { type: 'object', default: {}, sanitize: sanitizeDriveState, internal: true, liveOnly: true },
  // Hersteltest van de Drive-back-up (platform/drive-restore-test.js): beleid + laatste runs; alleen via /api/admin/restore-test-drive.
  driveRestoreTest: { type: 'object', default: {}, sanitize: sanitizeDriveRestoreTest, internal: true, liveOnly: true },
  // Bewaking (platform/monitoring.js, Beheer > Systeem > Bewaking; alleen via /api/admin/monitoring): ontvangers, webhook,
  // heartbeat-adres (alleen de hoofdtenant), herinneringen, herstelmelding, gedempte controles en drempels van de platformcontroles.
  monitoring: { type: 'object', default: {}, sanitize: sanitizeMonitoring, internal: true, liveOnly: true },
  // Servertaken die met de hand zijn afgevinkt (platform/host-tasks.js, Beheer > Systeem > Updates; alleen via /api/admin/host-tasks).
  hostTasks: { type: 'object', default: {}, sanitize: sanitizeHostTasks, internal: true, liveOnly: true },
  // Bedrijfsgegevens, uurtarief en standaardteksten voor offertes (quotes.js).
  quoteProfile: { type: 'object', default: {}, sanitize: sanitizeProfile },
  // Offertesjablonen (verkoop/quote-templates.js): vaste teksten en standaardregels; alleen via /api/quote-templates.
  quoteTemplates: { type: 'object', default: {}, sanitize: sanitizeQuoteTemplates, internal: true, notInView: true },
  // Eigen SMTP-server voor offertes en bevestigingen (mailer.js); het
  // wachtwoord staat apart en versleuteld.
  mailServer: { type: 'object', default: {}, sanitize: sanitizeMail, liveOnly: true },
  mailPassword: { type: 'secret', default: '', min: 1, liveOnly: true },
  // Clientgeheim van de Entra-app voor mail via Microsoft Graph (mailServer.mode 'graph').
  mailGraphSecret: { type: 'secret', default: '', min: 8, max: 300, liveOnly: true },
  // Openbaar adres van de app (platform/app-address.js): basis van klantlinks in mails (offerte, afspraak) en adres van de AI-koppeling.
  // Zonder dit adres geldt het webadres van de webshop; zonder beide weigert de app klantlinks (behalve naar localhost).
  appPublicUrl: { type: 'object', env: 'APP_PUBLIC_URL', default: {}, sanitize: sanitizeAppAddress },
  // Webshopkoppeling (shop.js): webadres, ophaalwijze, btw en handmatige
  // koppeling; de sleutels van de WooCommerce REST API staan apart en versleuteld.
  shopSource: { type: 'object', default: {}, sanitize: sanitizeShop, liveOnly: true },
  shopConsumerKey: { type: 'secret', default: '', min: 10, hint: true, liveOnly: true },
  shopConsumerSecret: { type: 'secret', default: '', min: 10, liveOnly: true },
  // Opdrachten uitbesteden aan andere organisaties op het platform
  // (outsourcing.js): versturen en ontvangen staan standaard uit en zet de
  // beheerder zelf aan; region = werkgebied dat andere organisaties zien.
  outsourcing: { type: 'object', default: {}, sanitize: sanitizeOutsourcing },
  // Facturen (invoices.js): nummering, betaaltermijn en -tekst, en de
  // omzetcategorieën per omzetgroep en btw-tarief met grootboekrekening
  // voor de export naar de boekhouding.
  invoicing: { type: 'object', default: {}, sanitize: sanitizeInvoicing },
  // Seizoensherinneringen voor klanten (season-reminders.js): aan/uit, adres
  // van het klantportaal voor de knop in de mail, en de herinneringen.
  seasonReminders: { type: 'object', default: {}, sanitize: sanitizeSeasonReminders, liveOnly: true },
  // Automatische betalingsherinneringen en aanmaningen voor vervallen facturen (verkoop/payment-reminders.js); mailt klanten, dus alleen live.
  paymentReminders: { type: 'object', default: {}, sanitize: sanitizePaymentReminders, liveOnly: true },
  // Opvolging van offertes zonder reactie (verkoop/quote-follow-up.js): aan/uit, na hoeveel dagen en hoeveel herinneringen.
  quoteFollowUp: { type: 'object', default: {}, sanitize: sanitizeQuoteFollowUp, liveOnly: true },
  // Sjablonen voor etiketten met streepjescode (Artikelen > Etiket afdrukken; artikelen/labels.js), per omgeving.
  labelTemplates: { type: 'object', default: {}, sanitize: sanitizeLabelTemplates },
  // Opmaak van de PDF-documenten (verkoop/document-layout.js): logo, kop, kleuren, lettertype en voettekst; alleen via Beheer > Documentopmaak.
  mailLayout: { type: 'object', default: {}, sanitize: sanitizeMailLayout, internal: true, notInView: true },
  documentLayout: { type: 'object', default: {}, sanitize: sanitizeDocumentLayout, internal: true, notInView: true },
  // Kortingen per productcategorie voor zakelijke klanten (webshop/category-discounts.js); alleen via Beheer > Webshop > Zakelijke kortingen.
  categoryDiscounts: { type: 'object', default: {}, sanitize: sanitizeCategoryDiscounts, internal: true },
  // Toegestane bezorgmethodes per productcategorie (webshop/delivery-rules.js); alleen via /api/admin/delivery-rules.
  deliveryRules: { type: 'object', default: {}, sanitize: sanitizeCategoryRules, internal: true },
  // Automatische bestelvoorstellen (artikelen/purchase-orders.js, autoPropose): zakt een artikel onder de minimumvoorraad,
  // dan houdt een uurlijkse taak per voorkeursleverancier een concept-inkooporder bij die de beheerder goedkeurt. Per
  // omgeving, standaard aan (Beheer > Modules > Artikelen: bestelvoorstellen). Bewust geen liveOnly: de taak maakt alleen
  // concepten in de eigen omgeving en stuurt niets naar een leverancier of ander extern systeem.
  // KPI's op het beheerdersdashboard: welke aan staan, in welke volgorde, welke periode (platform/kpi-catalog.js).
  dashboardKpis: { type: 'object', default: DEFAULT_DASHBOARD_KPIS, sanitize: sanitizeDashboardKpis },
  purchaseProposals: { type: 'object', default: { enabled: true }, sanitize: sanitizePurchaseProposals },
  // Werkorder automatisch klaarzetten bij een akkoord op een offerte (uitvoering/workorders.js, createForAcceptedQuote): status open
  // (In te plannen), materiaal gereserveerd. Per omgeving, standaard aan (Beheer > Modules > Werkorders). Bewust geen liveOnly:
  // er gaat niets naar buiten, het maakt alleen een werkorder in de eigen omgeving.
  autoWorkOrder: { type: 'object', env: 'AUTO_WORK_ORDER', default: { enabled: true }, sanitize: sanitizeAutoWorkOrder },
  // Aanbetalingsfactuur automatisch bij akkoord op een offerte met aanbetaling: definitief en per e-mail met betaallink. Per omgeving,
  // standaard aan (Beheer > Modules > Facturen). Zonder deze schakelaar kan de factuur nog met de hand worden gemaakt vanaf de offerte.
  depositInvoice: { type: 'object', env: 'AUTO_DEPOSIT_INVOICE', default: { enabled: true }, sanitize: sanitizeDepositInvoice },
  // Prijsfactor op de inkoopprijs (Artikelen > Prijsfactor; alleen via /api/stock/price-factors).
  priceFactors: { type: 'object', default: {}, sanitize: sanitizePriceFactors, internal: true },
  // Vracht in de kostprijs (Artikelen > Vracht; alleen via /api/stock/freight/settings): standaardpercentage en vrachteenheden met laadmeters.
  freightSettings: { type: 'object', default: {}, sanitize: sanitizeFreightSettings, internal: true },
  // Kleurthema (shared/theme.js): per organisatie te kiezen in Beheer > Kleuren (eigen
  // scherm met contrastcontrole, platform: niet via Beheer > Instellingen). In de hoofdtenant
  // geldt het voor alle organisaties zonder eigen thema, in een live-tenant als eigen thema.
  theme: { type: 'object', default: {}, sanitize: Theme.sanitize, platform: true },
  // Multitenancy (Hoofdbeheer > Multitenancy). Uit (standaard) = één organisatie: alles draait in de hoofdtenant, er
  // is geen tenantbeheer en geen organisatiecode bij het inloggen; de hoofdtenant behoudt zijn testomgevingen.
  // Aan = meer organisaties naast elkaar. De gegevens (tenant_id, RLS) blijven in beide standen gelijk, zodat
  // aanzetten direct werkt. Env MULTITENANCY is alleen de startwaarde.
  multitenancy: { type: 'bool', env: 'MULTITENANCY', default: false, platform: true },
  // Visma eAccounting (visma.js), alles per omgeving: de app-registratie (client ID,
  // sandbox of productie, redirect URI) met het secret, de keuzes in Facturen → Visma
  // en het refresh token van de verbonden administratie; internal = alleen via
  // /api/visma, niet via Beheer > Instellingen.
  vismaApp: { type: 'object', default: {}, sanitize: sanitizeVismaApp, internal: true, liveOnly: true },
  vismaClientSecret: { type: 'secret', default: '', min: 8, internal: true, liveOnly: true },
  visma: { type: 'object', default: {}, sanitize: sanitizeVisma, internal: true, liveOnly: true },
  vismaRefreshToken: { type: 'secret', default: '', min: 1, max: 4000, internal: true, liveOnly: true },
};

/**
 * Instellingen die bij een nieuwe testomgeving niet van live worden overgenomen: koppelingen met de buitenwereld
 * (webshop, betalen, mail, boekhouding, herinneringen aan klanten). Een testomgeving mag de echte systemen nooit raken;
 * wie in test een koppeling wil proberen, stelt die daar zelf in.
 */
const LIVE_ONLY_KEYS = Object.keys(FIELDS).filter((key) => FIELDS[key].liveOnly);

/**
 * Maakt een opgeslagen instelling geschikt voor een nieuwe testomgeving: bij facturen gaan het automatisch
 * versturen en het inlezen van webshopbestellingen uit; de rest blijft zoals het is.
 * @param {string} key Naam van de instelling.
 * @param {string} value De opgeslagen waarde (tekst uit de tabel settings).
 * @returns {string} De waarde voor de testomgeving.
 */
function valueForTest(key, value) {
  if (key !== 'invoicing') return value;
  try {
    const invoicing = JSON.parse(value);
    if (!invoicing || typeof invoicing !== 'object') return value;
    return JSON.stringify({ ...invoicing, autoSend: false, shopOrders: { ...(invoicing.shopOrders || {}), enabled: false } });
  } catch {
    return value;
  }
}

class SettingsError extends Error {
  /**
   * Fout in een instelling, met het veld waar het om gaat (voor het formulier).
   * @param {string} field Naam van de instelling.
   * @param {string} message De foutmelding.
   */
  constructor(field, message) {
    super(message);
    // Op naam herkenbaar: modules die settings.js zelf weer nodig heeft (kringverwijzing) kunnen de klasse niet importeren.
    this.name = 'SettingsError';
    this.field = field;
  }
}

/**
 * Zet een opgeslagen of ingevoerde waarde om naar het type van de instelling
 * (geheim, ja/nee, geheel getal binnen min/max, vlaggen, object via de eigen
 * sanitize, keuzelijst).
 * @param {object} definition Beschrijving van de instelling uit FIELDS.
 * @param {*} raw De ruwe waarde.
 * @returns {*} De waarde in het juiste type.
 */
function coerce(definition, raw) {
  if (definition.type === 'secret') return String(raw ?? '').trim();
  if (definition.type === 'bool') return raw === true || raw === 'true' || raw === 1 || raw === '1';
  if (definition.type === 'int') {
    const number = Number(raw);
    return Number.isFinite(number) ? Math.min(definition.max, Math.max(definition.min, Math.floor(number))) : definition.default;
  }
  if (definition.type === 'flags') {
    const out = {};
    if (raw && typeof raw === 'object') for (const [flag, enabled] of Object.entries(raw)) if (/^[a-z0-9-]{1,40}$/.test(flag)) out[flag] = Boolean(enabled);
    return out;
  }
  if (definition.type === 'object') return definition.sanitize(raw);
  if (definition.type === 'enum') return definition.values.includes(raw) ? raw : definition.default;
  return raw;
}

/**
 * Maakt de instellingen van één tenant: leest ze uit de database (geheimen
 * ontsleuteld) en houdt ze in het geheugen (één proces per database).
 * @param {{ db: object, tenantId: string, mainTenantId?: string|null, env?: object, vault?: object }} options Database, tenant waarvan de instellingen zijn, de hoofdtenant (voor isMainTenant; null = niet bekend), omgevingsvariabelen als startwaarden en de kluis voor geheimen.
 * @returns {{ get: Function, update: Function, view: Function, FIELDS: object }} De instellingenfuncties.
 */
function createSettings({ db, tenantId, mainTenantId = null, env = {}, vault = createVault() }) {
  /**
   * Context voor de versleuteling van een geheim: tenant en veldnaam wegen mee,
   * zodat een versleutelde waarde niet naar een ander veld of een andere tenant
   * te kopiëren is.
   * @param {string} key Naam van de instelling.
   * @returns {string} '<tenant>:<veld>'.
   */
  const secretContext = (key) => `${tenantId}:${key}`;
  /**
   * Zet een waarde om naar de tekst voor de database; een geheim als { enc: 'v1:…' }.
   * @param {string} key Naam van de instelling.
   * @param {*} value De waarde.
   * @returns {string} JSON-tekst.
   */
  const encode = (key, value) => JSON.stringify(FIELDS[key].type === 'secret' ? { enc: vault.seal(value, secretContext(key)) } : value);

  // Eén proces per database: de waarden staan ook in het geheugen.
  let stored = {};
  const legacy = [];
  for (const row of db.prepare('SELECT key, value FROM settings WHERE tenant_id = ?').all(tenantId)) {
    const definition = FIELDS[row.key];
    if (!definition) continue;
    try {
      const parsed = JSON.parse(row.value);
      if (definition.type !== 'secret') stored[row.key] = parsed;
      else if (parsed && typeof parsed === 'object' && typeof parsed.enc === 'string') stored[row.key] = vault.open(parsed.enc, secretContext(row.key));
      else {
        // Van voor de versleuteling: meteen versleuteld opnieuw opslaan.
        stored[row.key] = String(parsed ?? '');
        legacy.push(row.key);
      }
    } catch {
      console.warn(`Instelling ${row.key} is onleesbaar (of versleuteld met een andere hoofdsleutel) en wordt genegeerd.`);
    }
  }

  /**
   * Waar de waarde van een instelling vandaan komt: database, omgeving of standaard.
   * @param {string} key Naam van de instelling.
   * @param {boolean} [ignoreStored] De database overslaan (voor de startwaarde).
   * @returns {'instellingen'|'omgeving'|'standaard'} De bron.
   */
  function source(key, ignoreStored = false) {
    const definition = FIELDS[key];
    if (!ignoreStored && Object.prototype.hasOwnProperty.call(stored, key)) return 'instellingen';
    const envValue = definition.env && env[definition.env];
    if (envValue !== undefined && envValue !== '') return 'omgeving';
    return 'standaard';
  }

  /**
   * De waarde van een instelling.
   * @param {string} key Naam van de instelling.
   * @param {boolean} [initial] true = de startwaarde (omgeving of standaard), zonder wat in de database staat; daar gaat een veld naartoe bij 'terugzetten'.
   * @returns {*} De waarde.
   * @throws {Error} Bij een onbekende instelling.
   */
  function get(key, initial = false) {
    const definition = FIELDS[key];
    if (!definition) throw new Error(`Onbekende instelling ${key}`);
    switch (source(key, initial)) {
      case 'instellingen': return coerce(definition, stored[key]);
      case 'omgeving': {
        const value = coerce(definition, env[definition.env]);
        // Een te korte startwaarde (bijv. ACCESS_CODE) telt niet: dezelfde minimale lengte als in het instellingenscherm.
        if (definition.min && typeof value === 'string' && value && value.length < definition.min) return definition.default;
        return value;
      }
      default: return definition.type === 'flags' ? {} : definition.type === 'object' ? coerce(definition, definition.default) : definition.default;
    }
  }

  /**
   * Of de startwaarde uit de omgeving van een instelling geweigerd is omdat hij te kort is (zie get). Een geweigerde
   * ACCESS_CODE mag niet betekenen dat er geen code is: dan zouden gasten zonder inloggen binnenkomen.
   * @param {string} key Naam van de instelling.
   * @returns {boolean} true als de omgeving een te korte waarde geeft en er niets in de database staat.
   */
  function rejectedStart(key) {
    const definition = FIELDS[key];
    if (!definition || !definition.min || source(key) !== 'omgeving') return false;
    const value = coerce(definition, env[definition.env]);
    return typeof value === 'string' && Boolean(value) && value.length < definition.min;
  }

  /**
   * Slaat gewijzigde velden op in de database (weggelaten velden worden verwijderd).
   * @param {object} next Alle opgeslagen waarden na de wijziging.
   * @param {string[]} changed Namen van de gewijzigde velden.
   * @param {string|null} userId Wie de wijziging doet (updated_by).
   * @returns {void}
   */
  function save(next, changed, userId) {
    const deleteRow = db.prepare('DELETE FROM settings WHERE tenant_id = ? AND key = ?');
    const upsertRow = db.prepare(`INSERT INTO settings (tenant_id, key, value, updated_at, updated_by) VALUES (?, ?, ?, ?, ?)
      ON CONFLICT (tenant_id, key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at, updated_by = excluded.updated_by`);
    const timestamp = new Date().toISOString();
    transaction(db, () => {
      for (const key of changed) {
        if (Object.prototype.hasOwnProperty.call(next, key)) upsertRow.run(tenantId, key, encode(key, next[key]), timestamp, userId || null);
        else deleteRow.run(tenantId, key);
      }
    });
  }

  if (legacy.length) {
    const updateRow = db.prepare('UPDATE settings SET value = ? WHERE tenant_id = ? AND key = ?');
    transaction(db, () => { for (const key of legacy) updateRow.run(encode(key, stored[key]), tenantId, key); });
    console.log(`Geheimen versleuteld opgeslagen: ${legacy.join(', ')}`);
  }

  /**
   * Wijzigingen uit het instellingenscherm. Geheimen: weglaten = ongewijzigd,
   * tekst = nieuwe waarde, '' = leegmaken. `reset: ['veld']` zet een veld terug
   * naar de startwaarde (omgeving of standaard).
   * @param {object} [patch] De gewijzigde velden (en eventueel reset).
   * @param {string|null} [userId] Wie de wijziging doet (voor updated_by).
   * @returns {string[]} De gewijzigde velden.
   * @throws {SettingsError} Bij een onbekend veld of een ongeldige waarde.
   */
  function update(patch = {}, userId = null) {
    const next = { ...stored };
    const changed = [];
    for (const key of Array.isArray(patch.reset) ? patch.reset : []) {
      if (FIELDS[key] && Object.prototype.hasOwnProperty.call(next, key)) {
        delete next[key];
        changed.push(key);
      }
    }
    for (const [key, raw] of Object.entries(patch)) {
      if (key === 'reset' || raw === undefined) continue;
      const definition = FIELDS[key];
      if (!definition) throw new SettingsError(key, `Onbekende instelling: ${key}`);
      if (definition.type === 'secret') {
        if (typeof raw !== 'string') throw new SettingsError(key, 'Ongeldige waarde.');
        const value = raw.trim();
        if (value.length > (definition.max || 500)) throw new SettingsError(key, 'Waarde is te lang.');
        if (value && value.length < definition.min) throw new SettingsError(key, `Minimaal ${definition.min} tekens.`);
        next[key] = value;
      } else if (definition.type === 'int') {
        const number = raw;
        if (typeof number !== 'number' || !Number.isInteger(number) || number < definition.min || number > definition.max) throw new SettingsError(key, `Kies een geheel getal van ${definition.min} tot ${definition.max}.`);
        next[key] = number;
      } else if (definition.type === 'enum') {
        if (!definition.values.includes(raw)) throw new SettingsError(key, 'Kies een van de mogelijkheden.');
        next[key] = raw;
      } else if (definition.type === 'bool') {
        if (typeof raw !== 'boolean') throw new SettingsError(key, 'Ongeldige waarde.');
        next[key] = raw;
      } else if (definition.type === 'flags') {
        if (!raw || typeof raw !== 'object' || Array.isArray(raw)) throw new SettingsError(key, 'Ongeldige waarde.');
        next[key] = { ...get(key), ...coerce(definition, raw) };
      } else if (definition.type === 'object') {
        if (!raw || typeof raw !== 'object' || Array.isArray(raw)) throw new SettingsError(key, 'Ongeldige waarde.');
        next[key] = coerce(definition, raw);
      }
      changed.push(key);
    }
    const unique = [...new Set(changed)];
    save(next, unique, userId);
    stored = next;
    return unique;
  }

  /**
   * Overzicht voor het instellingenscherm. Geheimen gaan nooit volledig terug:
   * alleen of ze gezet zijn en zo nodig de laatste 4 tekens.
   * @returns {Object<string, { value?: *, set?: boolean, hint?: string, source: string }>} Per instelling de waarde (of de stand van het geheim) en de bron.
   */
  function view() {
    const out = {};
    for (const [key, def] of Object.entries(FIELDS)) {
      // Grote waarden die alleen hun eigen scherm nodig heeft (zoals het logo van de documentopmaak) horen niet bij elke instellingenlijst.
      if (def.notInView) continue;
      // Interne en platforminstellingen hebben hun eigen scherm en API (audit B-22); ze gaan niet mee in de algemene lijst, ook niet naar andere beheerders.
      if (def.internal || def.platform) continue;
      const value = get(key);
      if (def.type === 'secret') {
        out[key] = { set: Boolean(value), source: source(key) };
        if (def.hint && value.length >= 12) out[key].hint = `…${value.slice(-4)}`;
      } else {
        out[key] = { value, source: source(key) };
      }
    }
    return out;
  }

  return { get, rejectedStart, update, view, FIELDS, tenantId, isMainTenant: mainTenantId === null ? undefined : tenantId === mainTenantId };
}

module.exports = { createSettings, SettingsError, FIELDS, LIVE_ONLY_KEYS, valueForTest, sanitizePurchaseProposals, sanitizeMonitoring };
