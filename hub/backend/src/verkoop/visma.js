// Koppeling met Visma eAccounting (Spiris), deel 3 van "Brincr vervangen".
//
// - Elke organisatie heeft haar eigen app-registratie bij Visma (client ID en
//   secret, sandbox of productie): instelling vismaApp + geheim
//   vismaClientSecret per omgeving, in te vullen in Beheer → Instellingen → Visma (recht
//   facturen). Er is dus geen platformbrede koppeling meer.
// - Elke organisatie verbindt haar eigen Visma-administratie via OAuth2
//   (knop in Beheer → Instellingen → Visma). Het refresh token staat versleuteld per
//   omgeving (geheim vismaRefreshToken); het access token (60 min) alleen in
//   het geheugen.
// - Doorsturen: een definitieve factuur wordt een verkoopfactuur in Visma
//   (POST /v2/customerinvoices). De debiteur wordt eerst een klant in Visma
//   (POST /v2/customers, klantnummer = debiteurnummer). Elke factuurregel
//   gaat op het Visma-artikel dat bij zijn omzetcategorie is gekozen; dat
//   artikel bepaalt in Visma de grootboekrekening en de btw. Ons
//   factuurnummer gaat mee als referentie; Visma nummert zelf.
// - Wanneer: automatisch kort na definitief (instelling visma.autoSync) en
//   elke 10 minuten, of met de knop. Alleen facturen vanaf visma.since
//   (oudere staan al in Visma, bijv. via het oude pakket).
// Alle hosts liggen vast (geen door een tenant ingevuld adres, dus geen SSRF).
// @ts-check
const crypto = require('crypto');
const path = require('path');
const { FRONTEND_DIR } = require('../paths');
const { withCause } = require('../platform/error-report');
const { createVismaLog } = require('./visma-log');

const Core = require(path.join(FRONTEND_DIR, 'facturen', 'invoice-core.js'));

const HOSTS = {
  production: { identity: 'https://identity.vismaonline.com', api: 'https://eaccountingapi.vismaonline.com/v2' },
  sandbox: { identity: 'https://identity-sandbox.test.vismaonline.com', api: 'https://eaccountingapi-sandbox.test.vismaonline.com/v2' },
};
const SCOPES = 'ea:api offline_access ea:sales';
/** Wat elke toestemming (scope) bij Visma in gewone taal betekent, voor Facturen → Visma. */
const SCOPE_INFO = {
  'ea:api': { title: 'Toegang tot de eAccounting-API', text: 'Basistoegang om met jouw Visma-administratie te praten.' },
  'ea:sales': { title: 'Verkoop', text: 'Klanten, artikelen, betalingstermijnen en verkoopfacturen lezen en aanmaken. Dit is de toestemming zoals Visma haar aanbiedt; Aquatech gebruikt er alleen het onderstaande van.' },
  offline_access: { title: 'Blijvend verbonden', text: 'Je hoeft niet steeds opnieuw in te loggen. Intrekken kan altijd: met Verbinding verbreken hier, of bij Visma onder gekoppelde apps.' },
};
/** Waar de koppeling in Visma wel en niet aan komt, in gewone taal. */
const PARTS = [
  { key: 'customers', title: 'Klanten (debiteuren)', direction: 'naar', text: 'Een debiteur wordt bij zijn eerste factuur een klant in Visma met hetzelfde nummer. Staat dat klantnummer al in Visma met dezelfde naam, dan wordt die klant gekoppeld. Een bestaande klant wordt nooit gewijzigd.' },
  { key: 'invoices', title: 'Verkoop- en creditfacturen', direction: 'naar', text: 'Definitieve facturen worden verkoopfacturen in Visma, elke regel op het artikel van zijn omzetcategorie. Visma nummert zelf; ons factuurnummer gaat mee als referentie en het Visma-nummer komt terug bij de factuur.' },
  { key: 'options', title: 'Artikelen en betalingstermijnen', direction: 'van', text: 'Alleen lezen, om hier te kunnen kiezen. Er wordt niets van bewaard behalve jouw keuze.' },
  { key: 'company', title: 'Naam van de administratie', direction: 'van', text: 'Alleen lezen, één keer bij het verbinden.' },
];
/** Foutcodes van de bediening (pauze, onderdeel uit, verbreken bezig): dat is geen fout van de factuur en komt niet in zijn foutveld of het logboek. */
const CONTROL_CODES = ['paused', 'part_off', 'disconnecting'];
/** De onderdelen die je los aan of uit kunt zetten (visma.parts), met hun naam voor het logboek. */
const CONTROL_PARTS = { invoices: 'Verkoopfacturen doorsturen', credits: 'Creditfacturen doorsturen', customers: 'Klanten aanmaken in Visma' };
const NOT_DONE = 'Aquatech wijzigt of verwijdert niets in Visma, komt niet aan boekingen, inkoop, bank of salaris en leest geen betalingen terug.';
const TIMEOUT_MS = 20000;
const STATE_TTL_MS = 15 * 60 * 1000;
const BATCH = 50;
const DEBOUNCE_MS = 5000;

class VismaError extends Error {
  /**
   * Fout van de Visma-koppeling, met een code voor de frontend en de HTTP-status.
   * @param {string} code Foutcode, bijv. 'not_connected' of 'reconnect'.
   * @param {string} message Melding voor de gebruiker.
   * @param {number} [status] HTTP-status (standaard 502).
   * @param {Error} [cause] De onderliggende fout (alleen zichtbaar in de debugmodus).
   */
  constructor(code, message, status = 502, cause) {
    super(message, cause ? { cause } : undefined);
    this.code = code;
    this.status = status;
  }
}

/**
 * Maakt van een waarde nette tekst: getrimd en ingekort.
 * @param {*} value De invoer.
 * @param {number} [maxLength] Maximaal aantal tekens (standaard 200).
 * @returns {string} De tekst.
 */
const cleanText = (value, maxLength = 200) => String(value == null ? '' : value).trim().slice(0, maxLength);
/**
 * Laat alleen een GUID door (id's in Visma).
 * @param {*} value De invoer.
 * @returns {string} De GUID, of leeg.
 */
const guid = (value) => (typeof value === 'string' && /^[0-9a-fA-F-]{32,36}$/.test(value) ? value : '');

/** Het pad van de callback binnen de app; een redirect URI eindigt hier altijd op. */
const CALLBACK_PATH = 'app/api/visma/callback';

/**
 * Leest een redirect URI: https, zonder inloggegevens, en eindigend op de callback van de app (`/app/api/visma/callback`).
 * @param {*} value De invoer.
 * @returns {string} De opgeschoonde redirect URI, of een lege tekst als hij niet klopt.
 */
function cleanRedirect(value) {
  try {
    const parsed = new URL(cleanText(value, 300));
    if (parsed.protocol === 'https:' && !parsed.username && !parsed.password && parsed.pathname.endsWith(`/${CALLBACK_PATH}`)) return `${parsed.origin}${parsed.pathname}`;
  } catch { /* geen geldig adres */ }
  return '';
}

/**
 * De redirect URI die bij een webadres hoort (het webadres uit Beheer > Webshop > Betalen + de callback van de app).
 * @param {string} publicUrl Het webadres, eindigend op een slash; leeg als het niet is ingevuld.
 * @returns {string} De redirect URI, of een lege tekst zonder (geldig) webadres.
 */
const redirectFrom = (publicUrl) => (publicUrl ? cleanRedirect(`${String(publicUrl).replace(/\/+$/, '')}/${CALLBACK_PATH}`) : '');

/**
 * Schoont de instelling vismaApp op (zonder secret; dat is een eigen geheim). Een redirect URI die niet klopt wordt leeg:
 * er is geen vaste standaard meer (T-15), het adres volgt dan uit het webadres van de omgeving (zie redirectFrom).
 * @param {object} raw De invoer.
 * @returns {{ clientId: string, environment: string, redirectUri: string }} De app-registratie.
 */
function sanitizeVismaApp(raw) {
  const input = raw && typeof raw === 'object' && !Array.isArray(raw) ? raw : {};
  return {
    clientId: cleanText(input.clientId, 120).replace(/[^\w.:-]/g, ''),
    environment: input.environment === 'production' ? 'production' : 'sandbox',
    redirectUri: cleanRedirect(input.redirectUri),
  };
}

/**
 * Schoont de instelling visma per omgeving op: artikel per omzetcategorie,
 * betalingstermijn, automatisch doorsturen, vanaf welke datum, en de
 * verbonden administratie.
 * @param {object} raw De invoer.
 * @returns {object} articles, termsOfPaymentId, autoSync, since, companyName, environment, connectedAt, connectedBy, paused (alles gepauzeerd) en parts (welke onderdelen aan staan).
 */
function sanitizeVisma(raw) {
  const input = raw && typeof raw === 'object' && !Array.isArray(raw) ? raw : {};
  const articles = {};
  if (input.articles && typeof input.articles === 'object' && !Array.isArray(input.articles)) {
    for (const group of Object.keys(Core.GROUPS)) {
      for (const rate of Core.VAT_RATES) {
        const key = Core.catKey(group, rate);
        const id = guid(input.articles[key]);
        if (id) articles[key] = id;
      }
    }
  }
  return {
    articles,
    termsOfPaymentId: guid(input.termsOfPaymentId),
    autoSync: input.autoSync === true,
    since: Core.isDate(input.since) ? input.since : '',
    companyName: cleanText(input.companyName, 200),
    environment: input.environment === 'production' ? 'production' : input.environment === 'sandbox' ? 'sandbox' : '',
    connectedAt: typeof input.connectedAt === 'string' ? input.connectedAt.slice(0, 40) : '',
    connectedBy: cleanText(input.connectedBy, 120),
    paused: input.paused === true,
    parts: Object.fromEntries(Object.keys(CONTROL_PARTS).map((key) => [key, !(input.parts && typeof input.parts === 'object' && input.parts[key] === false)])),
    scopes: cleanText(input.scopes, 300).split(/\s+/).filter((scope) => /^[\w:.-]{1,60}$/.test(scope)).join(' '),
  };
}

/**
 * Beschrijving van de koppeling in gewone taal: de toestemmingen die Visma gaf en wat de koppeling wel en niet doet.
 * @param {string} grantedScopes De toestemmingen, gescheiden door spaties (leeg = de aangevraagde).
 * @returns {{ scopes: object[], parts: object[], notDone: string }} Per toestemming sleutel, titel en uitleg; de onderdelen met richting; en wat de koppeling niet doet.
 */
function describeConnection(grantedScopes) {
  const keys = String(grantedScopes || '').split(/\s+/).filter(Boolean);
  return {
    scopes: (keys.length ? keys : SCOPES.split(' ')).map((key) => ({ key, ...(SCOPE_INFO[key] || { title: key, text: 'Toestemming die Aquatech niet kent.' }) })),
    parts: PARTS,
    notDone: NOT_DONE,
  };
}

/**
 * Zet een adres (vrije regels) om naar de velden van Visma.
 * @param {string} text Het adres; de laatste regel kan een landcode zijn.
 * @returns {{ address1: string, address2: string, postal: string, city: string, country: string }} Straat, extra regels, postcode, plaats en land.
 */
function splitAddress(text) {
  const lines = String(text || '').split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
  let country = 'NL';
  if (lines.length > 1 && /^[A-Z]{2}$/.test(lines[lines.length - 1])) country = lines.pop();
  let postal = '';
  let city = '';
  const last = lines.length > 1 ? lines[lines.length - 1] : '';
  const match = /^(\d{4}\s?[A-Za-z]{2}|\d{4,5})\s+(.+)$/.exec(last);
  if (match) {
    postal = match[1].toUpperCase().replace(/^(\d{4})([A-Z]{2})$/, '$1 $2');
    city = match[2];
    lines.pop();
  } else if (last) {
    city = last;
    lines.pop();
  }
  return { address1: lines[0] || '', address2: lines.slice(1).join(', '), postal, city, country };
}

/**
 * Een debiteur als klant in Visma.
 * @param {object} debtor De debiteur (number, name, address, e-mail, telefoon, contact, btw-nummer).
 * @param {string} termsOfPaymentId De betalingstermijn in Visma.
 * @returns {object} De body voor POST /customers.
 */
function customerBody(debtor, termsOfPaymentId) {
  const address = splitAddress(debtor.address);
  const business = Boolean(debtor.vatNumber || debtor.contact);
  return {
    CustomerNumber: String(debtor.number),
    Name: debtor.name.slice(0, 50),
    IsPrivatePerson: !business,
    IsActive: true,
    InvoiceAddress1: address.address1.slice(0, 50),
    InvoiceAddress2: address.address2.slice(0, 50),
    InvoicePostalCode: address.postal.slice(0, 10),
    InvoiceCity: address.city.slice(0, 50),
    InvoiceCountryCode: address.country,
    EmailAddress: debtor.email || undefined,
    Telephone: debtor.phone || undefined,
    ContactPersonName: debtor.contact || undefined,
    VatNumber: debtor.vatNumber || undefined,
    TermsOfPaymentId: termsOfPaymentId,
  };
}

/**
 * Een factuur als verkoopfactuur in Visma; elke regel op het Visma-artikel van zijn omzetcategorie.
 * @param {object} invoice De factuur (met data).
 * @param {string} customerId Id van de klant in Visma.
 * @param {object} vismaSettings De instelling visma (artikelen per omzetcategorie).
 * @param {object} invoicing De factuurinstellingen (omzetcategorieën).
 * @param {string|null} [creditedInvoiceId] Visma-id van de gecrediteerde factuur.
 * @returns {{ body?: object, error?: string }} De body voor POST /customerinvoices, of een fout als er een artikel ontbreekt.
 */
function invoiceBody(invoice, customerId, vismaSettings, invoicing, creditedInvoiceId = null) {
  const details = invoice.data;
  const address = splitAddress(details.customer.address);
  // Per regel een kortingsfractie: bij een vast bedrag het deel van het subtotaal dat het kortingsbedrag is.
  // Een afgetrokken aanbetaling is al een bedrag na korting: die regels krijgen geen korting en tellen niet mee in het subtotaal (zoals InvoiceCore.totals).
  const regularSubtotal = details.lines.filter((line) => !line.deposit).reduce((sum, line) => sum + Core.lineTotal(line), 0);
  const discountFraction = Core.discountOf(details, Math.round(regularSubtotal * 100) / 100).fraction;
  const rows = [];
  const missing = new Set();
  rows.push({ LineNumber: 0, IsTextRow: true, Text: `${invoice.kind === 'credit' ? 'Creditfactuur' : 'Factuur'} ${invoice.number}${details.reference ? ` – ${details.reference}` : ''}`.slice(0, 250) });
  for (const line of details.lines) {
    const category = Core.categoryOf(line, invoicing);
    const articleId = vismaSettings.articles[category.key];
    if (!articleId) { missing.add(category.name); continue; }
    rows.push({
      LineNumber: rows.length, ArticleId: articleId, IsTextRow: false,
      Text: `${line.description || ''}${line.code ? ` (${line.code})` : ''}`.slice(0, 250),
      UnitPrice: line.price, Quantity: line.qty, DiscountPercentage: discountFraction && !line.deposit ? Math.round(discountFraction * 1000000) / 1000000 : 0,
    });
  }
  if (missing.size) return { error: `Kies in Beheer → Instellingen → Visma een artikel voor: ${[...missing].join(', ')}.` };
  return {
    body: {
      CustomerId: customerId,
      InvoiceDate: details.date,
      DueDate: details.dueDate,
      IsCreditInvoice: invoice.kind === 'credit',
      ...(invoice.kind === 'credit' && creditedInvoiceId ? { CreditedInvoiceId: creditedInvoiceId } : {}),
      // Onze prijzen zijn exclusief btw; Visma rekent de btw uit het artikel.
      IncludesVat: false,
      YourReference: (details.customer.contact || '').slice(0, 50) || undefined,
      OurReference: invoice.number,
      InvoiceCustomerName: details.customer.name.slice(0, 50),
      InvoiceAddress1: address.address1.slice(0, 50),
      InvoiceAddress2: address.address2.slice(0, 50),
      InvoicePostalCode: address.postal.slice(0, 10),
      InvoiceCity: address.city.slice(0, 50),
      InvoiceCountryCode: address.country,
      CustomerIsPrivatePerson: !(details.customer.vatNumber || details.customer.contact),
      EuThirdParty: false,
      RotReducedInvoicingType: 0,
      Rows: rows,
    },
  };
}

/**
 * Maakt de Visma-koppeling: OAuth2, API-aanroepen en het doorsturen van facturen.
 * @param {object} ctx db, settingsFor(tenantId), debtors, invoices, fetchImpl, log en vismaLog (het logboek).
 * @returns {object} authorizeUrl, finishConnect, disconnect, api, options, pushInvoice, sync, run, schedule, runAll, status, app, note en logbook.
 */
function createVisma({ db, settingsFor, debtors, invoices, fetchImpl = fetch, log = console, vismaLog = createVismaLog(db) }) {
  /**
   * Bereidt een SQL-opdracht voor.
   * @param {string} sql De SQL.
   * @returns {object} De voorbereide opdracht.
   */
  const prepare = (sql) => db.prepare(sql);
  const states = new Map();
  const tokens = new Map();
  const running = new Map();
  // Omgevingen waarvan het verbreken bezig is: daar start niets nieuws naar Visma en wordt geen token meer ververst.
  const disconnecting = new Set();
  const timers = new Map();
  /**
   * Schrijft een regel in het logboek; een fout daarbij mag het doorsturen nooit stoppen.
   * @param {string} tenantId Id van de omgeving.
   * @param {object} entry De regel (zie visma-log.js).
   * @param {{ source?: string, actor?: string }} [origin] Wie of wat het startte (standaard automatisch).
   */
  function note(tenantId, entry, origin = {}) {
    try {
      vismaLog.record(tenantId, { ...entry, source: origin.source || 'automatisch', actor: origin.actor || '' });
    } catch (error) {
      log.warn(`Visma (${tenantId}): logboek schrijven mislukt: ${error.message}`);
    }
  }

  /**
   * De app-registratie bij Visma van een omgeving.
   * @param {string} tenantId Id van de omgeving.
   * @returns {object} clientId, environment, redirectUri, secret, configured en hosts.
   */
  function app(tenantId) {
    const settings = settingsFor(tenantId);
    const registration = settings.get('vismaApp');
    const secret = settings.get('vismaClientSecret');
    return { ...registration, redirectUri: registration.redirectUri || defaultRedirectOf(tenantId), secret, configured: Boolean(registration.clientId && secret), hosts: HOSTS[registration.environment] };
  }
  /**
   * De redirect URI die geldt als er geen eigen is ingevuld: het webadres van de omgeving (Beheer > Webshop > Betalen) + de callback van de app.
   * @param {string} tenantId Id van de omgeving.
   * @returns {string} De redirect URI, of een lege tekst zonder webadres.
   */
  const defaultRedirectOf = (tenantId) => redirectFrom((settingsFor(tenantId).get('shopPayment') || {}).publicUrl);
  /**
   * De instelling visma van een omgeving.
   * @param {string} tenantId Id van de omgeving.
   * @returns {object} De instelling.
   */
  const vismaSettingsOf = (tenantId) => settingsFor(tenantId).get('visma');
  /**
   * Of een omgeving met Visma verbonden is.
   * @param {string} tenantId Id van de omgeving.
   * @returns {boolean} True als er een refresh token is.
   */
  const connected = (tenantId) => Boolean(settingsFor(tenantId).get('vismaRefreshToken'));

  // ---------- OAuth2 ----------
  /**
   * Begin van het verbinden: adres van de inlogpagina van Visma (met een state die 15 minuten geldig is).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} userId Id van de gebruiker die verbindt.
   * @returns {string} Het adres.
   */
  function authorizeUrl(tenantId, userId) {
    const registration = app(tenantId);
    if (!registration.configured) throw new VismaError('not_configured', 'Vul eerst de app-gegevens van Visma in (Beheer → Instellingen → Visma).', 409);
    if (!registration.redirectUri) throw new VismaError('not_configured', 'Er is geen redirect URI: vul hem in bij de app-gegevens (Beheer → Instellingen → Visma) of vul het webadres in bij Beheer → Webshop → Betalen.', 409);
    const now = Date.now();
    for (const [key, entry] of states) if (entry.exp < now) states.delete(key);
    const state = crypto.randomBytes(24).toString('base64url');
    states.set(state, { tenantId, userId, exp: now + STATE_TTL_MS });
    const query = new URLSearchParams({ client_id: registration.clientId, redirect_uri: registration.redirectUri, scope: SCOPES, state, response_type: 'code', prompt: 'select_account' });
    return `${registration.hosts.identity}/connect/authorize?${query}`;
  }

  /**
   * Vraagt tokens op bij Visma.
   * @param {string} tenantId Id van de omgeving (haar app-registratie wordt gebruikt).
   * @param {object} form De formuliervelden (grant_type en code of refresh_token).
   * @returns {Promise<object>} Het antwoord met access_token (en eventueel refresh_token).
   */
  async function tokenRequest(tenantId, form) {
    const registration = app(tenantId);
    let res;
    try {
      res = await fetchImpl(`${registration.hosts.identity}/connect/token`, {
        method: 'POST',
        headers: { Authorization: `Basic ${Buffer.from(`${registration.clientId}:${registration.secret}`).toString('base64')}`, 'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json' },
        body: new URLSearchParams(form).toString(), redirect: 'error', signal: AbortSignal.timeout(TIMEOUT_MS),
      });
    } catch (error) {
      throw new VismaError('unreachable', 'Visma is niet bereikbaar.', 502, error);
    }
    const body = await res.json().catch(() => ({}));
    if (!res.ok || !body.access_token) {
      throw new VismaError(body.error === 'invalid_grant' ? 'reconnect' : 'token_failed',
        body.error === 'invalid_grant' ? 'De verbinding met Visma is verlopen of ingetrokken: verbind opnieuw.' : 'Visma weigert de aanmelding (controleer client ID, secret en redirect URI).',
        502, new Error(`Visma-aanmelding ${res.status}: ${String(body.error || '').slice(0, 80)} ${String(body.error_description || '').slice(0, 300)}`.trim()));
    }
    return body;
  }

  /**
   * Terug van Visma met een code: tokens ophalen en bewaren, en de naam van de administratie onthouden.
   * @param {string} state De state uit authorizeUrl.
   * @param {string} code De code van Visma.
   * @param {{ tenantId: string, userId: string, userName: string }} session Wie terugkomt (moet bij de state horen).
   * @returns {Promise<{ companyName: string }>} De naam van de administratie.
   */
  async function finishConnect(state, code, { tenantId, userId, userName }) {
    const origin = { source: 'handmatig', actor: userName || '' };
    const pending = states.get(String(state || ''));
    states.delete(String(state || ''));
    if (!pending || pending.exp < Date.now() || pending.tenantId !== tenantId || pending.userId !== userId) throw new VismaError('invalid_state', 'Deze aanmelding is verlopen of hoort niet bij jouw sessie. Probeer opnieuw te verbinden.', 400);
    if (!code || typeof code !== 'string' || code.length > 2000) throw new VismaError('invalid_code', 'Visma gaf geen geldige code terug.', 400);
    const granted = await tokenRequest(tenantId, { grant_type: 'authorization_code', code, redirect_uri: app(tenantId).redirectUri });
    if (!granted.refresh_token) throw new VismaError('token_failed', 'Visma gaf geen refresh token (scope offline_access ontbreekt).');
    const settings = settingsFor(tenantId);
    tokens.set(tenantId, { access: granted.access_token, exp: Date.now() + (Number(granted.expires_in) || 3600) * 1000 - 60000 });
    settings.update({ vismaRefreshToken: granted.refresh_token }, userId);
    let companyName = '';
    try { companyName = cleanText((await api(tenantId, 'GET', '/companysettings')).Name); } catch { /* naam is niet nodig */ }
    settings.update({ visma: { ...vismaSettingsOf(tenantId), companyName, environment: app(tenantId).environment, connectedAt: new Date().toISOString(), connectedBy: userName || '', scopes: granted.scope || SCOPES } }, userId);
    note(tenantId, { kind: 'verbonden', direction: 'van', ok: true, message: `Verbonden met ${companyName || 'de Visma-administratie'}` }, origin);
    return { companyName };
  }

  /**
   * Verbreekt de verbinding met Visma: eerst het refresh token bij Visma intrekken (lukt dat niet, dan gaat het
   * verbreken in Aquatech toch door), daarna alle tokens en de verbindingsgegevens hier wissen.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} userId Id van de gebruiker.
   * @param {string} [userName] Naam van de gebruiker (voor het logboek).
   * @returns {Promise<{ revoked: boolean }>} Of Visma het token heeft ingetrokken.
   */
  async function disconnect(tenantId, userId, userName = '') {
    let revoked = false;
    // Eerst nieuwe verzendingen en tokenvernieuwingen blokkeren en een lopende doorstuurronde laten eindigen.
    disconnecting.add(tenantId);
    try {
      await (running.get(tenantId) || Promise.resolve()).catch(() => {});
      const refresh = settingsFor(tenantId).get('vismaRefreshToken');
      if (refresh && app(tenantId).configured) {
        try {
          const registration = app(tenantId);
          const res = await fetchImpl(`${registration.hosts.identity}/connect/revocation`, {
            method: 'POST',
            headers: { Authorization: `Basic ${Buffer.from(`${registration.clientId}:${registration.secret}`).toString('base64')}`, 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ token: refresh, token_type_hint: 'refresh_token' }).toString(), redirect: 'error', signal: AbortSignal.timeout(TIMEOUT_MS),
          });
          revoked = res.ok;
        } catch { revoked = false; }
      }
      tokens.delete(tenantId);
      settingsFor(tenantId).update({ vismaRefreshToken: '', visma: { ...vismaSettingsOf(tenantId), companyName: '', connectedAt: '', connectedBy: '', environment: '', scopes: '' } }, userId);
    } finally {
      disconnecting.delete(tenantId);
    }
    note(tenantId, {
      kind: 'verbroken', ok: revoked,
      message: revoked ? 'Verbinding verbroken; de toegang is ook bij Visma ingetrokken' : 'Verbroken in Aquatech, maar intrekken bij Visma lukte niet: trek de toegang zo nodig zelf in via Visma (gekoppelde apps)',
    }, { source: 'handmatig', actor: userName });
    return { revoked };
  }

  /**
   * Een geldig access token: uit het geheugen, of nieuw met het refresh token.
   * @param {string} tenantId Id van de omgeving.
   * @returns {Promise<string>} Het access token.
   */
  async function accessToken(tenantId) {
    if (disconnecting.has(tenantId)) throw new VismaError('disconnecting', 'De verbinding met Visma wordt verbroken.', 409);
    const cached = tokens.get(tenantId);
    if (cached && cached.exp > Date.now()) return cached.access;
    const refresh = settingsFor(tenantId).get('vismaRefreshToken');
    if (!refresh) throw new VismaError('not_connected', 'Deze omgeving is niet verbonden met Visma.', 409);
    if (!app(tenantId).configured) throw new VismaError('not_configured', 'Vul eerst de app-gegevens van Visma in (Beheer → Instellingen → Visma).', 409);
    let granted;
    try {
      granted = await tokenRequest(tenantId, { grant_type: 'refresh_token', refresh_token: refresh });
    } catch (error) {
      if (error instanceof VismaError) note(tenantId, { kind: 'aanmelding', ok: false, message: error.message });
      throw error;
    }
    tokens.set(tenantId, { access: granted.access_token, exp: Date.now() + (Number(granted.expires_in) || 3600) * 1000 - 60000 });
    // Visma kan een nieuw refresh token geven; dan het nieuwe bewaren.
    if (granted.refresh_token && granted.refresh_token !== refresh) settingsFor(tenantId).update({ vismaRefreshToken: granted.refresh_token });
    return granted.access_token;
  }

  /**
   * Eén API-aanroep (met een nieuw access token bij 401).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} method HTTP-methode.
   * @param {string} apiPath Pad onder /v2, bijv. '/customers'.
   * @param {object} [body] De body (JSON).
   * @param {boolean} [retried] Al opnieuw geprobeerd na 401.
   * @returns {Promise<*>} Het antwoord (JSON), of null.
   */
  async function api(tenantId, method, apiPath, body, retried = false) {
    const token = await accessToken(tenantId);
    let res;
    try {
      res = await fetchImpl(`${app(tenantId).hosts.api}${apiPath}`, {
        method, headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) },
        body: body ? JSON.stringify(body) : undefined, redirect: 'error', signal: AbortSignal.timeout(TIMEOUT_MS),
      });
    } catch (error) {
      throw new VismaError('unreachable', 'Visma is niet bereikbaar.', 502, error);
    }
    if (res.status === 401 && !retried) {
      tokens.delete(tenantId);
      return api(tenantId, method, apiPath, body, true);
    }
    const text = await res.text();
    let out = null;
    try { out = text ? JSON.parse(text) : null; } catch { out = null; }
    if (!res.ok) {
      const message = out && (out.Message || out.DeveloperErrorMessage || out.message);
      throw new VismaError(res.status === 403 ? 'forbidden' : 'api_error', `Visma: ${message ? String(message).slice(0, 300) : `status ${res.status}`}`,
        502, new Error(`Visma ${method} ${apiPath.split('?')[0]} gaf ${res.status}: ${text.slice(0, 500)}`));
    }
    return out;
  }
  /**
   * De lijst uit een antwoord van Visma (met of zonder Data).
   * @param {*} out Het antwoord.
   * @returns {object[]} De items.
   */
  const dataOf = (out) => (Array.isArray(out) ? out : (out && Array.isArray(out.Data) ? out.Data : []));

  /**
   * Haalt een lijst op over meerdere pagina's van 200.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} apiPath Pad onder /v2.
   * @param {number} [maxPages] Hooguit zoveel pagina's.
   * @returns {Promise<object[]>} Alle items.
   */
  async function list(tenantId, apiPath, maxPages = 10) {
    const all = [];
    for (let page = 1; page <= maxPages; page++) {
      const out = await api(tenantId, 'GET', `${apiPath}${apiPath.includes('?') ? '&' : '?'}$page=${page}&$pagesize=200`);
      const items = dataOf(out);
      all.push(...items);
      const total = out && out.Meta ? Number(out.Meta.TotalNumberOfPages) || 1 : 1;
      if (page >= total || !items.length) break;
    }
    return all;
  }

  /**
   * Artikelen en betalingstermijnen uit Visma, om te kiezen.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ source?: string, actor?: string }} [origin] Wie het vraagt (voor het logboek).
   * @returns {Promise<{ articles: object[], terms: object[] }>} Actieve artikelen en betalingstermijnen.
   */
  async function options(tenantId, origin = { source: 'handmatig' }) {
    let articles;
    let terms;
    try {
      [articles, terms] = await Promise.all([list(tenantId, '/articles'), list(tenantId, '/termsofpayments')]);
    } catch (error) {
      if (error instanceof VismaError) note(tenantId, { kind: 'opties', direction: 'van', ok: false, message: error.message }, origin);
      throw error;
    }
    note(tenantId, { kind: 'opties', direction: 'van', ok: true, message: `${articles.length} artikelen en ${terms.length} betalingstermijnen opgehaald` }, origin);
    return {
      articles: articles.filter((article) => article.IsActive !== false).map((article) => ({ id: article.Id, number: cleanText(article.Number, 40), name: cleanText(article.Name, 120) })),
      terms: terms.map((term) => ({ id: term.Id, name: cleanText(term.Name, 120), days: Number(term.NumberOfDays) || 0 })),
    };
  }

  // ---------- Doorsturen ----------
  /**
   * Zorgt dat de debiteur als klant in Visma staat (klantnummer = debiteurnummer);
   * een bestaand klantnummer wordt alleen gekoppeld als het dezelfde klant is.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} debtorId Id van de debiteur.
   * @param {object} vismaSettings De instelling visma (betalingstermijn).
   * @param {object} [origin] Wie of wat het startte (voor het logboek).
   * @returns {Promise<string>} Id van de klant in Visma.
   */
  async function pushDebtor(tenantId, debtorId, vismaSettings, origin = {}) {
    const row = prepare('SELECT visma_customer_id FROM debtors WHERE tenant_id = ? AND id = ?').get(tenantId, debtorId);
    if (!row) throw new VismaError('no_debtor', 'De factuur heeft geen debiteur.', 409);
    if (row.visma_customer_id) return row.visma_customer_id;
    const debtor = debtors.get(tenantId, debtorId);
    if (!vismaSettings.termsOfPaymentId) throw new VismaError('no_terms', 'Kies in Beheer → Instellingen → Visma een betalingstermijn voor nieuwe klanten.', 409);
    // Bestaat het klantnummer al in Visma? Alleen koppelen als het dezelfde klant is.
    const found = dataOf(await api(tenantId, 'GET', `/customers?$filter=${encodeURIComponent(`CustomerNumber eq '${debtor.number}'`)}`))[0];
    let id;
    if (found) {
      if (cleanText(found.Name).toLowerCase() !== debtor.name.trim().toLowerCase()) {
        throw new VismaError('number_taken', `Klantnummer ${debtor.number} bestaat in Visma al voor "${cleanText(found.Name)}". Verhoog het eerste debiteurnummer in Facturen → Instellingen.`, 409);
      }
      id = found.Id;
      note(tenantId, { kind: 'klant', direction: 'naar', ok: true, reference: `Debiteur ${debtor.number}`, message: 'Gekoppeld aan de bestaande klant in Visma' }, origin);
    } else {
      if (!vismaSettings.parts.customers) throw new VismaError('customers_off', `Klanten aanmaken in Visma staat uit en debiteur ${debtor.number} staat er nog niet in.`, 409);
      id = (await api(tenantId, 'POST', '/customers', customerBody(debtor, vismaSettings.termsOfPaymentId))).Id;
      note(tenantId, { kind: 'klant', direction: 'naar', ok: true, reference: `Debiteur ${debtor.number}`, message: 'Klant aangemaakt in Visma' }, origin);
    }
    prepare('UPDATE debtors SET visma_customer_id = ? WHERE tenant_id = ? AND id = ?').run(String(id), tenantId, debtorId);
    return String(id);
  }

  /**
   * Controleert met de actuele instelling of deze factuur nu naar Visma mag: de koppeling niet gepauzeerd en het onderdeel (verkoop- of creditfacturen) aan.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ kind: string }} invoice De factuur.
   * @returns {void} Gooit een VismaError met code paused of part_off.
   */
  function assertMayPush(tenantId, invoice) {
    const current = vismaSettingsOf(tenantId);
    const part = invoice.kind === 'credit' ? 'credits' : 'invoices';
    if (current.paused) throw new VismaError('paused', 'De koppeling staat op pauze: hervat hem eerst.', 409);
    if (!current.parts[part]) throw new VismaError('part_off', `${CONTROL_PARTS[part]} staat uit.`, 409);
  }

  /**
   * Stuurt één factuur naar Visma; een fout komt op de factuur (visma_error).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} invoiceId Id van de factuur.
   * @param {object} [origin] Wie of wat het startte (voor het logboek).
   * @returns {Promise<object>} De bijgewerkte factuur. Gooit een VismaError.
   */
  async function pushInvoiceNow(tenantId, invoiceId, origin = {}) {
    const invoice = invoices.get(tenantId, invoiceId);
    if (!invoice) throw new VismaError('not_found', 'Factuur niet gevonden.', 404);
    if (invoice.status === 'concept') throw new VismaError('not_final', 'Maak de factuur eerst definitief.', 409);
    if (invoice.vismaInvoiceId) return invoice;
    const vismaSettings = vismaSettingsOf(tenantId);
    assertMayPush(tenantId, invoice);
    const settings = Core.sanitizeSettings(settingsFor(tenantId).get('invoicing'));
    try {
      const original = invoice.kind === 'credit' && invoice.creditOf ? invoices.get(tenantId, invoice.creditOf) : null;
      const built = invoiceBody(invoice, 'x', vismaSettings, settings, original && original.vismaInvoiceId);
      if (built.error) throw new VismaError('no_article', built.error, 409);
      const customerId = await pushDebtor(tenantId, invoice.debtorId, vismaSettings, origin);
      // Pauzeren of een onderdeel uitzetten tijdens het aanmaken van de klant geldt ook voor deze factuur.
      assertMayPush(tenantId, invoice);
      const out = await api(tenantId, 'POST', '/customerinvoices', { ...built.body, CustomerId: customerId });
      prepare("UPDATE invoices SET visma_invoice_id = ?, visma_number = ?, visma_synced_at = ?, visma_error = '' WHERE tenant_id = ? AND id = ?")
        .run(String(out && out.Id), cleanText(out && out.InvoiceNumber, 40), new Date().toISOString(), tenantId, invoice.id);
      note(tenantId, {
        kind: 'factuur', direction: 'naar', ok: true, reference: invoice.number,
        message: `${invoice.kind === 'credit' ? 'Creditfactuur' : 'Verkoopfactuur'} aangemaakt in Visma${out && out.InvoiceNumber ? ` (nummer ${cleanText(out.InvoiceNumber, 40)})` : ''}`,
      }, origin);
    } catch (error) {
      if (error instanceof VismaError && !CONTROL_CODES.includes(error.code)) {
        prepare('UPDATE invoices SET visma_error = ? WHERE tenant_id = ? AND id = ?').run(error.message.slice(0, 300), tenantId, invoice.id);
        note(tenantId, { kind: 'factuur', direction: 'naar', ok: false, reference: invoice.number, message: error.message }, origin);
      }
      throw error;
    }
    return invoices.get(tenantId, invoice.id);
  }

  /**
   * Handmatig één factuur doorsturen, in dezelfde wachtrij per omgeving als sync: een gelijktijdige ronde of tweede klik kan dezelfde factuur zo niet twee keer in Visma zetten (TE-14).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} invoiceId Id van de factuur.
   * @param {object} [origin] Wie of wat het startte (voor het logboek).
   * @returns {Promise<object>} De bijgewerkte factuur. Gooit een VismaError.
   */
  function pushInvoice(tenantId, invoiceId, origin = {}) {
    const previous = running.get(tenantId) || Promise.resolve();
    const next = previous.catch(() => {}).then(() => pushInvoiceNow(tenantId, invoiceId, origin));
    running.set(tenantId, next);
    next.finally(() => { if (running.get(tenantId) === next) running.delete(tenantId); }).catch(() => {});
    return next;
  }

  /**
   * Extra voorwaarden voor facturen die nog moeten: vanaf visma.since en alleen de soorten waarvan het onderdeel aan staat.
   * Staat klanten aanmaken uit, dan alleen facturen van debiteuren die al aan een Visma-klant gekoppeld zijn: de rest zou
   * elke keer mislukken en de batch (oudste eerst) voor latere facturen blokkeren.
   * @param {string} tenantId Id van de omgeving.
   * @param {object} vismaSettings De instelling visma.
   * @returns {{ sql: string, args: Array }} Het stuk SQL (begint met AND) en de parameters.
   */
  function pendingFilter(tenantId, vismaSettings) {
    let sql = '';
    const args = [];
    if (vismaSettings.since) { sql += ' AND invoice_date >= ?'; args.push(vismaSettings.since); }
    if (!vismaSettings.parts.credits) sql += " AND kind <> 'credit'";
    if (!vismaSettings.parts.invoices) sql += " AND kind = 'credit'";
    if (!vismaSettings.parts.customers) { sql += ' AND debtor_id IN (SELECT id FROM debtors WHERE tenant_id = ? AND visma_customer_id IS NOT NULL)'; args.push(tenantId); }
    return { sql, args };
  }

  /**
   * Stuurt alle definitieve facturen vanaf visma.since die nog niet in Visma staan (oudste eerst, hooguit BATCH).
   * @param {string} tenantId Id van de omgeving.
   * @param {object} [origin] Wie of wat het startte (voor het logboek).
   * @returns {Promise<{ sent?: number, failed?: number, errors?: string[], skipped?: string }>} Aantallen en de eerste foutmeldingen.
   */
  async function sync(tenantId, origin = {}) {
    if (!connected(tenantId)) return { skipped: 'not_connected' };
    const vismaSettings = vismaSettingsOf(tenantId);
    if (vismaSettings.paused) return { skipped: 'paused' };
    const pending = pendingFilter(tenantId, vismaSettings);
    const ids = prepare(`SELECT id FROM invoices WHERE tenant_id = ? AND status <> 'concept' AND visma_invoice_id IS NULL${pending.sql} ORDER BY finalized_at, number LIMIT ${BATCH}`)
      .all(tenantId, ...pending.args).map((row) => row.id);
    const out = { sent: 0, failed: 0, errors: [] };
    for (const id of ids) {
      try {
        await pushInvoiceNow(tenantId, id, origin);
        out.sent++;
      } catch (error) {
        if (!(error instanceof VismaError)) throw error;
        out.failed++;
        if (out.errors.length < 5) out.errors.push(error.message);
        // Verbinding of instelling ontbreekt: de rest heeft hetzelfde probleem.
        if (['not_connected', 'disconnecting', 'not_configured', 'reconnect', 'token_failed', 'unreachable', 'no_terms', 'forbidden'].includes(error.code)) break;
      }
    }
    return out;
  }

  /**
   * Doorsturen per omgeving na elkaar (nooit twee keer tegelijk).
   * @param {string} tenantId Id van de omgeving.
   * @param {object} [origin] Wie of wat het startte (voor het logboek).
   * @returns {Promise<object>} Het resultaat van sync.
   */
  function run(tenantId, origin = {}) {
    const previous = running.get(tenantId) || Promise.resolve();
    const next = previous.catch(() => {}).then(() => sync(tenantId, origin));
    running.set(tenantId, next);
    next.finally(() => { if (running.get(tenantId) === next) running.delete(tenantId); }).catch(() => {});
    return next;
  }

  /**
   * Na definitief: kort daarna doorsturen als automatisch aan staat.
   * @param {string} tenantId Id van de omgeving.
   */
  function schedule(tenantId) {
    if (timers.has(tenantId)) return;
    try {
      if (!connected(tenantId) || !vismaSettingsOf(tenantId).autoSync || vismaSettingsOf(tenantId).paused) return;
    } catch { return; }
    const timer = setTimeout(() => {
      timers.delete(tenantId);
      run(tenantId).catch((error) => log.warn(`Visma (${tenantId}): doorsturen mislukt: ${error.code || error.message}`));
    }, DEBOUNCE_MS);
    if (timer.unref) timer.unref();
    timers.set(tenantId, timer);
  }

  /**
   * Doorsturen voor alle omgevingen met automatisch aan (elke 10 minuten).
   * @param {string[]} tenantIds De omgevingen.
   * @returns {Promise<object>} Resultaat per omgeving.
   */
  async function runAll(tenantIds) {
    const out = {};
    for (const id of tenantIds) {
      try {
        if (!connected(id) || !vismaSettingsOf(id).autoSync || vismaSettingsOf(id).paused) continue;
        out[id] = await run(id);
      } catch (error) {
        log.warn(`Visma (${id}): doorsturen mislukt: ${error.code || error.message}`);
      }
    }
    return out;
  }

  /**
   * Stand van de koppeling voor het scherm Facturen → Visma.
   * @param {string} tenantId Id van de omgeving.
   * @returns {object} configured, environment, connected, settings, overview, pending, held (wachten omdat een onderdeel uit staat) en failed.
   */
  function status(tenantId) {
    const registration = app(tenantId);
    const vismaSettings = vismaSettingsOf(tenantId);
    const pending = pendingFilter(tenantId, vismaSettings);
    const counts = prepare(`SELECT COUNT(*) AS n, SUM(CASE WHEN visma_error <> '' THEN 1 ELSE 0 END) AS failed FROM invoices
      WHERE tenant_id = ? AND status <> 'concept' AND visma_invoice_id IS NULL${pending.sql}`)
      .get(tenantId, ...pending.args);
    // Facturen die wachten omdat een onderdeel uit staat: alleen uitrekenen als er iets uit staat.
    let held = 0;
    if (Object.values(vismaSettings.parts).some((on) => !on)) {
      const everything = prepare(`SELECT COUNT(*) AS n FROM invoices WHERE tenant_id = ? AND status <> 'concept' AND visma_invoice_id IS NULL${vismaSettings.since ? ' AND invoice_date >= ?' : ''}`)
        .get(tenantId, ...(vismaSettings.since ? [vismaSettings.since] : []));
      held = Math.max(0, (Number(everything && everything.n) || 0) - (Number(counts && counts.n) || 0));
    }
    return {
      configured: registration.configured, environment: registration.environment, connected: connected(tenantId),
      settings: vismaSettings, overview: describeConnection(vismaSettings.scopes), pending: Number(counts && counts.n) || 0, held, failed: Number(counts && counts.failed) || 0,
    };
  }

  return { authorizeUrl, finishConnect, disconnect, connected, api, options, pushInvoice, sync, run, schedule, runAll, status, app, defaultRedirectOf, note, logbook: vismaLog };
}

/**
 * Registreert de routes (recht facturen): status, opties uit Visma,
 * instellingen, verbinden (OAuth) en verbreken, nu doorsturen, één factuur
 * doorsturen en de app-gegevens van de eigen omgeving.
 * @param {object} app De Express-app.
 * @param {object} ctx visma, requireRight, requireJson, audit, settingsFor en syncLimiter.
 */
function registerVismaRoutes(app, { visma, requireRight, requireJson, audit, settingsFor, syncLimiter }) {
  const requireInvoices = requireRight('facturen');
  /**
   * De actieve omgeving van het verzoek.
   * @param {object} req Het Express-verzoek.
   * @returns {string} Id van de tenant.
   */
  const tenantOf = (req) => req.tenantId || req.user.tenant_id;
  const limiter = syncLimiter || ((req, res, next) => next());
  /**
   * Stuurt een VismaError als antwoord; een andere fout wordt opnieuw gegooid.
   * @param {object} res Het Express-antwoord.
   * @param {Error} error De fout.
   */
  const fail = (res, error) => {
    if (!(error instanceof VismaError)) throw error;
    withCause(res, error).status(error.status).json({ error: error.code, message: error.message });
  };
  /**
   * Maakt van een async route-afhandeling een gewone: een VismaError wordt een antwoord, een andere fout gaat naar Express.
   * @param {Function} handler De async afhandeling (req, res, next).
   * @returns {Function} De route-afhandeling.
   */
  const wrap = (handler) => (req, res, next) => Promise.resolve(handler(req, res, next)).catch((error) => {
    try { fail(res, error); } catch (nextError) { next(nextError); }
  });

  app.get('/api/visma', requireInvoices, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.json({ ...visma.status(tenantOf(req)), groups: Core.GROUPS, rates: Core.VAT_RATES });
  });

  app.get('/api/visma/options', requireInvoices, limiter, wrap(async (req, res) => {
    res.json(await visma.options(tenantOf(req), { source: 'handmatig', actor: req.user.display_name }));
  }));

  // Het logboek van de koppeling, nieuwste eerst, met een cursor voor de volgende pagina.
  app.get('/api/visma/log', requireInvoices, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.json(visma.logbook.list(tenantOf(req), { limit: req.query.limit, before: String(req.query.before || '').slice(0, 80), onlyErrors: req.query.errors === '1' }));
  });

  app.put('/api/visma/settings', requireJson, requireInvoices, (req, res) => {
    const settings = settingsFor(tenantOf(req));
    const current = settings.get('visma');
    const body = req.body || {};
    const next = sanitizeVisma({
      ...current, articles: body.articles, termsOfPaymentId: body.termsOfPaymentId, autoSync: body.autoSync === true,
      since: body.since === undefined ? current.since : body.since,
    });
    // Automatisch aangezet zonder datum: vanaf vandaag (oudere facturen staan al in Visma).
    if (next.autoSync && !next.since) next.since = Core.today();
    settings.update({ visma: next }, req.user.id);
    audit(req, 'instellingen_gewijzigd', { fields: ['visma'] });
    res.json(visma.status(tenantOf(req)));
  });

  // Verbinden: de browser gaat naar Visma en komt terug op /api/visma/callback.
  app.post('/api/visma/connect', requireJson, requireInvoices, wrap(async (req, res) => {
    res.json({ url: visma.authorizeUrl(tenantOf(req), req.user.id) });
  }));

  app.get('/api/visma/callback', requireInvoices, wrap(async (req, res) => {
    /**
     * Stuurt de browser terug naar Beheer > Visma (relatief, werkt ook onder een padprefix).
     * @param {string} query De querystring met de uitkomst.
     * @returns {object} Het antwoord.
     */
    const back = (query) => res.redirect(303, `../../beheer/?${query}#visma`);
    if (req.query.error) {
      visma.note(tenantOf(req), { kind: 'aanmelding', ok: false, message: 'Verbinden is afgebroken of geweigerd bij Visma' }, { source: 'handmatig', actor: req.user.display_name });
      return back('visma=geweigerd');
    }
    try {
      await visma.finishConnect(String(req.query.state || ''), String(req.query.code || ''), {
        tenantId: tenantOf(req), userId: req.user.id, userName: req.user.display_name,
      });
    } catch (error) {
      if (!(error instanceof VismaError)) throw error;
      console.warn(`Visma verbinden mislukt (${tenantOf(req)}): ${error.code}`);
      visma.note(tenantOf(req), { kind: 'aanmelding', ok: false, message: `Verbinden mislukt: ${error.message}` }, { source: 'handmatig', actor: req.user.display_name });
      return back(`visma=fout&reden=${encodeURIComponent(error.code)}`);
    }
    audit(req, 'visma_verbonden', {});
    back('visma=verbonden');
  }));

  app.post('/api/visma/disconnect', requireJson, requireInvoices, wrap(async (req, res) => {
    const { revoked } = await visma.disconnect(tenantOf(req), req.user.id, req.user.display_name);
    audit(req, 'visma_verbroken', { revoked });
    res.json({ ...visma.status(tenantOf(req)), revoked });
  }));

  // Bediening: pauzeren/hervatten en de onderdelen aan of uit; elke wijziging komt in het logboek en het auditlog.
  app.put('/api/visma/controls', requireJson, requireInvoices, (req, res) => {
    const tenantId = tenantOf(req);
    const current = visma.status(tenantId).settings;
    const body = req.body || {};
    const next = sanitizeVisma({
      ...current,
      paused: typeof body.paused === 'boolean' ? body.paused : current.paused,
      parts: Object.fromEntries(Object.keys(CONTROL_PARTS).map((key) => [key, body.parts && typeof body.parts[key] === 'boolean' ? body.parts[key] : current.parts[key]])),
    });
    const origin = { source: 'handmatig', actor: req.user.display_name };
    const changes = [];
    if (next.paused !== current.paused) changes.push(next.paused ? 'Koppeling gepauzeerd: er gaat niets meer naar Visma' : 'Koppeling hervat');
    for (const [key, label] of Object.entries(CONTROL_PARTS)) if (next.parts[key] !== current.parts[key]) changes.push(`${label}: ${next.parts[key] ? 'aan' : 'uit'}`);
    if (changes.length) {
      settingsFor(tenantId).update({ visma: next }, req.user.id);
      for (const message of changes) visma.note(tenantId, { kind: 'instelling', ok: true, message }, origin);
      audit(req, 'visma_bediening', { paused: next.paused, parts: next.parts });
    }
    res.json(visma.status(tenantId));
  });

  app.post('/api/visma/sync', requireJson, requireInvoices, limiter, wrap(async (req, res) => {
    const out = await visma.run(tenantOf(req), { source: 'handmatig', actor: req.user.display_name });
    if (out.skipped) return res.status(409).json({ error: out.skipped, message: out.skipped === 'paused' ? 'De koppeling staat op pauze: hervat hem eerst.' : 'Deze omgeving is niet verbonden met Visma.' });
    if (out.sent) audit(req, 'facturen_naar_visma', { count: out.sent });
    res.json({ ...out, status: visma.status(tenantOf(req)) });
  }));

  app.post('/api/visma/invoices/:id', requireJson, requireInvoices, limiter, wrap(async (req, res) => {
    const invoice = await visma.pushInvoice(tenantOf(req), req.params.id, { source: 'handmatig', actor: req.user.display_name });
    audit(req, 'factuur_naar_visma', { invoiceId: invoice.id, number: invoice.number });
    res.json(invoice);
  }));

  // ---------- De app-registratie bij Visma van de eigen omgeving (recht facturen) ----------
  /**
   * De app-gegevens van een omgeving, zonder het secret.
   * @param {string} tenantId Id van de omgeving.
   * @returns {{ app: object, secretSet: boolean, defaultRedirect: string }} De registratie, of het secret is ingevuld, en de redirect URI die uit het webadres volgt (leeg zonder webadres).
   */
  const appView = (tenantId) => {
    const settings = settingsFor(tenantId);
    return { app: settings.get('vismaApp'), secretSet: Boolean(settings.get('vismaClientSecret')), defaultRedirect: visma.defaultRedirectOf(tenantId) };
  };
  app.get('/api/visma/app', requireInvoices, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.json(appView(tenantOf(req)));
  });
  app.put('/api/visma/app', requireJson, requireInvoices, (req, res) => {
    const body = req.body || {};
    const patch = { vismaApp: sanitizeVismaApp(body) };
    // Een ingevulde redirect URI die niet klopt wordt afgekeurd in plaats van stil vervangen (T-15).
    if (typeof body.redirectUri === 'string' && body.redirectUri.trim() && !patch.vismaApp.redirectUri) {
      return res.status(400).json({ error: 'invalid_setting', field: 'redirectUri', message: 'De redirect URI moet met https beginnen en op /app/api/visma/callback eindigen. Laat hem leeg om het webadres uit Beheer → Webshop → Betalen te gebruiken.' });
    }
    // Het refresh token en het gecachte access token horen bij de oude app: een andere app of omgeving pas na verbreken.
    const current = settingsFor(tenantOf(req)).get('vismaApp');
    const changesApp = patch.vismaApp.clientId !== (current.clientId || '') || patch.vismaApp.environment !== (current.environment || 'sandbox')
      || (typeof body.clientSecret === 'string' && body.clientSecret.trim() !== '') || body.clearSecret === true;
    if (changesApp && visma.connected(tenantOf(req))) {
      return res.status(409).json({ error: 'disconnect_first', message: 'Verbreek eerst de verbinding met Visma voordat je de app-gegevens wijzigt; verbind daarna opnieuw.' });
    }
    if (typeof body.clientSecret === 'string' && body.clientSecret.trim()) patch.vismaClientSecret = body.clientSecret.trim();
    if (body.clearSecret === true) patch.vismaClientSecret = '';
    try {
      settingsFor(tenantOf(req)).update(patch, req.user.id);
    } catch (error) {
      // Alleen een ongeldige instelling is een 400 met de melding; een andere fout (database) wordt een 500 met foutcode.
      if (!error || error.name !== 'SettingsError') throw error;
      return res.status(400).json({ error: 'invalid_setting', field: error.field, message: error.message });
    }
    audit(req, 'instellingen_gewijzigd', { fields: Object.keys(patch) });
    // Alleen de namen van de gewijzigde velden in het logboek, nooit een waarde of het secret.
    const changedFields = Object.keys(patch.vismaApp).filter((field) => String(patch.vismaApp[field] ?? '') !== String(current[field] ?? ''));
    if (patch.vismaClientSecret !== undefined) changedFields.push(patch.vismaClientSecret ? 'clientSecret' : 'clientSecret (gewist)');
    if (changedFields.length) visma.note(tenantOf(req), { kind: 'instelling', ok: true, message: `App-gegevens bij Visma gewijzigd: ${changedFields.join(', ')}` }, { source: 'handmatig', actor: req.user.display_name });
    res.json(appView(tenantOf(req)));
  });
}

module.exports = { createVisma, registerVismaRoutes, describeConnection, CONTROL_PARTS, sanitizeVisma, sanitizeVismaApp, redirectFrom, splitAddress, customerBody, invoiceBody, VismaError, HOSTS, SCOPES };
