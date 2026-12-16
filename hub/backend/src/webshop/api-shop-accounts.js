// Klantaccounts van de webshop via de webshop-API van de nieuwe stack (ADR 0048, 0060): dezelfde functies als
// shop-accounts.js (viewer, login, register, logout, wachtwoord herstellen, e-mail bevestigen), maar het account en de
// sessie staan in de API. De shop bewaart alleen de shopsessie (sps_…) in een eigen httpOnly-cookie en stuurt die als
// kop X-Shop-Session mee. Een middleware (resolve) zoekt per verzoek het account op, zodat viewer(req) synchroon blijft.

// @ts-check
const crypto = require('node:crypto');
const { parseCookies } = require('../beveiliging/auth');
const { fillMsOf } = require('./form-fill');

/** Naam van de sessiecookie van de shop op de API (over https met voorvoegsel `__Host-`). */
const SESSION_COOKIE = 'aquatech_shopsessie';
/** Een shopsessie uit de API. */
const SESSION_PATTERN = /^sps_[A-Za-z0-9]{20,100}$/;
/** Hoe lang (s) de browser de sessie onthoudt; de API laat hem eerder vervallen (30 dagen niet gebruikt, 90 dagen na inloggen). */
const COOKIE_MAX_AGE = 90 * 24 * 60 * 60;
/** Hoe lang (ms) een opgezocht account per sessie in het geheugen blijft. */
const CACHE_MS = 30 * 1000;
/** Hoeveel sessies het geheugen hoogstens onthoudt. */
const CACHE_MAX = 5000;
/** De cookie die alleen de app (Laravel) zet; zonder die cookie is de bezoeker nooit in de app ingelogd. */
const APP_COOKIE_PATTERN = /(?:^|;\s*)XSRF-TOKEN=/;
/** De cookies van de shop zelf (shopsessie, gasttoken): die gaan nooit mee naar de controle op medewerkers. */
const SHOP_COOKIE_PATTERN = /^(?:__Host-)?aquatech_/;

/**
 * Of het verzoek via https binnenkomt (achter de tunnel de kop X-Forwarded-Proto).
 * @param {object} req Het verzoek.
 * @returns {boolean} true bij https.
 */
const isSecure = (req) => req.headers['x-forwarded-proto'] === 'https';
/**
 * De naam van de sessiecookie voor dit verzoek.
 * @param {object} req Het verzoek.
 * @returns {string} De cookienaam.
 */
const cookieNameOf = (req) => (isSecure(req) ? `__Host-${SESSION_COOKIE}` : SESSION_COOKIE);

/**
 * Zet (of wist, met een lege waarde) de sessiecookie in het antwoord.
 * @param {object} req Het verzoek.
 * @param {object} res Het antwoord.
 * @param {string} value De sessie, of leeg om te wissen.
 * @returns {void}
 */
function setSessionCookie(req, res, value) {
  const attributes = [`${cookieNameOf(req)}=${value}`, 'Path=/', `Max-Age=${value ? COOKIE_MAX_AGE : 0}`, 'HttpOnly', 'SameSite=Lax', ...(isSecure(req) ? ['Secure'] : [])];
  const previous = res.getHeader('Set-Cookie');
  res.setHeader('Set-Cookie', [...(Array.isArray(previous) ? previous : previous ? [previous] : []), attributes.join('; ')]);
}

/**
 * De shopsessie uit de cookie van het verzoek.
 * @param {object} req Het verzoek.
 * @returns {string} De sessie, of leeg.
 */
function sessionOf(req) {
  const value = parseCookies(req.headers.cookie)[cookieNameOf(req)];
  return typeof value === 'string' && SESSION_PATTERN.test(value) ? value : '';
}

/**
 * Een account uit de API als bezoeker van de shop, in de vorm van viewer() in shop-accounts.js. Het id is het klant-id in de
 * API (bestellingen en prijzen gaan per klant); een medewerker zonder klant krijgt een id dat nooit een klant is.
 * @param {object} account Het account (`AccountData`).
 * @returns {object} De bezoeker.
 */
function viewerFromAccount(account) {
  const customer = account.customer || null;
  const business = Boolean(customer && customer.group === 'zakelijk');
  // Groothandel (ADR 0092): de vlag en de vaste korting komen van de API; de prijzen rekent de API zelf (ShopPricer).
  const wholesale = business && Boolean(customer.wholesale);
  return {
    id: customer ? customer.id : `account:${account.id}`, accountId: account.id, displayName: account.name, username: account.email, email: account.email || '',
    emailVerified: Boolean(account.email_verified), customerGroup: business ? 'zakelijk' : '',
    wholesale, wholesaleDiscount: wholesale ? (Number(customer.wholesale_discount_bp) || 0) / 100 : 0, isCustomer: Boolean(customer), isStaff: Boolean(account.staff), canStock: false,
    // Alleen het goedgekeurde btw-nummer van een zakelijke klant: daarmee kan de btw worden verlegd (de API beslist).
    profile: customer ? { customerGroup: business ? 'zakelijk' : '', companyName: customer.company_name || '', kvkNumber: '', vatNumber: business ? String(customer.vat_number || '') : '', businessRequest: customer.business_requested && !business ? 'aangevraagd' : '' } : null,
  };
}

/**
 * Maakt de accountfuncties van de shop op de API.
 * @param {{ api: { request: Function } }} deps De verbinding met de API (shop-api.js).
 * @returns {object} Dezelfde functies als shop-accounts.js die de shop gebruikt, plus resolve(req) voor de middleware.
 */
function createApiShopAccounts({ api }) {
  /** Per sessie het opgezochte account (of null) en tot wanneer dat geldt. */
  const cache = new Map();
  /** Per set cookies van de app (als hash) of de bezoeker daar als medewerker is ingelogd, en tot wanneer dat geldt. */
  const staffCache = new Map();

  /**
   * Onthoudt het account van een sessie (begrensd geheugen).
   * @param {string} session De sessie.
   * @param {?object} account Het account, of null als de sessie niet (meer) geldt.
   * @returns {void}
   */
  const remember = (session, account) => {
    if (cache.size >= CACHE_MAX) cache.clear();
    cache.set(session, { account, until: Date.now() + CACHE_MS });
  };

  /**
   * Zoekt het account bij de sessiecookie op (bij de API, kort onthouden) en zet het op het verzoek; viewer(req) leest het daarna.
   * Een sessie die de API niet (meer) kent wordt uit de browser gewist.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @returns {Promise<void>}
   */
  async function resolveSession(req, res) {
    const session = sessionOf(req);
    req.shopSession = session;
    req.shopAccount = null;
    if (!session) return;
    const known = cache.get(session);
    if (known && known.until > Date.now()) { req.shopAccount = known.account; return; }
    const { status, data } = await api.request('GET', 'shop/account', { req, session });
    if (status === 200 && data.account) {
      remember(session, data.account);
      req.shopAccount = data.account;
    } else if (status === 401) {
      remember(session, null);
      setSessionCookie(req, res, '');
    } else {
      throw new Error(`Account ophalen bij de webshop-API mislukt (status ${status}).`);
    }
  }

  /**
   * Zet op het verzoek of de bezoeker in de app als medewerker is ingelogd (de sessiecookie van de app komt mee naar de shop,
   * dezelfde herkomst), zodat de knop Beheer ook zonder shopaccount verschijnt. Alleen met de cookies van de app, kort onthouden;
   * een fout bij de API betekent "geen medewerker" en stoort de pagina nooit.
   * @param {object} req Het verzoek.
   * @returns {Promise<void>}
   */
  async function resolveAppStaff(req) {
    req.shopAppStaff = false;
    const header = String(req.headers.cookie || '');
    if (!APP_COOKIE_PATTERN.test(header)) return;
    const cookie = header.split(';').map((part) => part.trim()).filter((part) => part && !SHOP_COOKIE_PATTERN.test(part)).join('; ');
    const key = crypto.createHash('sha256').update(cookie).digest('hex');
    const known = staffCache.get(key);
    if (known && known.until > Date.now()) { req.shopAppStaff = known.staff; return; }
    let staff = false;
    try {
      const { status, data } = await api.request('GET', 'shop/staff', { req, cookie });
      staff = status === 200 && Boolean(data) && data.staff === true;
    } catch (error) {
      console.error(`Controle op medewerker bij de webshop-API mislukt: ${/** @type {Error} */ (error).message}`);
    }
    if (staffCache.size >= CACHE_MAX) staffCache.clear();
    staffCache.set(key, { staff, until: Date.now() + CACHE_MS });
    req.shopAppStaff = staff;
  }

  /**
   * Zoekt de shopsessie en (zonder medewerkersaccount in de shop) de app-sessie van de bezoeker op en zet ze op het verzoek.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @returns {Promise<void>}
   */
  async function resolve(req, res) {
    await resolveSession(req, res);
    if (req.shopAccount && req.shopAccount.staff) req.shopAppStaff = false;
    else await resolveAppStaff(req);
  }

  /**
   * Een foutantwoord van de API als foutmelding voor de shop.
   * @param {number} status De status.
   * @param {any} data Het antwoord.
   * @param {string} fallback De melding als de API er geen gaf.
   * @returns {{ error: string, status: number }} De fout.
   */
  const refusal = (status, data, fallback) => ({ error: String((data && data.message) || fallback), status: status >= 400 && status < 600 ? status : 400 });

  return {
    resolve,
    /**
     * De ingelogde bezoeker (na resolve), of null.
     * @param {object} req Het verzoek.
     * @returns {?object} De bezoeker.
     */
    viewer: (req) => (req.shopAccount ? viewerFromAccount(req.shopAccount) : null),
    /**
     * Of de bezoeker in de app als medewerker is ingelogd (na resolve), ook zonder shopaccount: voor de knop naar het beheer.
     * @param {object} req Het verzoek.
     * @returns {boolean} true bij een medewerker.
     */
    appStaff: (req) => req.shopAppStaff === true,
    /**
     * Een nieuw wachtwoord forceren kent de shop op de API niet.
     * @returns {boolean} Altijd false.
     */
    mustChangePassword: () => false,
    /**
     * Mails (bevestigen, herstellen) verstuurt de API.
     * @returns {boolean} Altijd true.
     */
    mailReady: () => true,
    /**
     * De limiet op bevestigingsmails houdt de API bij.
     * @returns {boolean} Altijd false.
     */
    verificationLimited: () => false,
    /**
     * Een nieuwe bevestigingsmail vraagt de klant door opnieuw in te loggen (de API stuurt hem dan).
     * @returns {Promise<boolean>} Altijd false (niets verstuurd).
     */
    sendVerification: async () => false,
    /**
     * De bedrijfsgegevens van de bezoeker (voor het account en het afrekenformulier).
     * @param {?object} viewer De bezoeker.
     * @returns {object} Klantgroep en bedrijfsgegevens.
     */
    businessProfile: (viewer) => (viewer && viewer.profile) || { customerGroup: '', companyName: '', kvkNumber: '', vatNumber: '', businessRequest: '' },
    /**
     * Een ingelogde particuliere klant vraagt een zakelijk account aan (ADR 0092); een beheerder keurt het goed.
     * @param {object} req Het verzoek (met de shopsessie).
     * @param {object} viewer De ingelogde klant.
     * @param {{ companyName?: string, kvkNumber?: string, vatNumber?: string }} fields De ingevulde bedrijfsgegevens.
     * @returns {Promise<{ ok?: true, error?: string, status?: number }>} Gelukt, of een foutmelding.
     */
    async requestBusiness(req, viewer, fields) {
      const session = req.shopSession || sessionOf(req);
      if (!session) return { error: 'Log opnieuw in om een zakelijk account aan te vragen.', status: 401 };
      const body = {
        company_name: String(fields.companyName ?? '').trim().slice(0, 160), kvk_number: String(fields.kvkNumber ?? '').replace(/\s/g, '').slice(0, 20),
        vat_number: String(fields.vatNumber ?? '').trim().slice(0, 20) || null,
        // Spamcontrole van de API (SpamGuard): leeg lokveld en invultijd.
        website: '', form_ms: fillMsOf(req.body),
      };
      const { status, data } = await api.request('POST', 'shop/account/business-request', { req, session, body });
      if (status !== 200 || !data.account) return refusal(status, data, 'Een zakelijk account aanvragen is niet gelukt.');
      remember(session, data.account);
      req.shopAccount = data.account;
      return { ok: true };
    },
    /**
     * Logt in bij de API en zet de sessiecookie.
     * @param {object} req Het verzoek.
     * @param {object} res Het antwoord.
     * @param {{ login: *, password: * }} fields E-mailadres en wachtwoord.
     * @returns {Promise<{ user?: object, error?: string, status?: number }>} Het account of een fout.
     */
    async login(req, res, { login, password }) {
      const { status, data } = await api.request('POST', 'shop/account/login', { req, body: { email: String(login ?? '').trim().slice(0, 254), password: String(password ?? '').slice(0, 1024) } });
      if (status !== 200 || !SESSION_PATTERN.test(String(data.session || ''))) return refusal(status, data, 'Inloggen is niet gelukt.');
      setSessionCookie(req, res, data.session);
      remember(data.session, data.account);
      return { user: { ...data.account, must_change_password: false } };
    },
    /**
     * Maakt een account bij de API; zonder te bevestigen e-mailadres is de klant meteen ingelogd.
     * @param {object} req Het verzoek.
     * @param {object} res Het antwoord.
     * @param {object} fields Het formulier (displayName, email, password, password2, phone, business, companyName, kvkNumber, vatNumber, website).
     * @returns {Promise<{ user?: object, pendingVerification?: boolean, skipped?: boolean, error?: string, status?: number }>} De uitkomst.
     */
    async register(req, res, fields) {
      if (fields.website) return { skipped: true };
      const password = String(fields.password ?? '');
      if (fields.password2 !== undefined && password !== String(fields.password2)) return { error: 'De wachtwoorden zijn niet gelijk.', status: 400 };
      const business = ['ja', '1', 'on', 'true'].includes(String(fields.business || ''));
      const body = {
        name: String(fields.displayName ?? fields.name ?? '').trim().slice(0, 160), email: String(fields.email ?? '').trim().slice(0, 254), password, password_confirmation: password,
        phone: String(fields.phone ?? '').trim() || null,
        ...(business ? { company_name: String(fields.companyName ?? '').trim() || null, kvk_number: String(fields.kvkNumber ?? '').trim() || null, vat_number: String(fields.vatNumber ?? '').trim() || null } : {}),
        // Spamcontrole van de API (SpamGuard): leeg lokveld en invultijd; de captcha controleert de shop zelf.
        website: '', form_ms: fillMsOf(req.body),
      };
      const { status, data } = await api.request('POST', 'shop/account/register', { req, body });
      if (status !== 201) return refusal(status, data, 'Registreren is niet gelukt.');
      // Een onbevestigd adres krijgt nooit een sessie (AV-02), ook niet als de API er een zou meesturen.
      if (!data.pending_verification && data.session && SESSION_PATTERN.test(String(data.session))) {
        setSessionCookie(req, res, data.session);
        remember(data.session, data.account);
      }
      return { user: { ...data.account }, pendingVerification: Boolean(data.pending_verification) };
    },
    /**
     * Maakt na een betaalde gastbestelling een account bij de API (ADR 0091): alleen een wachtwoord, naam en e-mailadres komen van de
     * bestelling en alleen deze bestelling wordt gekoppeld. Zonder te bevestigen e-mailadres is de klant meteen ingelogd.
     * @param {object} req Het verzoek.
     * @param {object} res Het antwoord.
     * @param {{ id: string, apiAccess?: { guestToken?: string } }} order De gastbestelling met haar gasttoken (uit accessOf).
     * @param {{ password?: *, password2?: *, website?: * }} fields Het formulier.
     * @returns {Promise<{ user?: object, pendingVerification?: boolean, skipped?: boolean, error?: string, status?: number }>} De uitkomst.
     */
    async registerForOrder(req, res, order, fields) {
      if (fields.website) return { skipped: true };
      const guestToken = order && order.apiAccess && order.apiAccess.guestToken;
      if (!guestToken) return { error: 'Bestelling niet gevonden.', status: 404 };
      const password = String(fields.password ?? '');
      if (password !== String(fields.password2 ?? '')) return { error: 'De wachtwoorden zijn niet gelijk.', status: 400 };
      const { status, data } = await api.request('POST', `shop/orders/${order.id}/account`, { req, body: { password, password_confirmation: password }, guestToken });
      if (status !== 201) return refusal(status, data, 'Een account maken is niet gelukt.');
      // Een onbevestigd adres krijgt nooit een sessie (AV-02), ook niet als de API er een zou meesturen.
      if (!data.pending_verification && data.session && SESSION_PATTERN.test(String(data.session))) {
        setSessionCookie(req, res, data.session);
        remember(data.session, data.account);
      }
      return { user: { ...data.account }, pendingVerification: Boolean(data.pending_verification) };
    },
    /**
     * Logt uit bij de API en wist de sessiecookie.
     * @param {object} req Het verzoek.
     * @param {object} res Het antwoord.
     * @returns {Promise<void>}
     */
    async logout(req, res) {
      const session = sessionOf(req);
      setSessionCookie(req, res, '');
      if (!session) return;
      cache.delete(session);
      try { await api.request('POST', 'shop/account/logout', { req, session }); } catch (error) { console.error(`Uitloggen bij de webshop-API mislukt: ${/** @type {Error} */ (error).message}`); }
    },
    /**
     * Vraagt een herstelmail aan (de API stuurt hem, met een link naar wachtwoord-herstellen/ van de shop).
     * @param {object} req Het verzoek.
     * @param {object} res Het antwoord.
     * @param {string} email Het e-mailadres.
     * @returns {Promise<{ ok?: boolean, error?: string, status?: number }>} De uitkomst.
     */
    async forgotPassword(req, res, email) {
      const { status, data } = await api.request('POST', 'shop/account/password/forgot', { req, body: { email: String(email || '').trim().slice(0, 254), website: '', form_ms: fillMsOf(req.body) } });
      return status === 200 ? { ok: true } : refusal(status, data, 'Wachtwoord herstellen is nu niet mogelijk.');
    },
    /**
     * Zet een nieuw wachtwoord met de link uit de herstelmail.
     * @param {object} req Het verzoek.
     * @param {object} res Het antwoord.
     * @param {{ token?: *, email?: *, password?: *, password2?: * }} fields Het formulier.
     * @returns {Promise<{ ok?: boolean, error?: string, status?: number, expired?: boolean }>} De uitkomst.
     */
    async resetPassword(req, res, fields) {
      const password = String(fields.password ?? '');
      if (password !== String(fields.password2 ?? '')) return { error: 'De wachtwoorden zijn niet gelijk.', status: 400 };
      const { status, data } = await api.request('POST', 'shop/account/password/reset', { req, body: { token: String(fields.token ?? '').slice(0, 200), email: String(fields.email ?? '').slice(0, 254), password, password_confirmation: password } });
      if (status === 200) return { ok: true };
      return { ...refusal(status, data, 'Deze link is ongeldig of verlopen.'), expired: data && data.code === 'reset_invalid' };
    },
    /**
     * Bevestigt een e-mailadres met de ondertekende link uit de mail.
     * @param {object} req Het verzoek.
     * @param {object} res Het antwoord.
     * @param {{ id?: *, exp?: *, sig?: * }} link De delen van de link.
     * @returns {Promise<{ ok?: boolean, error?: string, status?: number }>} De uitkomst.
     */
    async verifyEmail(req, res, link) {
      const values = link && typeof link === 'object' ? link : {};
      const { status, data } = await api.request('POST', 'shop/account/email/verify', { req, body: { id: String(values.id ?? '').slice(0, 64), exp: String(values.exp ?? '').slice(0, 20), sig: String(values.sig ?? '').slice(0, 128) } });
      return status === 200 ? { ok: true } : refusal(status, data, 'Deze link is ongeldig, al gebruikt of verlopen.');
    },
  };
}

module.exports = { createApiShopAccounts, viewerFromAccount, sessionOf, SESSION_COOKIE, SESSION_PATTERN };
