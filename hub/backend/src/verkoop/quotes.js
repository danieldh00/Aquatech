// Offertes: opslag (tabel quotes), het bedrijfsprofiel voor op de offerte
// (instelling quoteProfile) en de API-routes. De berekening zelf staat in
// frontend/offertes/quote-core.js en is gedeeld met de browser.
const { floorOf, recordFloor } = require('../platform/number-floors');
const { archiveModeOf, archiveClause } = require('../platform/archive-filter');
const path = require('path');
const { FRONTEND_DIR } = require('../paths');
const crypto = require('crypto');
const { transaction, jsonField } = require('../database/db');
const { createVault } = require('../beveiliging/vault');
const { createMailer, validEmail, mailFailure } = require('../platform/mailer');
const { withCause } = require('../platform/error-report');
const { renderMail, mailStyleOf } = require('../platform/mail-layout');
const { preferencesOf } = require('../platform/store');
const { requireVerifiedAddress } = require('../platform/address-lookup');
const { createRateLimiter } = require('../beveiliging/rate-limit');
const { createRecipientLimit } = require('../beveiliging/recipient-limit');
const { stableStringify } = require('../platform/stable-json');
const { linkExpired } = require('../platform/public-links');
const { sanitizeDocumentLayout } = require('./document-layout');
const { sanitizeQuoteTemplates, upsertTemplate, MAX_TEMPLATES, MAX_TEMPLATE_LINES } = require('./quote-templates');

/**
 * Kopie (bcc) van een verstuurde mail naar de afzender, als die dat in Mijn
 * profiel heeft aangezet en een e-mailadres heeft.
 * @param {object} user De ingelogde gebruiker.
 * @returns {string|undefined} Het e-mailadres, of niets.
 */
const copyTo = (user) => (user && preferencesOf(user).mailCopy && validEmail(user.email) ? user.email : undefined);

const Core = require(path.join(FRONTEND_DIR, 'offertes', 'quote-core.js'));
const InvoiceCore = require(path.join(FRONTEND_DIR, 'facturen', 'invoice-core.js'));
const DocText = require(path.join(FRONTEND_DIR, 'shared', 'doc-text.js'));
const { normalizeVatNumber, validVatNumber } = require('../webshop/vat');
const { appBaseOf, isLoopbackUrl } = require('../platform/app-address');
const Roles = require(path.join(FRONTEND_DIR, 'shared', 'roles.js'));
const { LIST_LIMIT, pageSize, pageOffset, pageOf, pagedBody } = require('../platform/list-paging');

// Bedrijfsprofiel: tekstvelden met maximale lengte en getallen [min, max].
const PROFILE_TEXT = {
  companyName: 120, address: 400, email: 160, phone: 40, website: 160, kvk: 20, vatNumber: 30, iban: 40,
  numberPrefix: 12, intro: 4000, terms: 6000,
};
const PROFILE_NUMBERS = { hourlyRate: [0, 10000], hourlyCost: [0, 10000], minMarginPct: [0, 99], validDays: [1, 365], vatRate: [0, 21], markupPct: [-100, 1000], callOutFee: [0, 100000] };
// Velden van het profiel die alleen intern zijn (nacalculatie), nooit naar klanten.
const INTERNAL_PROFILE_FIELDS = ['hourlyCost', 'minMarginPct'];
/**
 * Het bedrijfsprofiel zonder de interne velden, voor klanten en openbare pagina's.
 * @param {object} profile Het bedrijfsprofiel (quoteProfile).
 * @returns {object} Een kopie zonder INTERNAL_PROFILE_FIELDS.
 */
const withoutInternal = (profile) => {
  const out = { ...profile };
  for (const field of INTERNAL_PROFILE_FIELDS) delete out[field];
  return out;
};
// Velden van het profiel die het offertedocument voor een klant nodig heeft (kop en voet); al het andere (tarieven, opslag, voorrijkosten) blijft intern (B-24).
const CUSTOMER_PROFILE_FIELDS = ['companyName', 'address', 'email', 'phone', 'website', 'kvk', 'vatNumber', 'iban'];
/**
 * Het bedrijfsprofiel voor een klant of een openbare link: alleen de gegevens die op het document staan.
 * @param {object} profile Het bedrijfsprofiel (quoteProfile).
 * @returns {object} Een kopie met alleen CUSTOMER_PROFILE_FIELDS.
 */
const customerProfile = (profile) => Object.fromEntries(CUSTOMER_PROFILE_FIELDS.filter((field) => profile[field] !== undefined).map((field) => [field, profile[field]]));
const PROFILE_DEFAULTS = {
  companyName: 'AquaTech Service', address: '', email: '', phone: '', website: 'aquatechservice.nl', kvk: '', vatNumber: '', iban: '',
  numberPrefix: 'OF-',
  intro: 'Naar aanleiding van ons gesprek bieden wij u vrijblijvend de aanleg aan van een automatisch beregeningssysteem, volgens het ontwerp dat wij voor uw tuin hebben gemaakt.',
  terms: 'Alle bedragen zijn in euro\'s. Deze offerte is geldig tot de genoemde datum. Meerwerk voeren wij alleen in overleg uit, op basis van nacalculatie. Graafwerk gaat uit van een normaal bewerkbare grond zonder obstakels of kabels en leidingen in het tracé. Na akkoord plannen wij de werkzaamheden in overleg in.',
  // hourlyCost: kostprijs per uur voor de nacalculatie (0 = niet ingevuld); minMarginPct: minimummarge voor de waarschuwing in de offerte (0 = geen waarschuwing).
  hourlyRate: 55, hourlyCost: 0, minMarginPct: 0, validDays: 30, vatRate: 21, markupPct: 0, callOutFee: 0,
};

/**
 * Schoont een (deel)profiel op; ontbrekende velden krijgen de standaardwaarde.
 * @param {object} raw Het bedrijfsprofiel uit het verzoek of de instellingen.
 * @returns {object} Het complete bedrijfsprofiel.
 */
function sanitizeProfile(raw) {
  const input = raw && typeof raw === 'object' && !Array.isArray(raw) ? raw : {};
  const out = {};
  for (const [field, max] of Object.entries(PROFILE_TEXT)) out[field] = typeof input[field] === 'string' ? input[field].slice(0, max) : PROFILE_DEFAULTS[field];
  for (const [field, [min, max]] of Object.entries(PROFILE_NUMBERS)) {
    const value = Number(input[field]);
    out[field] = input[field] !== undefined && input[field] !== null && input[field] !== '' && Number.isFinite(value) ? Math.min(max, Math.max(min, Math.round(value * 100) / 100)) : PROFILE_DEFAULTS[field];
  }
  if (![0, 9, 21].includes(out.vatRate)) out.vatRate = 21;
  out.validDays = Math.round(out.validDays);
  return out;
}

const STATUSES = Object.keys(Core.STATUSES);
/**
 * Het huidige moment.
 * @returns {string} Tijdstip als ISO-tekst.
 */
const currentTimestamp = () => new Date().toISOString();

/**
 * SHA-256 van een tekst.
 * @param {string} text De tekst.
 * @returns {string} De hash in hex.
 */
const sha256 = (text) => crypto.createHash('sha256').update(text).digest('hex');
/**
 * Leest JSON zonder te falen.
 * @param {string|null} text De JSON-tekst.
 * @returns {*} De waarde, of null bij lege of ongeldige JSON.
 */
const parseJson = (text) => {
  try { return text ? JSON.parse(text) : null; } catch { return null; }
};

/**
 * Controleert de basis van een openbare link: <basis>/openbaar/offerte.html#t=<token>.
 * De basis komt van de browser van de installateur (de server kent zijn eigen
 * adres achter een proxy met padprefix niet) en moet precies naar die pagina wijzen.
 * @param {string} url Het adres van de openbare pagina.
 * @param {string} [page] Een andere openbare pagina (afspraak.html voor de werkorders).
 * @returns {string|null} Herkomst + pad, of null bij een ongeldig adres.
 */
function validShareBase(url, page = 'offerte.html') {
  try {
    const parsed = new URL(String(url));
    return (parsed.protocol === 'https:' || parsed.protocol === 'http:') && !parsed.username && !parsed.password && parsed.pathname.endsWith(`/openbaar/${page}`)
      ? `${parsed.origin}${parsed.pathname}` : null;
  } catch {
    return null;
  }
}

/**
 * Zet de herkomst van een klantlink vast op het openbare adres van de app (Beheer > Instellingen > Openbaar adres van de
 * app; terugval het webadres van de webshop). De browser van de medewerker kan via een intern adres of een testdomein
 * binnenkomen, of een gemanipuleerde sessie kan een willekeurig adres opgeven: de herkomst komt daarom nooit uit de browser.
 * Is er geen openbaar adres, dan wordt alleen een adres naar de eigen computer (localhost) aanvaard.
 * @param {{ get: Function }} settings De instellingen van de omgeving.
 * @param {string} url Het adres van de openbare pagina uit de browser.
 * @param {string} [page] De openbare pagina (offerte.html of afspraak.html).
 * @returns {string|null} Het adres met de openbare herkomst; het oorspronkelijke adres als het ongeldig is (validShareBase beslist dan); null als er geen openbaar adres is ingesteld.
 */
function pinShareBase(settings, url, page = 'offerte.html') {
  const base = validShareBase(url, page);
  if (!base) return url;
  const publicUrl = appBaseOf(settings);
  if (!publicUrl) return isLoopbackUrl(base) ? base : null;
  // Een pad in het webadres (bijv. /winkel/) hoort voor het pad van de app, tenzij de browser al via dat pad binnenkwam.
  const prefix = new URL(publicUrl).pathname.replace(/\/$/, '');
  const pagePath = new URL(base).pathname;
  return `${new URL(publicUrl).origin}${pagePath.startsWith(`${prefix}/`) ? '' : prefix}${pagePath}`;
}

/**
 * Controleert een handtekening: een PNG als data-URL van hooguit ~200 kB.
 * @param {*} dataUrl De handtekening.
 * @returns {boolean} True bij een geldige PNG.
 */
function validSignature(dataUrl) {
  if (typeof dataUrl !== 'string' || dataUrl.length > 280000 || !dataUrl.startsWith('data:image/png;base64,')) return false;
  const image = Buffer.from(dataUrl.slice(22), 'base64');
  return image.length > 100 && image.subarray(0, 8).equals(Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]));
}

/**
 * Maakt de opslag voor offertes, met de openbare link en het akkoord van de klant.
 * @param {object} db De database.
 * @param {{ vault?: object }} [options] De kluis voor het versleutelde linktoken.
 * @returns {object} list, listAsync, get, create, update, respond, decide, share, unshare, markSent, followUpDue, claimFollowUp, releaseFollowUp, restoreDraft, byToken, markViewed, publicView, shareLink, remove, purge, acceptedNumber en nextNumber.
 */
function createQuoteStore(db, { vault = createVault() } = {}) {
  /**
   * Bereidt een SQL-opdracht voor.
   * @param {string} sql De SQL.
   * @returns {object} De voorbereide opdracht.
   */
  const prepare = (sql) => db.prepare(sql);
  /**
   * AAD voor het versleutelde linktoken van een offerte.
   * @param {object} quoteRow De offerterij (tenant_id en id).
   * @returns {string} De context.
   */
  const tokenContext = (quoteRow) => `${quoteRow.tenant_id}:offertelink:${quoteRow.id}`;

  /**
   * Stand van de openbare link voor wie de offerte bewerkt (met de link zelf).
   * @param {object} quoteRow De volledige offerterij.
   * @returns {object} active, url, sharedAt, viewedAt, lastViewedAt, viewCount, sentAt en sentTo.
   */
  function shareOf(quoteRow) {
    let url = null;
    if (quoteRow.share_hash && quoteRow.share_token && quoteRow.share_url) {
      try { url = `${quoteRow.share_url}#t=${vault.open(quoteRow.share_token, tokenContext(quoteRow))}`; } catch { url = null; }
    }
    return {
      active: Boolean(quoteRow.share_hash), url, sharedAt: quoteRow.shared_at || null, viewedAt: quoteRow.viewed_at || null,
      lastViewedAt: quoteRow.last_viewed_at || null, viewCount: quoteRow.view_count || 0, sentAt: quoteRow.sent_at || null, sentTo: quoteRow.sent_to || null,
    };
  }

  /**
   * Zet een offerterij om naar het formaat van de API.
   * @param {object} quoteRow De rij.
   * @param {boolean} withData Ook inhoud, linkstand en akkoord meegeven.
   * @returns {object} De offerte.
   */
  function toQuote(quoteRow, withData) {
    const out = {
      id: quoteRow.id, number: quoteRow.number, status: quoteRow.status, title: quoteRow.title, customer: quoteRow.customer, planId: quoteRow.plan_id || null,
      totalExcl: quoteRow.total_excl, totalIncl: quoteRow.total_incl, createdAt: quoteRow.created_at, updatedAt: quoteRow.updated_at,
    };
    if (quoteRow.valid_until !== undefined) out.validUntil = quoteRow.valid_until;
    if (quoteRow.owner_name !== undefined) out.owner = { id: quoteRow.owner_id, username: quoteRow.owner_username, displayName: quoteRow.owner_name };
    out.customerId = quoteRow.customer_id || null;
    // De bestelling waarin de offerte is omgezet (status Omgezet); alleen voor medewerkers, zie forCustomer.
    if (quoteRow.order_id !== undefined) out.order = quoteRow.order_id ? { id: quoteRow.order_id, number: quoteRow.order_number || '', convertedAt: quoteRow.converted_at || null } : null;
    if (quoteRow.customer_name !== undefined) out.customerAccount = quoteRow.customer_id ? { id: quoteRow.customer_id, displayName: quoteRow.customer_name } : null;
    if (quoteRow.view_count !== undefined) {
      out.viewedAt = quoteRow.viewed_at || null;
      out.respondedAt = quoteRow.responded_at || null;
    }
    if (withData) {
      out.data = JSON.parse(quoteRow.data);
      out.share = shareOf(quoteRow);
      out.acceptance = parseJson(quoteRow.acceptance);
    }
    return out;
  }

  /**
   * De offertegegevens zoals de klant ze krijgt: zonder de interne notitie van de offerte (data.internalNote) en van de
   * regels (line.note). Ook het akkoordbewijs (contentHash) wordt hierover berekend, zodat de interne notities er niet in doorwerken (de hash blijft een hash van de volledige offerte, dus ook van de regelprijzen bij de opmaak "totaal per onderdeel").
   * @param {object} data De offertegegevens.
   * @returns {object} De gegevens zonder interne notities.
   */
  function withoutInternalNotes(data) {
    const { internalNote, ...rest } = data;
    return { ...rest, lines: data.lines.map(({ note, noteChecked, ...line }) => line) };
  }

  /**
   * Versie van de inhoud die de klant te zien krijgt (hash over nummer en gegevens zonder interne notities, vóór de optiekeuze).
   * De klant stuurt hem bij het akkoord terug; is de offerte intussen gewijzigd, dan weigert de server (B-09).
   * @param {string} number Het offertenummer.
   * @param {object} data De opgeslagen offertegegevens.
   * @returns {string} De versie (SHA-256 in hex).
   */
  const versionOf = (number, data) => sha256(stableStringify({ number, data: withoutInternalNotes(data) }));

  /**
   * De versie (zie versionOf) van een opgehaalde offerterij.
   * @param {object} quoteRow Een rij met number en data.
   * @returns {string} De versie.
   */
  const versionOfRow = (quoteRow) => versionOf(quoteRow.number, JSON.parse(quoteRow.data));

  /**
   * Wat een klant van een offerte te zien krijgt. Met de opmaak "totaal per
   * onderdeel" geen prijzen per regel, wel per onderdeel en btw-tarief de som
   * van de vaste regels (zodat de klantpagina bij een andere optiekeuze het
   * totaal kan herberekenen). Een optie houdt zijn prijs.
   * @param {object} quote De offerte (toQuote met inhoud).
   * @returns {object} De offerte voor de klant, zonder linkstand.
   */
  function forCustomer(quote) {
    // Een klant ziet nooit wie van de medewerkers de offerte maakte (inlognaam en id, B-25).
    const { share, order, owner, ...rest } = quote;
    // De interne notities (per regel en van de offerte) gaan nooit naar de klant.
    const customerData = withoutInternalNotes(quote.data);
    const lines = customerData.lines;
    const out = { ...rest, data: { ...customerData, lines }, totals: Core.totals(quote.data), version: versionOf(quote.number, quote.data) };
    if (quote.data.layout === 'totaal') {
      // Zonder regelprijzen kan de klantpagina het totaal bij een andere
      // optiekeuze niet herberekenen; daarom per sectie en btw-tarief de som
      // van de vaste regels.
      const fixed = new Map();
      for (const line of quote.data.lines) {
        if (line.optional) continue;
        const key = `${line.section}|${line.vat}`;
        const current = fixed.get(key) || { section: line.section, vat: line.vat, amount: 0 };
        current.amount += Core.lineTotal(line);
        fixed.set(key, current);
      }
      out.fixed = [...fixed.values()];
      out.data = { ...customerData, lines: lines.map((line) => (line.optional ? line
        : { id: line.id, section: line.section, description: line.description, qty: line.qty, unit: line.unit, optional: false, selected: false })) };
    }
    if (quote.acceptance) {
      const acceptance = quote.acceptance;
      out.acceptance = { answer: acceptance.answer, name: acceptance.name, at: acceptance.at, via: acceptance.via, signature: acceptance.signature || null, reason: acceptance.reason || '', totalIncl: acceptance.totalIncl, contentHash: acceptance.contentHash || null, paymentDays: acceptance.paymentDays === undefined ? null : acceptance.paymentDays };
    }
    return out;
  }

  /**
   * Bouwt de query voor de offertelijst van een tenant, laatst gewijzigd eerst.
   * @param {{ tenantId: string, ownerId?: string|null, planId?: string|null, customerId?: string|null, limit?: number, offset?: number }} filters Tenant en filters (customerId: alleen de offertes van dat klantaccount, zonder concepten; limit en offset voor een pagina).
   * @returns {{ sql: string, countSql: string, args: Array, customerId: string|null }} De query, de telquery met dezelfde parameters en het klantfilter.
   */
  function listQuery({ tenantId, ownerId = null, planId = null, customerId = null, archive = 'verberg', limit = LIST_LIMIT, offset = 0 }) {
    const args = [tenantId];
    // Het filter staat apart (alleen kolommen van q), zodat de lijst- en de telquery precies dezelfde voorwaarden hebben.
    let filter = '';
    if (ownerId) { filter += ' AND q.owner_id = ?'; args.push(ownerId); }
    if (customerId) { filter += " AND q.customer_id = ? AND q.status <> 'concept'"; args.push(customerId); }
    if (planId) { filter += ' AND q.plan_id = ?'; args.push(String(planId)); }
    filter += archiveClause('q.archived_at', archive);
    const sql = `SELECT q.id, q.number, q.status, q.title, q.customer, q.plan_id, q.total_excl, q.total_incl, q.created_at, q.updated_at,
        ${jsonField(db, 'q.data', 'validUntil')} AS valid_until, q.owner_id, u.username AS owner_username, u.display_name AS owner_name,
        q.customer_id, c.display_name AS customer_name, q.view_count, q.viewed_at, q.responded_at, q.order_id, q.converted_at, o.number AS order_number
      FROM quotes q JOIN users u ON u.id = q.owner_id LEFT JOIN users c ON c.id = q.customer_id LEFT JOIN web_orders o ON o.tenant_id = q.tenant_id AND o.id = q.order_id
      WHERE q.tenant_id = ? AND q.deleted_at IS NULL${filter}
      ORDER BY q.updated_at DESC, q.id LIMIT ${pageSize(limit)} OFFSET ${pageOffset(offset)}`;
    return { sql, countSql: `SELECT COUNT(*) AS n FROM quotes q WHERE q.tenant_id = ? AND q.deleted_at IS NULL${filter}`, args, customerId };
  }

  /**
   * Zet de rijen van de lijstquery om naar offertes (een klant ziet niet dat de offerte intern is omgezet in een bestelling).
   * @param {object[]} rows De rijen van listQuery.
   * @param {string|null} customerId Het klantaccount als de lijst voor een klant is.
   * @returns {object[]} De offertes zonder inhoud.
   */
  const quotesFromRows = (rows, customerId) => rows.map((quoteRow) => {
    const quote = toQuote(quoteRow, false);
    if (customerId) { delete quote.order; delete quote.owner; }
    return quote;
  });

  /**
   * Lijst met offertes zonder inhoud, nieuwste wijziging eerst.
   * @param {string} tenantId Id van de tenant.
   * @param {object} [filters] ownerId, planId en customerId (alleen de offertes van dat klantaccount, zonder concepten).
   * @returns {object[]} De offertes zonder inhoud.
   */
  function list(tenantId, filters = {}) {
    const query = listQuery({ tenantId, ...filters });
    return quotesFromRows(prepare(query.sql).all(...query.args), query.customerId);
  }

  /**
   * Zelfde als list, maar via db.async: een trage lijstquery houdt de hoofdthread niet vast (zonder pool synchroon).
   * @param {string} tenantId Id van de tenant.
   * @param {object} [filters] Zie list.
   * @returns {Promise<object[]>} De offertes zonder inhoud.
   */
  async function listAsync(tenantId, filters = {}) {
    if (!db.async) return list(tenantId, filters);
    const query = listQuery({ tenantId, ...filters });
    return quotesFromRows(await db.async.all(query.sql, ...query.args), query.customerId);
  }

  /**
   * Eén pagina offertes met het totaal (de telquery draait alleen als de pagina vol is of niet bij het begin begint).
   * @param {string} tenantId Id van de tenant.
   * @param {object} [filters] Zie list, met limit en offset.
   * @returns {Promise<{ items: object[], total: number, truncated: boolean }>} De pagina, het totaal en of er meer zijn.
   */
  async function listPage(tenantId, filters = {}) {
    const page = { limit: pageSize(filters.limit), offset: pageOffset(filters.offset) };
    const items = await listAsync(tenantId, { ...filters, ...page });
    let total = items.length;
    if (items.length >= page.limit || page.offset > 0) {
      const query = listQuery({ tenantId, ...filters });
      const counted = db.async ? await db.async.get(query.countSql, ...query.args) : prepare(query.countSql).get(...query.args);
      total = Number(counted.n);
    }
    return pagedBody(items, total, page);
  }

  /**
   * Of een gebruiker een offerte mag bewerken: de eigenaar, of wie het recht offertes.alle heeft.
   * @param {object} user De gebruiker.
   * @param {object} quoteRow De offerterij (owner_id).
   * @returns {boolean} True als bewerken mag.
   */
  const canEdit = (user, quoteRow) => Roles.can(user, 'offertes') && (quoteRow.owner_id === user.id || Roles.can(user, 'offertes.alle'));

  /**
   * Zoekt een offerte op die de gebruiker mag bewerken (een klant bewerkt
   * nooit). Alleen de kolommen voor de controle en het bijwerken; inhoud en
   * akkoord blijven in de database tot ze nodig zijn.
   * @param {object} user De ingelogde gebruiker.
   * @param {string} id Id van de offerte.
   * @returns {object|null} De rij, of null.
   */
  function findEditable(user, id) {
    if (!Roles.can(user, 'offertes')) return null;
    const quoteRow = prepare(`SELECT id, tenant_id, owner_id, status, customer_id, share_hash, order_id, CASE WHEN acceptance IS NULL THEN 0 ELSE 1 END AS accepted
      FROM quotes WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL`).get(user.tenant_id, String(id));
    return quoteRow && canEdit(user, quoteRow) ? quoteRow : null;
  }

  // De volledige rij (met de naam van het klantaccount) in één query.
  const FULL_SQL = `SELECT q.id, q.tenant_id, q.owner_id, q.plan_id, q.number, q.status, q.title, q.customer, q.total_excl, q.total_incl,
      q.data, q.created_at, q.updated_at, q.customer_id, q.share_hash, q.share_token, q.share_url, q.shared_at, q.viewed_at,
      q.last_viewed_at, q.view_count, q.sent_at, q.sent_to, q.followup_count, q.followup_at, q.responded_at, q.acceptance, q.order_id, q.converted_at, o.number AS order_number, c.display_name AS customer_name
    FROM quotes q LEFT JOIN users c ON c.id = q.customer_id LEFT JOIN web_orders o ON o.tenant_id = q.tenant_id AND o.id = q.order_id`;
  /**
   * De volledige offerterij (met de naam van het klantaccount).
   * @param {string} id Id van de offerte.
   * @returns {object|undefined} De rij.
   */
  const fullRaw = (id) => prepare(`${FULL_SQL} WHERE q.id = ?`).get(id);
  /**
   * De volledige offerte in het formaat van de API.
   * @param {string} id Id van de offerte.
   * @returns {object} De offerte met inhoud.
   */
  const fullRow = (id) => toQuote(fullRaw(id), true);

  /**
   * Een offerte inzien: wie mag bewerken, plus de gekoppelde klant zodra de
   * offerte verzonden is (concepten blijven intern). Eén query; de rechten in JS.
   * @param {object} user De ingelogde gebruiker.
   * @param {string} id Id van de offerte.
   * @returns {object|null} De offerte (voor een klant via forCustomer), of null.
   */
  const get = (user, id) => {
    const quoteRow = prepare(`${FULL_SQL} WHERE q.tenant_id = ? AND q.id = ? AND q.deleted_at IS NULL`).get(user.tenant_id, String(id));
    if (!quoteRow) return null;
    if (canEdit(user, quoteRow)) return toQuote(quoteRow, true);
    return quoteRow.customer_id === user.id && quoteRow.status !== 'concept' ? forCustomer(toQuote(quoteRow, true)) : null;
  };

  /**
   * Het volgende offertenummer per tenant en jaar: <voorvoegsel><jaar>-0001.
   * Ook verwijderde offertes tellen mee, zodat een nummer nooit terugkomt.
   * @param {string} tenantId Id van de tenant.
   * @param {string} prefix Voorvoegsel uit het bedrijfsprofiel.
   * @param {string} year Het jaar van de offertedatum.
   * @returns {string} Het nummer.
   */
  function nextNumber(tenantId, prefix, year) {
    const head = `${prefix}${year}-`;
    let max = floorOf(prepare, tenantId, 'offertes', head);
    for (const existing of prepare('SELECT number FROM quotes WHERE tenant_id = ? AND substr(number, 1, ?) = ?').all(tenantId, head.length, head)) {
      const sequence = Number(existing.number.slice(head.length));
      if (Number.isInteger(sequence) && sequence > max) max = sequence;
    }
    return `${head}${String(max + 1).padStart(4, '0')}`;
  }

  /**
   * De kolommen die uit de inhoud volgen (titel, klant, totalen).
   * @param {object} data De opgeschoonde inhoud.
   * @returns {{ title: string, customer: string, totalExcl: number, totalIncl: number }} De kolomwaarden.
   */
  function fields(data) {
    const totals = Core.totals(data);
    return {
      title: data.title.trim() || data.planTitle.trim() || 'Offerte',
      customer: data.customer.name.trim(),
      totalExcl: totals.net,
      totalIncl: totals.total,
    };
  }

  /**
   * Maakt een offerte met een nieuw nummer.
   * @param {object} user De ingelogde gebruiker (eigenaar).
   * @param {object} rawData De inhoud (wordt opgeschoond).
   * @param {{ status?: string, prefix?: string, customerId?: string|null }} [options] Status, nummervoorvoegsel en klantaccount.
   * @returns {object} De nieuwe offerte.
   */
  function create(user, rawData, { status = 'concept', prefix = 'OF-', customerId = null } = {}) {
    const data = Core.sanitize(rawData);
    const columns = fields(data);
    return transaction(db, () => {
      const id = crypto.randomUUID();
      const timestamp = currentTimestamp();
      const number = nextNumber(user.tenant_id, prefix, data.date.slice(0, 4));
      prepare(`INSERT INTO quotes (id, tenant_id, owner_id, plan_id, number, status, title, customer, total_excl, total_incl, data, created_at, updated_at, customer_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`)
        .run(id, user.tenant_id, user.id, data.planId || null, number, STATUSES.includes(status) ? status : 'concept',
          columns.title, columns.customer, columns.totalExcl, columns.totalIncl, JSON.stringify(data), timestamp, timestamp, customerId || null);
      return fullRow(id);
    });
  }

  /**
   * Het akkoord dat wordt vastgelegd als een medewerker de status op Akkoord zet (zonder handtekening van de klant).
   * @param {object} user De medewerker die de status zet.
   * @param {string} number Offertenummer.
   * @param {object} data De opgeslagen offerte-inhoud.
   * @param {string} at Tijdstip van het akkoord.
   * @returns {object} Het acceptance-bewijs met via 'medewerker' en een hash van de inhoud.
   */
  function staffAcceptanceOf(user, number, data, at) {
    const totals = Core.totals(data);
    return {
      answer: 'akkoord', name: String(user.display_name || user.username || '').slice(0, 120), at, via: 'medewerker', userId: user.id || null,
      ip: '', forwardedFor: '', userAgent: '', signature: null, termsAccepted: false,
      options: data.lines.filter((line) => line.optional && line.selected).map((line) => line.id),
      reason: '', totalExcl: totals.net, totalIncl: totals.total,
      paymentDays: data.paymentDays === undefined ? null : data.paymentDays,
      contentHash: sha256(stableStringify({ number, data: withoutInternalNotes(data), totals })),
    };
  }

  /**
   * Slaat een offerte op. Na een vastgelegd akkoord ligt hij vast (bewijs van
   * wat er is geaccordeerd); wijzigen kan dan alleen in een kopie.
   * @param {object} user De ingelogde gebruiker.
   * @param {string} id Id van de offerte.
   * @param {object|undefined} rawData De inhoud; undefined = ongewijzigd.
   * @param {string|undefined} status De nieuwe status; undefined = ongewijzigd.
   * @param {string|null|undefined} customerId Klantaccount; undefined = ongewijzigd, null = ontkoppelen.
   * @returns {object|null} De offerte, { locked: true } of null.
   */
  function update(user, id, rawData, status, customerId) {
    return transaction(db, () => {
      const quoteRow = findEditable(user, id);
      if (!quoteRow) return null;
      // Na een vastgelegd akkoord ligt de offerte vast (bewijs van wat er is
      // geaccordeerd); wijzigen kan alleen in een kopie.
      if ((Number(quoteRow.accepted) || quoteRow.order_id) && (rawData !== undefined || (status !== undefined && status !== quoteRow.status))) return { locked: true };
      const data = rawData === undefined ? JSON.parse(prepare('SELECT data FROM quotes WHERE id = ?').get(quoteRow.id).data) : Core.sanitize(rawData);
      const columns = fields(data);
      const newStatus = STATUSES.includes(status) ? status : quoteRow.status;
      const newCustomerId = customerId === undefined ? quoteRow.customer_id : customerId || null;
      const now = currentTimestamp();
      // Een medewerker die de status op Akkoord zet, legt daarmee ook een digitaal akkoord vast: de offerte ligt dan vast.
      const staffAcceptance = newStatus === 'akkoord' && quoteRow.status !== 'akkoord' && !Number(quoteRow.accepted)
        ? staffAcceptanceOf(user, prepare('SELECT number FROM quotes WHERE tenant_id = ? AND id = ?').get(quoteRow.tenant_id, quoteRow.id).number, data, now)
        : null;
      prepare(`UPDATE quotes SET plan_id = ?, status = ?, title = ?, customer = ?, total_excl = ?, total_incl = ?, data = ?, updated_at = ?, customer_id = ? WHERE id = ?`)
        .run(data.planId || null, newStatus, columns.title, columns.customer, columns.totalExcl, columns.totalIncl, JSON.stringify(data), now, newCustomerId, quoteRow.id);
      if (staffAcceptance) prepare('UPDATE quotes SET acceptance = ?, responded_at = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(staffAcceptance), now, quoteRow.tenant_id, quoteRow.id);
      return fullRow(quoteRow.id);
    });
  }

  /**
   * Legt de reactie van de klant vast op een verzonden offerte (via de
   * openbare link of een klantaccount). Akkoord: naam, handtekening, akkoord
   * met de voorwaarden en de gekozen opties; de offerte ligt daarna vast, met
   * een hash van de geaccordeerde inhoud.
   * @param {object|null} quoteRow De volledige offerterij.
   * @param {string} answer 'akkoord' of 'afgewezen'.
   * @param {object} input name, terms, signature, options en reason.
   * @param {object} who ip, forwardedFor, userAgent, via en userId.
   * @returns {{ quote: object, row: object }|{ error: string, status?: string, message?: string }} De offerte en de rij, of een fout.
   */
  function decide(quoteRow, answer, input, who) {
    if (!quoteRow || quoteRow.status === 'concept') return { error: 'not_found' };
    if (quoteRow.status !== 'verzonden' || quoteRow.acceptance || Number(quoteRow.accepted)) return { error: 'answered', status: quoteRow.status };
    let data = JSON.parse(quoteRow.data);
    if (answer === 'akkoord' && data.validUntil && data.validUntil < Core.today()) return { error: 'expired' };
    const name = String(input.name || '').trim().slice(0, 120);
    if (answer === 'akkoord') {
      if (name.length < 2) return { error: 'invalid', message: 'Vul uw naam in.' };
      if (input.terms !== true) return { error: 'invalid', message: 'Ga akkoord met de voorwaarden.' };
      if (!validSignature(input.signature)) return { error: 'invalid', message: 'Zet uw handtekening.' };
      // De klant tekent voor wat hij zag: is de offerte intussen aangepast, dan eerst opnieuw laden.
      if (input.version !== versionOf(quoteRow.number, data)) return { error: 'changed' };
      data = Core.sanitize(Core.chooseOptions(data, input.options));
    }
    const at = currentTimestamp();
    const totals = Core.totals(data);
    const acceptance = {
      answer, name, at, via: who.via, userId: who.userId || null,
      ip: who.ip || '', forwardedFor: String(who.forwardedFor || '').slice(0, 100), userAgent: String(who.userAgent || '').slice(0, 300),
      signature: answer === 'akkoord' ? input.signature : null,
      termsAccepted: answer === 'akkoord',
      options: data.lines.filter((line) => line.optional && line.selected).map((line) => line.id),
      reason: answer === 'afgewezen' ? String(input.reason || '').trim().slice(0, 1000) : '',
      totalExcl: totals.net, totalIncl: totals.total,
      // De betaaltermijn waarmee de klant akkoord ging (ook onderdeel van de inhoud hieronder).
      paymentDays: data.paymentDays === undefined ? null : data.paymentDays,
      contentHash: sha256(stableStringify({ number: quoteRow.number, data: withoutInternalNotes(data), totals })),
    };
    return transaction(db, () => {
      const current = prepare('SELECT status, CASE WHEN acceptance IS NULL THEN 0 ELSE 1 END AS accepted FROM quotes WHERE id = ?').get(quoteRow.id);
      if (current.status !== 'verzonden' || Number(current.accepted)) return { error: 'answered', status: current.status };
      const columns = fields(data);
      prepare('UPDATE quotes SET status = ?, data = ?, total_excl = ?, total_incl = ?, acceptance = ?, responded_at = ?, updated_at = ? WHERE id = ?')
        .run(answer, JSON.stringify(data), columns.totalExcl, columns.totalIncl, JSON.stringify(acceptance), at, at, quoteRow.id);
      const raw = fullRaw(quoteRow.id);
      return { quote: toQuote(raw, true), row: raw };
    });
  }

  /**
   * Reactie van een klantaccount (in de app) op een eigen offerte.
   * @param {object} user De klant.
   * @param {string} id Id van de offerte.
   * @param {string} answer 'akkoord' of 'afgewezen'.
   * @param {object} [input] Zie decide.
   * @param {object} [who] ip, forwardedFor en userAgent.
   * @returns {object} Zie decide; de offerte zoals de klant hem ziet.
   */
  function respond(user, id, answer, input = {}, who = {}) {
    const quoteRow = prepare('SELECT id, tenant_id, number, status, data, CASE WHEN acceptance IS NULL THEN 0 ELSE 1 END AS accepted FROM quotes WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL AND customer_id = ?').get(user.tenant_id, String(id), user.id);
    const out = decide(quoteRow, answer, input, { ...who, via: 'account', userId: user.id });
    return out.quote ? { ...out, quote: forCustomer(out.quote) } : out;
  }

  // ---------- Openbare link ----------
  /**
   * Maakt de openbare link (of houdt de bestaande, de klant heeft hem misschien
   * al); de offerte gaat dan naar Verzonden.
   * @param {object} user De ingelogde gebruiker.
   * @param {string} id Id van de offerte.
   * @param {string} url Adres van de openbare pagina (validShareBase).
   * @returns {{ quote: object }|{ error: string }} De offerte, of de fout invalid_url of not_found.
   */
  function share(user, id, url) {
    const base = validShareBase(url);
    if (!base) return { error: 'invalid_url' };
    return transaction(db, () => {
      const quoteRow = findEditable(user, id);
      if (!quoteRow) return { error: 'not_found' };
      if (quoteRow.share_hash) {
        // Bestaande link houden (de klant heeft hem misschien al); alleen de basis bijwerken.
        prepare('UPDATE quotes SET share_url = ? WHERE id = ?').run(base, quoteRow.id);
      } else {
        const token = crypto.randomBytes(24).toString('base64url');
        prepare(`UPDATE quotes SET share_hash = ?, share_token = ?, share_url = ?, shared_at = ?, view_count = 0, viewed_at = NULL, last_viewed_at = NULL,
          status = CASE WHEN status = 'concept' THEN 'verzonden' ELSE status END, updated_at = ? WHERE id = ?`)
          .run(sha256(token), vault.seal(token, tokenContext(quoteRow)), base, currentTimestamp(), currentTimestamp(), quoteRow.id);
      }
      return { quote: fullRow(quoteRow.id) };
    });
  }

  /**
   * Trekt de openbare link in; de oude link werkt niet meer.
   * @param {object} user De ingelogde gebruiker.
   * @param {string} id Id van de offerte.
   * @returns {object|null} De offerte, of null.
   */
  function unshare(user, id) {
    const quoteRow = findEditable(user, id);
    if (!quoteRow) return null;
    prepare('UPDATE quotes SET share_hash = NULL, share_token = NULL, shared_at = NULL WHERE id = ?').run(quoteRow.id);
    return fullRow(quoteRow.id);
  }

  /**
   * Legt vast dat de offerte per e-mail is verstuurd (een concept gaat naar Verzonden).
   * @param {string} id Id van de offerte.
   * @param {string} to De ontvangers.
   */
  function markSent(id, to) {
    // Opnieuw mailen start de opvolging opnieuw (aantal en tijdstip van de herinneringen terug op nul).
    prepare("UPDATE quotes SET sent_at = ?, sent_to = ?, followup_count = 0, followup_at = NULL, status = CASE WHEN status = 'concept' THEN 'verzonden' ELSE status END WHERE id = ?").run(currentTimestamp(), String(to).slice(0, 400), id);
  }

  /**
   * Verzonden offertes zonder antwoord waarvan de laatste mail (of herinnering) lang genoeg geleden is voor een herinnering.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} cutoff Tijdstip (ISO): alleen offertes waarvan de laatste mail op of voor dit moment ging.
   * @param {number} maxReminders Hoogstens zoveel herinneringen per offerte.
   * @param {number} limit Maximaal aantal offertes.
   * @param {string} [oldest] Tijdstip (ISO): offertes die vóór dit moment zijn verstuurd krijgen geen herinnering meer (voorkomt een bulkmail naar oude offertes bij het aanzetten).
   * @returns {object[]} De volledige offerterijen, oudste eerst.
   */
  function followUpDue(tenantId, cutoff, maxReminders, limit, oldest = '') {
    return prepare(`${FULL_SQL} WHERE q.tenant_id = ? AND q.deleted_at IS NULL AND q.status = 'verzonden' AND q.acceptance IS NULL
      AND q.sent_at IS NOT NULL AND q.sent_to IS NOT NULL AND q.followup_count < ? AND COALESCE(q.followup_at, q.sent_at) <= ? AND q.sent_at >= ?
      ORDER BY COALESCE(q.followup_at, q.sent_at) LIMIT ?`).all(tenantId, maxReminders, cutoff, oldest || '1970-01-01T00:00:00.000Z', limit);
  }

  /**
   * Legt een herinnering vast voordat hij wordt verstuurd; lukt dat niet (een andere ronde was eerst, of de offerte is intussen
   * beantwoord), dan wordt er niets verstuurd.
   * @param {object} quoteRow De rij uit followUpDue.
   * @param {string} at Tijdstip van de herinnering (ISO).
   * @param {number} [finalCount] Zet het aantal direct op dit getal (offerte voorgoed overslaan) in plaats van één erbij.
   * @returns {boolean} True als deze aanroep de herinnering heeft vastgelegd.
   */
  function claimFollowUp(quoteRow, at, finalCount) {
    const count = Number(quoteRow.followup_count) || 0;
    return prepare("UPDATE quotes SET followup_count = ?, followup_at = ? WHERE tenant_id = ? AND id = ? AND followup_count = ? AND status = 'verzonden' AND acceptance IS NULL")
      .run(finalCount === undefined ? count + 1 : finalCount, at, quoteRow.tenant_id, quoteRow.id, count).changes > 0;
  }

  /**
   * Draait een vastgelegde herinnering terug als het versturen mislukte.
   * @param {object} quoteRow De rij uit followUpDue (met de oude stand).
   * @returns {void}
   */
  function releaseFollowUp(quoteRow) {
    const count = Number(quoteRow.followup_count) || 0;
    prepare('UPDATE quotes SET followup_count = ?, followup_at = ? WHERE tenant_id = ? AND id = ? AND followup_count = ?')
      .run(count, quoteRow.followup_at || null, quoteRow.tenant_id, quoteRow.id, count + 1);
  }

  /**
   * Zet een offerte die door het maken van de link op Verzonden kwam, maar waarvan de mail mislukte, terug naar concept (en trekt de link in).
   * Doet niets als er al een mail is verstuurd.
   * @param {string} tenantId De organisatie van de gebruiker.
   * @param {string} id Id van de offerte.
   */
  function restoreDraft(tenantId, id) {
    prepare("UPDATE quotes SET status = 'concept', share_hash = NULL, share_token = NULL, shared_at = NULL WHERE tenant_id = ? AND id = ? AND status = 'verzonden' AND sent_at IS NULL").run(tenantId, id);
  }

  /**
   * Zoekt een offerte op het token van de openbare link (over alle tenants;
   * het token is het enige geheim). De volledige rij, zodat publicView en
   * decide niet opnieuw hoeven te lezen. Een verlopen link telt als onbekend.
   * @param {string} token Het token.
   * @returns {object|null} De rij, of null.
   */
  function byToken(token) {
    if (typeof token !== 'string' || !/^[A-Za-z0-9_-]{20,64}$/.test(token)) return null;
    const quoteRow = prepare(`${FULL_SQL} WHERE q.share_hash = ? AND q.deleted_at IS NULL AND q.archived_at IS NULL`).get(sha256(token)) || null;
    if (!quoteRow) return null;
    // Verlopen link (G-02): 180 dagen na delen, of 90 dagen na de geldigheidsdatum als die later ligt.
    const data = parseJson(quoteRow.data) || {};
    return linkExpired({ sharedAt: quoteRow.shared_at, referenceDate: data.validUntil }) ? null : quoteRow;
  }

  /**
   * Telt een bezoek aan de openbare link.
   * @param {object} quoteRow De offerterij.
   */
  function markViewed(quoteRow) {
    const timestamp = currentTimestamp();
    prepare('UPDATE quotes SET viewed_at = COALESCE(viewed_at, ?), last_viewed_at = ?, view_count = view_count + 1 WHERE id = ?').run(timestamp, timestamp, quoteRow.id);
  }

  /**
   * Wat de klant via de link ziet: zoals een klantaccount, zonder interne velden.
   * @param {object} quoteRow Een volledige rij (byToken, decide) of alleen { id }.
   * @returns {object} De offerte.
   */
  function publicView(quoteRow) {
    const raw = quoteRow.customer_name !== undefined && quoteRow.data !== undefined ? quoteRow : fullRaw(quoteRow.id);
    const { owner, customerId, customerAccount, planId, viewedAt, respondedAt, ...rest } = forCustomer(toQuote(raw, true));
    return rest;
  }

  /**
   * De openbare link van een offerte.
   * @param {object} quoteRow De volledige offerterij.
   * @returns {string|null} De link, of null.
   */
  const shareLink = (quoteRow) => shareOf(quoteRow).url;

  /**
   * Verwijdert een offerte (zacht: deleted_at).
   * @param {object} user De ingelogde gebruiker.
   * @param {string} id Id van de offerte.
   * @returns {boolean} Of de offerte gevonden is.
   */
  function remove(user, id) {
    const quoteRow = findEditable(user, id);
    if (!quoteRow) return false;
    prepare('UPDATE quotes SET deleted_at = ? WHERE id = ?').run(currentTimestamp(), quoteRow.id);
    return true;
  }

  /**
   * Nummer van een geaccordeerde offerte; verwijderen daarvan vraagt een extra
   * bevestiging met het offertenummer.
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de offerte.
   * @returns {string|null} Het nummer, of null als de offerte niet akkoord is.
   */
  function acceptedNumber(tenantId, id) {
    const quoteRow = prepare('SELECT number, status FROM quotes WHERE tenant_id = ? AND id = ?').get(tenantId, String(id));
    return quoteRow && quoteRow.status === 'akkoord' ? quoteRow.number : null;
  }

  /**
   * Of de offerte is omgezet naar een bestelling (die verwijst ernaar, dus gewoon verwijderen mag niet).
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de offerte.
   * @returns {boolean} True als de offerte een bestelling heeft.
   */
  function isConverted(tenantId, id) {
    const quoteRow = prepare('SELECT order_id FROM quotes WHERE tenant_id = ? AND id = ?').get(tenantId, String(id));
    return Boolean(quoteRow && quoteRow.order_id);
  }

  /**
   * Wist een offerte definitief (AVG-verzoek), ook een al verwijderde. Het nummer wordt vastgelegd en komt nooit terug.
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de offerte.
   * @returns {boolean} Of er iets is gewist.
   */
  function purge(tenantId, id) {
    const row = prepare('SELECT number FROM quotes WHERE tenant_id = ? AND id = ?').get(tenantId, String(id));
    if (row) recordFloor(prepare, tenantId, 'offertes', row.number);
    return prepare('DELETE FROM quotes WHERE tenant_id = ? AND id = ?').run(tenantId, String(id)).changes > 0;
  }

  return { list, listAsync, listPage, get, create, update, respond, decide, versionOfRow, share, unshare, markSent, followUpDue, claimFollowUp, releaseFollowUp, restoreDraft, byToken, markViewed, publicView, shareLink, remove, purge, acceptedNumber, isConverted, nextNumber };
}

/**
 * Maakt tekst veilig voor in HTML.
 * @param {*} value De tekst.
 * @returns {string} De tekst met &, <, >, " en ' als entiteit.
 */
const escHtml = (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));

/**
 * Stelt een e-mail in huisstijl op (zie platform/mail-layout.js): platte tekst en HTML met alinea's, ondertekening en optioneel een knop.
 * @param {object} profile Het bedrijfsprofiel (naam, telefoon, e-mail, website).
 * @param {string[]} paragraphs De alinea's (lege vallen weg).
 * @param {{ label: string, href: string }|null} [button] De knop, of null.
 * @param {object} [style] De opmaak van de organisatie (`mailStyleOf(settings)`); zonder opmaak de vaste standaard.
 * @returns {{ text: string, html: string }} De twee versies van het bericht.
 */
function mailBody(profile, paragraphs, button, style) {
  return renderMail(profile, paragraphs, button, style);
}

/**
 * Registreert de API-routes voor offertes, de openbare link en de mailserver.
 * Opstellen en bewerken: recht 'offertes' (beheerder, installateur); een
 * klant ziet alleen de verzonden offertes die aan zijn account hangen en kan
 * die accepteren of afwijzen.
 * @param {object} app De Express-app.
 * @param {object} ctx quotes, tenantOf(req), settingsOf(req), customersOf(req), searchCustomers(req, search), identify, requireUser, requireAdmin, requireRight, requireJson, audit en optioneel settingsForTenant, themeOf, tenantActive, mailerFor, remoteIp, publicLimiter, planReviewOf en onAccepted(tenantId, quoteId) (na een akkoord).
 */
function registerQuoteRoutes(app, ctx) {
  const { quotes, identify, requireAdmin, requireRight, requireJson, settingsOf, customersOf, audit } = ctx;
  // Openbare link: instellingen van de tenant van de offerte, en geen
  // uitgeschakelde tenants. mailerFor is te vervangen in tests.
  const settingsForTenant = ctx.settingsForTenant;
  // Kleurthema van de tenant voor de openbare pagina (CSS-variabelen).
  const themeOf = ctx.themeOf || (() => null);
  const tenantActive = ctx.tenantActive || (() => true);
  const scopeToTenant = ctx.scopeToTenant || (() => {});
  const mailerFor = ctx.mailerFor || ((settings) => createMailer(settings));
  const remoteIp = ctx.remoteIp || ((req) => req.socket?.remoteAddress || '');
  const publicLimiter = ctx.publicLimiter || ((req, res, next) => next());
  /**
   * Gegevens van de bezoeker voor het akkoordbewijs.
   * @param {object} req Het Express-verzoek.
   * @returns {{ ip: string, forwardedFor: string, userAgent: string }} IP-adres, opgegeven adres achter een proxy en browser.
   */
  const who = (req) => ({
    ip: remoteIp(req),
    // Achter Cloudflare/een proxy: het opgegeven adres van de bezoeker (ter informatie).
    forwardedFor: req.headers['cf-connecting-ip'] || String(req.headers['x-forwarded-for'] || '').split(',')[0].trim(),
    userAgent: req.headers['user-agent'] || '',
  });
  /**
   * Stuurt het antwoord 404 "offerte niet gevonden".
   * @param {object} res Het Express-antwoord.
   * @returns {object} Het antwoord.
   */
  const notFound = (res) => res.status(404).json({ error: 'not_found', message: 'Offerte niet gevonden.' });
  /**
   * Of de inhoud van een offerte een object is.
   * @param {*} data De inhoud uit het verzoek.
   * @returns {boolean} True bij een gewoon object.
   */
  const validData = (data) => data && typeof data === 'object' && !Array.isArray(data);
  /**
   * Of een status ontbreekt of bestaat.
   * @param {*} status De status uit het verzoek.
   * @returns {boolean} True als hij bruikbaar is.
   */
  const validStatus = (status) => status === undefined || STATUSES.includes(status);
  const requireQuotes = requireRight('offertes');

  /**
   * Klantaccount voor een offerte: leeg (geen) of een actieve klant van de organisatie.
   * @param {object} req Het Express-verzoek.
   * @param {*} raw Het id uit het verzoek.
   * @returns {{ value: string|null|undefined }|{ error: boolean }} Het id (undefined = ongewijzigd), of een fout.
   */
  function customerIdOf(req, raw) {
    if (raw === undefined) return { value: undefined };
    if (raw === null || raw === '') return { value: null };
    return customersOf(req).some((customer) => customer.id === String(raw)) ? { value: String(raw) } : { error: true };
  }
  /**
   * Stuurt het antwoord 400 "onbekend klantaccount".
   * @param {object} res Het Express-antwoord.
   * @returns {object} Het antwoord.
   */
  const badCustomer = (res) => res.status(400).json({ error: 'invalid_customer', message: 'Onbekend klantaccount.' });

  // Bedrijfsgegevens en standaardwaarden voor op de offerte (geen geheimen).
  // Ook een klant heeft ze nodig om de offerte te kunnen tonen; de interne
  // kostprijs per uur alleen voor wie beheert of de nacalculatie ziet.
  app.get('/api/quote-profile', (req, res) => {
    const user = identify(req);
    if (!user) return res.status(401).json({ error: 'not_logged_in', message: 'Log eerst in.' });
    const settings = settingsOf(req);
    const profile = settings.get('quoteProfile');
    const internal = Roles.can(user, 'beheer') || Roles.can(user, 'nacalculatie');
    // Alleen wie met offertes, werk, planning of facturen werkt krijgt de tarieven en de opslag; elk ander account (klant, picker, een eigen rol zonder die rechten) alleen de documentgegevens (BV-12).
    const seesRates = ['offertes', 'werkorders', 'planning', 'facturen'].some((right) => Roles.can(user, right)) || internal;
    res.json({ profile: !seesRates ? customerProfile(profile) : internal ? profile : withoutInternal(profile), canEdit: Roles.can(user, 'beheer'), mail: Roles.can(user, 'offertes') && mailerFor(settings).configured(),
      // De opmaak van de afgedrukte documenten (logo, kop, kleuren, lettertype, voettekst), zie shared/doc-layout.js.
      documentLayout: sanitizeDocumentLayout(settings.get('documentLayout')) });
  });

  app.put('/api/quote-profile', requireJson, requireAdmin, (req, res) => {
    const settings = settingsOf(req);
    const next = sanitizeProfile({ ...settings.get('quoteProfile'), ...(validData(req.body?.profile) ? req.body.profile : {}) });
    settings.update({ quoteProfile: next }, req.user?.id);
    audit(req, 'instellingen_gewijzigd', { fields: ['quoteProfile'] });
    res.json({ profile: settings.get('quoteProfile') });
  });

  // Offertesjablonen: kiezen mag elke medewerker met het recht offertes, bewaren en verwijderen alleen de beheerder.
  app.get('/api/quote-templates', requireQuotes, (req, res) => {
    res.set('Cache-Control', 'no-store');
    res.json(sanitizeQuoteTemplates(settingsOf(req).get('quoteTemplates')));
  });

  app.put('/api/quote-templates', requireJson, requireAdmin, (req, res) => {
    const settings = settingsOf(req);
    const result = upsertTemplate(sanitizeQuoteTemplates(settings.get('quoteTemplates')), req.body && req.body.template);
    if (result.error === 'too_many') return res.status(400).json({ error: result.error, message: `Er kunnen hoogstens ${MAX_TEMPLATES} sjablonen zijn; verwijder er eerst een.` });
    if (result.error === 'too_many_lines') return res.status(400).json({ error: result.error, message: `Een sjabloon kan hoogstens ${MAX_TEMPLATE_LINES} regels hebben; haal er een paar weg of splits het in twee sjablonen.` });
    if (result.error) return res.status(400).json({ error: result.error, message: 'Geef het sjabloon een naam en minstens een tekst of een regel.' });
    settings.update({ quoteTemplates: result.config }, req.user?.id);
    audit(req, 'offertesjabloon_bewaard', { name: result.template.name });
    res.json({ template: result.template, templates: result.config.templates });
  });

  app.delete('/api/quote-templates/:id', requireAdmin, (req, res) => {
    const settings = settingsOf(req);
    const current = sanitizeQuoteTemplates(settings.get('quoteTemplates'));
    const removed = current.templates.find((template) => template.id === req.params.id);
    if (!removed) return res.status(404).json({ error: 'not_found', message: 'Sjabloon niet gevonden.' });
    const config = { templates: current.templates.filter((template) => template.id !== removed.id) };
    settings.update({ quoteTemplates: config }, req.user?.id);
    audit(req, 'offertesjabloon_verwijderd', { name: removed.name });
    res.json({ templates: config.templates });
  });

  /**
   * Het adres dat bij PDOK moet kloppen: dat van de klant op de offerte, behalve bij een afnemer in een ander EU-land waarvan het btw-nummer door VIES geldig is bevonden (zie checkVatShift): dat adres ligt buiten PDOK en wordt vrij getypt.
   * @param {object} req Het verzoek (met req.vatShiftChecked uit checkVatShift).
   * Een adres met een Nederlandse postcode (vier cijfers en twee letters) wordt altijd gecontroleerd: dat is geen adres buiten Nederland.
   * @returns {string|undefined} Het adres om te controleren, of niets als er niets te controleren valt.
   */
  function addressToVerify(req) {
    const data = req.body && req.body.data;
    const address = data && data.customer && data.customer.address;
    if (req.vatShiftChecked && !/\b\d{4}\s?[A-Za-z]{2}\b/.test(String(address || ''))) return undefined;
    return address;
  }

  /**
   * Het afwijkende afleveradres van de offerte dat bij PDOK moet kloppen, met dezelfde uitzondering voor een afnemer in een ander EU-land als het adres van de klant (zie addressToVerify).
   * @param {object} req Het verzoek (met req.vatShiftChecked uit checkVatShift).
   * @returns {string|undefined} Het afleveradres om te controleren, of niets als het gelijk is aan het adres van de klant of niet te controleren valt.
   */
  function deliveryToVerify(req) {
    const data = req.body && req.body.data;
    const delivery = data && data.delivery;
    if (!delivery || delivery.same !== false) return undefined;
    const address = delivery.address;
    if (req.vatShiftChecked && !/\b\d{4}\s?[A-Za-z]{2}\b/.test(String(address || ''))) return undefined;
    return address;
  }

  /**
   * Het bewijs van de controle bij VIES dat op de opgeslagen offerte staat en nog mag worden hergebruikt: hetzelfde nummer met de uitkomst geldig, of onbereikbaar van minder dan een minuut geleden.
   * @param {object|null} stored De opgeslagen offerte.
   * @param {string} number Het genormaliseerde btw-nummer van het verzoek.
   * @returns {{ status: string, checkedAt: string, requestId: string, name: string }|null} Het bewijs, of niets als VIES gevraagd moet worden.
   */
  function storedEvidence(stored, number) {
    const before = stored && stored.data && stored.data.vatShift;
    const age = before && before.checkedAt ? Date.now() - Date.parse(before.checkedAt) : Infinity;
    const reusable = before && before.on === true && before.number === number && (before.status === 'geldig' || (before.status === 'onbereikbaar' && age < 60 * 1000));
    return reusable ? { status: before.status, checkedAt: before.checkedAt, requestId: before.requestId, name: before.name } : null;
  }

  /**
   * Controleert "btw verlegd" op een offerte bij VIES (zie storedEvidence voor hergebruik van het bewaarde bewijs).
   * @param {object} req Het verzoek.
   * @param {object|undefined} data De ruwe offertegegevens.
   * @param {object|null} [stored] De opgeslagen offerte.
   * @returns {Promise<{ data: object|undefined, checked?: boolean }|{ error: string, message: string }>} De gegevens met bewijs (checked = de server heeft vastgesteld dat VIES het nummer geldig noemt), of de fout.
   */
  async function applyVatShift(req, data, stored = null) {
    const shift = data && data.vatShift;
    const number = shift ? normalizeVatNumber(shift.number) : '';
    if (!shift || shift.on !== true || !number) return { data };
    if (!validVatNumber(number) || number.startsWith('NL')) {
      return { error: 'invalid_vat_number', message: 'Btw verleggen kan alleen met een geldig btw-nummer uit een ander EU-land dan Nederland.' };
    }
    const evidence = storedEvidence(stored, number);
    if (evidence) return { data: { ...data, vatShift: { on: true, number, ...evidence } }, checked: evidence.status === 'geldig' };
    const requester = normalizeVatNumber(settingsOf(req).get('quoteProfile').vatNumber);
    const result = ctx.vies ? await ctx.vies.check(number, validVatNumber(requester) ? requester : '') : { status: 'onbereikbaar', checkedAt: new Date().toISOString(), requestId: '', name: '' };
    if (result.status === 'ongeldig') {
      return { error: 'vat_invalid', message: `Het btw-nummer ${number} is volgens VIES (de btw-database van de EU) niet geldig, dus de btw kan niet worden verlegd.` };
    }
    return { data: { ...data, vatShift: { on: true, number, status: result.status, checkedAt: result.checkedAt, requestId: result.requestId, name: result.name } }, checked: result.status === 'geldig' };
  }

  const viesPerUser = createRateLimiter({ windowMs: 60 * 1000, max: 20, keyFn: (req) => `vies:${req.user.tenant_id}|${req.user.id}` });

  /**
   * Middleware voor het opslaan van een offerte: controleert "btw verlegd" bij VIES vóór de adrescontrole, zodat het PDOK-adres alleen vervalt bij een nummer dat VIES geldig noemt.
   * Zet req.vatShiftChecked en vervangt req.body.data door de gegevens met het bewijs van de server.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {Function} next De volgende stap.
   * @returns {Promise<void>}
   */
  async function checkVatShift(req, res, next) {
    try {
      const data = req.body && req.body.data;
      if (!validData(data)) return next();
      const stored = req.params.id ? quotes.get(req.user, req.params.id) : null;
      // Een offerte die niet van jou is (of niet bestaat) krijgt straks een 404, en een geaccordeerde ligt vast (409): daar hoeft VIES niet voor te worden gevraagd.
      if (req.params.id && (!stored || stored.acceptance)) return next();
      /**
       * Controleert het nummer en gaat door naar de adrescontrole.
       * @returns {Promise<void>}
       */
      const proceed = async () => {
        try {
          const shifted = await applyVatShift(req, data, stored);
          if (shifted.error) return res.status(shifted.error === 'vat_invalid' ? 409 : 400).json({ error: shifted.error, message: shifted.message });
          req.body.data = shifted.data;
          req.vatShiftChecked = shifted.checked === true;
          return next();
        } catch (error) {
          return next(error);
        }
      };
      const number = data.vatShift && data.vatShift.on === true ? normalizeVatNumber(data.vatShift.number) : '';
      // Een nieuwe vraag aan VIES telt mee voor de limiet per gebruiker; hergebruik van bewaard bewijs niet.
      if (number && !storedEvidence(stored, number)) return viesPerUser(req, res, proceed);
      return proceed();
    } catch (error) {
      next(error);
    }
  }

  // Klantaccounts om een offerte aan te koppelen.
  // Zoekt klanten voor de klantkeuze (tot 20, op naam, bedrijf, e-mail, telefoon of adres), met de gegevens die de offerte invult.
  app.get('/api/quote-customers', requireQuotes, async (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const defaultDays = defaultPaymentDays(req);
    // De betaaltermijn van de klant, of de standaard als die er niet is: de klantkeuze vult dat in op de offerte.
    res.json({ items: (await ctx.searchCustomers(req, String(req.query.q || '').slice(0, 100))).map((customer) => ({ ...customer, paymentDays: customer.paymentDays ?? defaultDays })) });
  });

  // Eigen offertes; beheerders en installateurs zien met ?all=1 die van
  // iedereen, een klant alleen de offertes voor zijn account.
  app.get('/api/quotes', async (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const user = identify(req);
    if (!user) return res.json({ items: [] });
    if (!Roles.can(user, 'offertes')) {
      return res.json(Roles.can(user, 'offertes.klant') ? await quotes.listPage(user.tenant_id, { customerId: user.id, ...pageOf(req.query) }) : { items: [], total: 0, truncated: false });
    }
    const all = req.query.all === '1' && Roles.can(user, 'offertes.alle');
    res.json(await quotes.listPage(user.tenant_id, { ownerId: all ? null : user.id, planId: req.query.plan || null, archive: archiveModeOf(req.query.archief), ...pageOf(req.query) }));
  });

  app.get('/api/quotes/:id', (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const user = identify(req);
    const quote = user && quotes.get(user, req.params.id);
    if (!quote) return notFound(res);
    res.json(quote);
  });

  /**
   * De standaard betaaltermijn van de organisatie (factuurinstellingen), in dagen.
   * @param {object} req Het verzoek.
   * @returns {number} Het aantal dagen.
   */
  const defaultPaymentDays = (req) => InvoiceCore.sanitizeSettings(settingsOf(req).get('invoicing')).paymentDays;

  /**
   * Vult de betaaltermijn van een offerte in met de standaard uit de factuurinstellingen als er nog geen is gekozen, zodat elke opgeslagen offerte een vaste termijn heeft.
   * @param {object} req Het verzoek.
   * @param {object} data De offertegegevens uit het verzoek.
   * @returns {object} De gegevens met een betaaltermijn.
   */
  const withPaymentDays = (req, data) => (Core.sanitizePaymentDays(data.paymentDays) !== null ? data : { ...data, paymentDays: defaultPaymentDays(req) });

  app.post('/api/quotes', requireJson, requireQuotes, checkVatShift, requireVerifiedAddress(ctx.addressGuard, addressToVerify), requireVerifiedAddress(ctx.addressGuard, deliveryToVerify), (req, res) => {
    const body = req.body || {};
    if (!validData(body.data) || !validStatus(body.status)) return res.status(400).json({ error: 'invalid_quote', message: 'Ongeldige offerte.' });
    const data = withPaymentDays(req, body.data);
    const { status } = body;
    const customerChoice = customerIdOf(req, req.body.customerId);
    if (customerChoice.error) return badCustomer(res);
    // Uit een plan dat (nog) niet is goedgekeurd geen offerte (een verwijderd
    // plan blokkeert niet: de offerte blijft los daarvan bestaan).
    const review = data.planId && ctx.planReviewOf ? ctx.planReviewOf(req.user.tenant_id, data.planId) : null;
    if (review && review !== 'goedgekeurd') return res.status(409).json({ error: 'plan_not_approved', message: 'Dit plan is nog niet goedgekeurd. Laat het eerst controleren en goedkeuren door een installateur.' });
    const prefix = settingsOf(req).get('quoteProfile').numberPrefix;
    const created = quotes.create(req.user, data, { status, prefix, customerId: customerChoice.value });
    // Een offerte die meteen als akkoord wordt aangemaakt krijgt ook de werkorder en de aanbetalingsfactuur (TE-10).
    if (created.status === 'akkoord') afterAccepted(req.tenantId || req.user.tenant_id, created.id);
    res.status(201).json(created);
  });

  app.put('/api/quotes/:id', requireJson, requireQuotes, checkVatShift, requireVerifiedAddress(ctx.addressGuard, addressToVerify, (req) => () => quotes.get(req.user, req.params.id)?.data?.customer?.address), requireVerifiedAddress(ctx.addressGuard, deliveryToVerify, (req) => () => quotes.get(req.user, req.params.id)?.data?.delivery?.address), (req, res) => {
    const body = req.body || {};
    if ((body.data !== undefined && !validData(body.data)) || !validStatus(body.status)) return res.status(400).json({ error: 'invalid_quote', message: 'Ongeldige offerte.' });
    const data = body.data === undefined ? undefined : withPaymentDays(req, body.data);
    const { status } = body;
    const customerChoice = customerIdOf(req, req.body.customerId);
    if (customerChoice.error) return badCustomer(res);
    const before = status === undefined ? null : quotes.get(req.user, req.params.id);
    // Terug van Akkoord naar een andere status kan niet zolang er een werkorder of aanbetalingsfactuur aan hangt (FU-10).
    if (before && before.status === 'akkoord' && status !== 'akkoord' && ctx.followUpsOf) {
      const followUps = ctx.followUpsOf(req.user.tenant_id, before.id);
      if (followUps.workOrder || followUps.deposit) return res.status(409).json({ error: 'status_locked', message: `Aan deze offerte hangt al ${followUps.workOrder && followUps.deposit ? 'een werkorder en een aanbetalingsfactuur' : followUps.workOrder ? 'een werkorder' : 'een aanbetalingsfactuur'}; de status kan niet meer terug. Verwijder of crediteer die eerst.` });
    }
    const wasAccepted = status !== 'akkoord' || (before || quotes.get(req.user, req.params.id))?.status === 'akkoord';
    const quote = quotes.update(req.user, req.params.id, data, status, customerChoice.value);
    if (!quote) return notFound(res);
    if (!wasAccepted && quote.status === 'akkoord') afterAccepted(req.tenantId || req.user.tenant_id, quote.id);
    if (quote.locked) return res.status(409).json({ error: 'locked', message: 'Deze offerte is digitaal beantwoord en ligt vast. Maak een kopie om iets te wijzigen.' });
    res.json(quote);
  });

  /**
   * Na een akkoord op een offerte (klantaccount, openbare link of medewerker): laat de werkorder klaarzetten als de organisatie dat wil.
   * Een fout daarbij laat het akkoord staan en wordt alleen gelogd.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} quoteId Id van de geaccordeerde offerte.
   * @returns {void}
   */
  function afterAccepted(tenantId, quoteId) {
    if (!ctx.onAccepted) return;
    try {
      ctx.onAccepted(tenantId, quoteId);
    } catch (error) {
      console.warn(`Werkorder bij akkoord op offerte ${quoteId} niet klaargezet: ${error.message}`);
    }
  }

  /**
   * Antwoord op een fout bij akkoord of afwijzen (klantaccount en openbare link).
   * @param {object} res Het Express-antwoord.
   * @param {{ error: string, status?: string, message?: string }} out De fout uit decide.
   * @returns {object} Het antwoord.
   */
  function decideError(res, out) {
    if (out.error === 'not_found') return notFound(res);
    if (out.error === 'answered') return res.status(409).json({ error: 'answered', message: `Deze offerte is al ${out.status === 'akkoord' ? 'geaccepteerd' : out.status === 'afgewezen' ? 'afgewezen' : 'beantwoord'}.` });
    if (out.error === 'expired') return res.status(409).json({ error: 'expired', message: 'Deze offerte is verlopen. Neem contact op voor een nieuwe offerte.' });
    if (out.error === 'changed') return res.status(409).json({ error: 'changed', message: 'Deze offerte is gewijzigd terwijl u hem bekeek. Laad de pagina opnieuw en controleer de offerte voordat u akkoord geeft.' });
    return res.status(400).json({ error: 'invalid', message: out.message || 'Ongeldige invoer.' });
  }
  /**
   * Of het antwoord akkoord of afgewezen is.
   * @param {*} answer Het antwoord uit het verzoek.
   * @returns {boolean} True bij een geldig antwoord.
   */
  const validAnswer = (answer) => answer === 'akkoord' || answer === 'afgewezen';

  /**
   * Na een akkoord of afwijzing: bevestiging naar de klant en bericht naar het
   * bedrijf, als er een mailserver is. Mislukt dat, dan blijft het akkoord staan.
   * @param {object} settings De instellingen van de tenant.
   * @param {object} row De volledige offerterij na de reactie.
   * @returns {Promise<void>} Klaar als alle mails verstuurd of mislukt zijn.
   */
  function notifyDecision(settings, row) {
    const mailer = mailerFor(settings);
    if (!mailer.configured()) return Promise.resolve();
    const profile = settings.get('quoteProfile');
    const data = JSON.parse(row.data);
    const acceptance = JSON.parse(row.acceptance);
    const link = quotes.shareLink(row);
    const when = new Date(acceptance.at).toLocaleString('nl-NL', { dateStyle: 'long', timeStyle: 'short', timeZone: 'Europe/Amsterdam' });
    const total = Number(acceptance.totalIncl || 0).toLocaleString('nl-NL', { style: 'currency', currency: 'EUR' });
    const jobs = [];
    if (acceptance.answer === 'akkoord' && validEmail(data.customer.email)) {
      // De bevestiging aan de klant staat in de documenttaal van de offerte.
      const lang = data.language;
      /**
       * Een vaste tekst in de taal van het document.
       * @param {string} key Sleutel uit DocText.
       * @param {object} [values] Waarden voor {naam}.
       * @returns {string} De tekst.
       */
      const translate = (key, values) => DocText.text(lang, key, values);
      const customerWhen = new Date(acceptance.at).toLocaleString(DocText.localeOf(lang), { dateStyle: 'long', timeStyle: 'short', timeZone: 'Europe/Amsterdam' });
      const customerTotal = Number(acceptance.totalIncl || 0).toLocaleString(DocText.localeOf(lang), { style: 'currency', currency: 'EUR' });
      jobs.push(mailer.send({
        to: data.customer.email, replyTo: profile.email,
        subject: translate('mail.confirmSubject', { number: row.number }),
        ...mailBody(profile, [
          translate('mail.greeting', { name: acceptance.name }),
          translate('mail.confirmThanks', { number: row.number, about: data.title ? ` (${data.title})` : '', when: customerWhen, amount: customerTotal }),
          link ? translate('mail.confirmLink') : '',
          translate('mail.confirmNext'),
        ], link ? { label: translate('mail.confirmButton'), href: link } : null, mailStyleOf(settings)),
      }));
    }
    if (validEmail(profile.email)) {
      const lines = acceptance.answer === 'akkoord'
        ? [`${acceptance.name} heeft offerte ${row.number}${data.customer.name ? ` voor ${data.customer.name}` : ''} geaccordeerd op ${when}, voor ${total} incl. btw.`]
        : [`${acceptance.name || 'De klant'} heeft offerte ${row.number}${data.customer.name ? ` voor ${data.customer.name}` : ''} afgewezen op ${when}.`, acceptance.reason ? `Reden: ${acceptance.reason}` : ''];
      jobs.push(mailer.send({ to: profile.email, subject: `Offerte ${row.number} ${acceptance.answer === 'akkoord' ? 'geaccordeerd' : 'afgewezen'}`, ...mailBody(profile, lines, link ? { label: 'Offerte bekijken', href: link } : null, mailStyleOf(settings)) }));
    }
    return Promise.allSettled(jobs).then((results) => {
      for (const result of results) if (result.status === 'rejected') console.warn(`Bevestiging offerte ${row.number} niet verstuurd: ${result.reason?.message || result.reason}`);
    });
  }

  // De klant (klantaccount) accepteert of wijst af (alleen een verzonden offerte).
  app.post('/api/quotes/:id/respond', requireJson, requireRight('offertes.klant'), (req, res) => {
    const answer = req.body?.answer;
    if (!validAnswer(answer)) return res.status(400).json({ error: 'invalid_answer', message: 'Kies akkoord of afwijzen.' });
    const out = quotes.respond(req.user, req.params.id, answer, req.body || {}, who(req));
    if (out.error) return decideError(res, out);
    audit(req, answer === 'akkoord' ? 'offerte_akkoord' : 'offerte_afgewezen', { quoteId: out.quote.id, number: out.quote.number, via: 'account' });
    if (answer === 'akkoord') afterAccepted(req.tenantId || req.user.tenant_id, out.quote.id);
    notifyDecision(settingsOf(req), out.row);
    res.json(out.quote);
  });

  // ---------- Openbare link (digitale offerte) ----------
  // Link maken (of de bestaande houden): de offerte gaat naar Verzonden.
  app.post('/api/quotes/:id/share', requireJson, requireQuotes, (req, res) => {
    const base = pinShareBase(settingsOf(req), req.body?.url);
    if (base === null) return res.status(409).json(PUBLIC_URL_MISSING);
    const out = quotes.share(req.user, req.params.id, base);
    if (out.error === 'invalid_url') return res.status(400).json({ error: 'invalid_url', message: 'Ongeldig adres voor de link.' });
    if (out.error) return notFound(res);
    audit(req, 'offertelink_gemaakt', { quoteId: out.quote.id, number: out.quote.number });
    res.json(out.quote);
  });

  // Link intrekken: de oude link werkt niet meer.
  app.delete('/api/quotes/:id/share', requireQuotes, (req, res) => {
    const quote = quotes.unshare(req.user, req.params.id);
    if (!quote) return notFound(res);
    audit(req, 'offertelink_ingetrokken', { quoteId: quote.id, number: quote.number });
    res.json(quote);
  });

  /** Hoeveel offertemails één e-mailadres per uur kan krijgen, over alle medewerkers en beide verstuurroutes samen (een plek wordt vooraf gereserveerd en bij een mislukte verzending teruggegeven). */
  const recipientLimit = createRecipientLimit({ windowMs: 60 * 60 * 1000, max: 5 });
  /** Hoeveel losse mails per uur een gebruiker via deze route mag versturen (de bulkroute heeft een eigen limiet). */
  const quoteSendLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 30, keyFn: (req) => `quoteSendLimiter:${req.user.tenant_id}|${req.user.id}` });
  // Versturen per e-mail met de link (maakt de link zo nodig aan).
  app.post('/api/quotes/:id/send', requireJson, requireQuotes, quoteSendLimiter, async (req, res) => {
    const { to, subject, message, url } = req.body || {};
    const list = String(to || '').split(/[,;\s]+/).filter(Boolean);
    if (!list.length || list.length > 5 || !list.every(validEmail)) return res.status(400).json({ error: 'invalid_to', message: 'Vul een of meer geldige e-mailadressen in.' });
    const settings = settingsOf(req);
    const mailer = mailerFor(settings);
    if (!mailer.configured()) return res.status(409).json({ error: 'not_configured', message: 'Er is geen mailserver ingesteld (Beheer → Integraties → E-mail).' });
    if (!recipientLimit.take(req.user.tenant_id, list)) return res.status(429).json({ error: 'recipient_limited', message: 'Naar een van deze e-mailadressen is het afgelopen uur al vaak gemaild. Probeer het later opnieuw.' });
    const base = pinShareBase(settings, url);
    if (base === null) { recipientLimit.release(req.user.tenant_id, list); return res.status(409).json(PUBLIC_URL_MISSING); }
    // Was de offerte nog een concept? Dan zetten we hem terug als de mail mislukt (T-13).
    const wasDraft = quotes.get(req.user, req.params.id)?.status === 'concept';
    const shared = quotes.share(req.user, req.params.id, base);
    if (shared.error) recipientLimit.release(req.user.tenant_id, list);
    if (shared.error === 'invalid_url') return res.status(400).json({ error: 'invalid_url', message: 'Ongeldig adres voor de link.' });
    if (shared.error) return notFound(res);
    const quote = shared.quote;
    const profile = settings.get('quoteProfile');
    const text = String(message || '').slice(0, 5000);
    try {
      await mailer.send({
        to: list, replyTo: profile.email, bcc: copyTo(req.user),
        subject: String(subject || `Offerte ${quote.number} van ${profile.companyName}`).slice(0, 300),
        ...mailBody(profile, text.split(/\n{2,}/), { label: DocText.text(quote.data && quote.data.language, 'mail.sendButton'), href: quote.share.url }, mailStyleOf(settings)),
      });
    } catch (error) {
      console.warn(`Offerte ${quote.number} niet verstuurd: ${error.code || ''} ${error.message}`);
      recipientLimit.release(req.user.tenant_id, list);
      if (wasDraft) quotes.restoreDraft(req.tenantId || req.user.tenant_id, quote.id);
      return withCause(res, error).status(502).json({ error: 'send_failed', message: mailFailure(error) });
    }
    quotes.markSent(quote.id, list.join(', '));
    audit(req, 'offerte_verstuurd', { quoteId: quote.id, number: quote.number, recipients: list.length });
    res.json(quotes.get(req.user, quote.id));
  });

  /**
   * Zet een datum JJJJ-MM-DD om naar een leesbare datum in de taal van het document.
   * @param {string} iso De datum.
   * @param {string} language 'nl' of 'en'.
   * @returns {string} Bijv. "19 november 2026".
   */
  const longDate = (iso, language) => (/^\d{4}-\d{2}-\d{2}$/.test(String(iso || ''))
    ? new Date(`${iso}T12:00:00`).toLocaleDateString(DocText.localeOf(language), { day: 'numeric', month: 'long', year: 'numeric' }) : '');
  const bulkSendLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 10, keyFn: (req) => `quote-bulk-send:${req.user.tenant_id}|${req.user.id}` });
  /** Hoeveel offertes in één keer verstuurd mogen worden. */
  const MAX_BULK_SEND = 10;

  // Meerdere offertes tegelijk mailen met het standaardbericht (zoals het venster Versturen het voorstelt), aan het e-mailadres van de klant op de offerte.
  app.post('/api/quotes-bulk/send', requireJson, requireQuotes, bulkSendLimiter, async (req, res) => {
    const ids = Array.isArray(req.body?.ids) ? [...new Set(req.body.ids.map(String))] : [];
    if (!ids.length || ids.length > MAX_BULK_SEND) return res.status(400).json({ error: 'invalid_ids', message: `Kies 1 tot ${MAX_BULK_SEND} offertes.` });
    if (!validShareBase(req.body?.url)) return res.status(400).json({ error: 'invalid_url', message: 'Ongeldig adres voor de link.' });
    const settings = settingsOf(req);
    if (pinShareBase(settings, req.body.url) === null) return res.status(409).json(PUBLIC_URL_MISSING);
    const mailer = mailerFor(settings);
    if (!mailer.configured()) return res.status(409).json({ error: 'not_configured', message: 'Er is geen mailserver ingesteld (Beheer → Integraties → E-mail).' });
    const profile = settings.get('quoteProfile');
    const sent = [];
    const skipped = [];
    for (const id of ids) {
      const current = quotes.get(req.user, id);
      if (!current) { skipped.push({ id, reason: 'Niet gevonden.' }); continue; }
      const label = current.number;
      const email = String(current.data?.customer?.email || '').trim();
      if (current.acceptance || current.order || !['concept', 'verzonden'].includes(current.status)) { skipped.push({ id, number: label, reason: 'Is al beantwoord, omgezet of afgesloten.' }); continue; }
      if (!validEmail(email)) { skipped.push({ id, number: label, reason: 'Geen geldig e-mailadres bij de klant.' }); continue; }
      if (!recipientLimit.take(req.user.tenant_id, [email])) { skipped.push({ id, number: label, reason: 'Naar dit e-mailadres is het afgelopen uur al vaak gemaild.' }); continue; }
      const shared = quotes.share(req.user, id, pinShareBase(settings, req.body.url));
      if (shared.error) { recipientLimit.release(req.user.tenant_id, [email]); skipped.push({ id, number: label, reason: 'Niet gevonden.' }); continue; }
      const quote = shared.quote;
      const language = quote.data && quote.data.language;
      /**
       * Een vaste tekst in de documenttaal van de offerte.
       * @param {string} key Sleutel uit DocText.
       * @param {object} [values] Waarden voor {naam}.
       * @returns {string} De tekst.
       */
      const translate = (key, values) => DocText.text(language, key, values);
      const customer = quote.data.customer;
      const title = quote.data.title;
      const paragraphs = [
        translate('mail.greeting', { name: customer.contact || customer.name || translate('mail.customer') }),
        translate('mail.quoteBody', { number: quote.number, about: title ? translate('mail.quoteAboutLower', { title: title.toLowerCase() }) : '', date: longDate(quote.data.validUntil, language) }),
        translate('mail.quoteQuestions'),
        `${translate('mail.closing')}\n${profile.companyName || ''}`,
      ];
      try {
        await mailer.send({
          to: [email], replyTo: profile.email, bcc: copyTo(req.user),
          subject: `${translate('quote.title')} ${quote.number}${title ? ` – ${title}` : ''}`.slice(0, 300),
          ...mailBody(profile, paragraphs, { label: translate('mail.sendButton'), href: quote.share.url }, mailStyleOf(settings)),
        });
      } catch (error) {
        console.warn(`Offerte ${quote.number} niet verstuurd: ${error.code || ''} ${error.message}`);
        recipientLimit.release(req.user.tenant_id, [email]);
        if (current.status === 'concept') quotes.restoreDraft(req.tenantId, quote.id);
        skipped.push({ id, number: quote.number, reason: mailFailure(error) });
        continue;
      }
      quotes.markSent(quote.id, email);
      audit(req, 'offerte_verstuurd', { quoteId: quote.id, number: quote.number, recipients: 1, via: 'bulk' });
      sent.push({ id, number: quote.number });
    }
    res.json({ sent, skipped });
  });

  /**
   * Het token van de openbare link. Het komt in een kop mee (niet in de URL van
   * het verzoek, dus niet in logboeken van proxy's).
   * @param {object} req Het Express-verzoek.
   * @returns {string} Het token.
   */
  const tokenOf = (req) => String(req.headers['x-offerte-token'] || '');
  /**
   * Zoekt de offerte bij het token; stuurt zelf 404 als hij er niet (meer) is.
   * @param {object} req Het Express-verzoek.
   * @param {object} res Het Express-antwoord.
   * @returns {object|null} De volledige offerterij, of null.
   */
  function publicQuote(req, res) {
    const quoteRow = quotes.byToken(tokenOf(req));
    if (!quoteRow || quoteRow.status === 'concept' || !tenantActive(quoteRow.tenant_id)) {
      res.status(404).json({ error: 'not_found', message: 'Deze offerte is niet (meer) beschikbaar. Neem contact op met de afzender.' });
      return null;
    }
    scopeToTenant(quoteRow.tenant_id);
    return quoteRow;
  }

  app.get('/api/public/quote', publicLimiter, (req, res) => {
    const quoteRow = publicQuote(req, res);
    if (!quoteRow) return;
    if (req.query.preview !== '1') quotes.markViewed(quoteRow);
    const settings = settingsForTenant(quoteRow.tenant_id);
    res.json({ quote: quotes.publicView(quoteRow), profile: customerProfile(settings.get('quoteProfile')), theme: themeOf(quoteRow.tenant_id),
      documentLayout: sanitizeDocumentLayout(settings.get('documentLayout')) });
  });

  app.post('/api/public/quote/respond', publicLimiter, requireJson, (req, res) => {
    const quoteRow = publicQuote(req, res);
    if (!quoteRow) return;
    const answer = req.body?.answer;
    if (!validAnswer(answer)) return res.status(400).json({ error: 'invalid_answer', message: 'Kies akkoord of afwijzen.' });
    const out = quotes.decide(quoteRow, answer, req.body || {}, { ...who(req), via: 'link' });
    if (out.error) return decideError(res, out);
    audit(req, answer === 'akkoord' ? 'offerte_akkoord' : 'offerte_afgewezen', { quoteId: quoteRow.id, number: quoteRow.number, via: 'link' }, null, quoteRow.tenant_id);
    if (answer === 'akkoord') afterAccepted(quoteRow.tenant_id, quoteRow.id);
    notifyDecision(settingsForTenant(quoteRow.tenant_id), out.row);
    res.json({ quote: quotes.publicView(out.row) });
  });

  // ---------- Mailserver (beheerder) ----------
  // Ook onder /api/admin/mail: het formulier staat in Beheer > Instellingen.
  /**
   * Instellingen van de mailserver zonder het wachtwoord.
   * @param {object} settings De instellingen van de tenant.
   * @returns {{ config: object, passwordSet: boolean }} De instellingen en of er een wachtwoord is.
   */
  const mailView = (settings) => ({ config: settings.get('mailServer'), passwordSet: Boolean(settings.get('mailPassword')), graphSecretSet: Boolean(settings.get('mailGraphSecret')) });
  app.get(['/api/quote-mail', '/api/admin/mail'], requireAdmin, (req, res) => res.json(mailView(settingsOf(req))));

  app.put(['/api/quote-mail', '/api/admin/mail'], requireJson, requireAdmin, (req, res) => {
    const settings = settingsOf(req);
    const patch = {};
    if (validData(req.body?.config)) patch.mailServer = { ...settings.get('mailServer'), ...req.body.config };
    // De Exchange-connector vertrouwt het IP-adres van de server (geen inlog): alleen de hoofdtenant mag hem kiezen.
    if (patch.mailServer && patch.mailServer.mode === 'connector' && settings.isMainTenant === false) {
      return res.status(400).json({ error: 'invalid_setting', message: 'De Exchange-connector is alleen beschikbaar voor de hoofdorganisatie; kies SMTP of Microsoft Graph.' });
    }
    if (typeof req.body?.password === 'string') patch.mailPassword = req.body.password;
    if (typeof req.body?.graphSecret === 'string') patch.mailGraphSecret = req.body.graphSecret;
    try {
      const changed = settings.update(patch, req.user?.id);
      if (changed.length) audit(req, 'instellingen_gewijzigd', { fields: changed });
    } catch (error) {
      // Alleen een ongeldige instelling is een 400 met de melding; een andere fout (database) wordt een 500 met foutcode.
      if (!error || error.name !== 'SettingsError') throw error;
      return res.status(400).json({ error: 'invalid_setting', message: error.message });
    }
    res.json(mailView(settings));
  });

  // Testmail: 5 per 10 minuten per organisatie, anders kon een beheerder via de mailserver willekeurige adressen mailen.
  const mailTestLimiter = createRateLimiter({ windowMs: 10 * 60 * 1000, max: 5, keyFn: (req) => `mailtest:${req.user.tenant_id}` });
  app.post(['/api/quote-mail/test', '/api/admin/mail/test'], requireJson, requireAdmin, mailTestLimiter, async (req, res) => {
    const settings = settingsOf(req);
    const to = req.body?.to;
    if (!validEmail(to)) return res.status(400).json({ error: 'invalid_to', message: 'Vul een geldig e-mailadres in.' });
    const mailer = mailerFor(settings);
    if (!mailer.configured()) return res.status(409).json({ error: 'not_configured', message: 'Vul eerst de mailgegevens en het afzenderadres in.' });
    try {
      await mailer.send({ to, subject: 'Testbericht van de mailinstellingen', ...mailBody(settings.get('quoteProfile'), ['Dit is een testbericht. De mailserver is goed ingesteld.'], null, mailStyleOf(settings)) });
    } catch (error) {
      return withCause(res, error).status(502).json({ error: 'send_failed', message: mailFailure(error) });
    }
    res.json({ ok: true });
  });

  /**
   * Een geaccordeerde offerte is een afspraak met de klant: verwijderen of
   * wissen alleen als het offertenummer als { confirm } is meegestuurd.
   * @param {object} req Het Express-verzoek.
   * @param {object} res Het Express-antwoord (krijgt 409 als de bevestiging ontbreekt).
   * @param {string} tenantId Id van de tenant.
   * @returns {boolean} True als het verzoek is tegengehouden.
   */
  const acceptedGuard = (req, res, tenantId) => {
    const number = quotes.acceptedNumber(tenantId, req.params.id);
    if (!number || String(req.body?.confirm ?? '').trim() === number) return false;
    res.status(409).json({ error: 'confirm_required', number, message: `Offerte ${number} is geaccordeerd door de klant. Typ ter bevestiging het offertenummer over.` });
    return true;
  };

  app.delete('/api/quotes/:id', requireQuotes, (req, res) => {
    if (quotes.isConverted(req.user.tenant_id, req.params.id)) return res.status(409).json({ error: 'converted', message: 'Deze offerte is omgezet naar een bestelling en kan niet worden verwijderd. Wissen (AVG) kan via Beheer, met bevestiging.' });
    // Een offerte met een werkorder of aanbetalingsfactuur blijft staan: de eindfactuur en het klantportaal hebben hem nog nodig (FU-09).
    const followUps = ctx.followUpsOf ? ctx.followUpsOf(req.user.tenant_id, req.params.id) : { workOrder: false, deposit: false };
    if (followUps.workOrder || followUps.deposit) return res.status(409).json({ error: 'has_follow_up', message: `Aan deze offerte hangt al ${followUps.workOrder && followUps.deposit ? 'een werkorder en een aanbetalingsfactuur' : followUps.workOrder ? 'een werkorder' : 'een aanbetalingsfactuur'}; verwijder of crediteer die eerst.` });
    if (acceptedGuard(req, res, req.user.tenant_id)) return;
    if (!quotes.remove(req.user, req.params.id)) return notFound(res);
    audit(req, 'offerte_verwijderd', { quoteId: req.params.id });
    res.json({ ok: true });
  });

  app.delete('/api/admin/quotes/:id', requireAdmin, (req, res) => {
    if (acceptedGuard(req, res, ctx.tenantOf(req))) return;
    if (!quotes.purge(ctx.tenantOf(req), req.params.id)) return notFound(res);
    audit(req, 'offerte_gewist', { quoteId: req.params.id });
    res.json({ ok: true });
  });
}

/** Het antwoord als er geen openbaar adres van de app is ingesteld (409). */
const PUBLIC_URL_MISSING = { error: 'public_url_missing', message: 'Stel eerst het openbare adres van de app in (Beheer > Instellingen > Openbaar adres van de app); klantlinks gebruiken dat adres.' };

module.exports = { PUBLIC_URL_MISSING, createQuoteStore, registerQuoteRoutes, sanitizeProfile, withoutInternal, PROFILE_DEFAULTS, Core, validShareBase, pinShareBase, validSignature, mailBody };
