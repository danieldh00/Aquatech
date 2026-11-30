// Koppeling met Mollie voor online betalen in de eigen webshop (iDEAL, kaart
// en wat de beheerder in Mollie aanzet): een betaling aanmaken en opvragen via
// de Mollie API v2, en de instelling `shopPayment` (aan/uit, webadres van de
// webshop, op rekening, bewaartijd). De API-sleutel staat versleuteld in de
// instelling `mollieApiKey` en gaat nooit naar de browser. De klant betaalt op
// de pagina van Mollie; de uitkomst halen we altijd zelf bij Mollie op
// (nooit uit het verzoek van de klant of de webhook).

/** Basisadres van de Mollie API. */
// @ts-check
const API = 'https://api.mollie.com/v2';
/** Wie op rekening mag bestellen als dat aan staat. */
const ON_ACCOUNT = ['iedereen', 'zakelijk', 'nooit'];
/** Standaard aantal uren dat een onbetaalde bestelling de voorraad vasthoudt. */
const DEFAULT_HOLD_HOURS = 24;
/** Standaard zoveel dagen houdt een bestelling op rekening de voorraad vast (0 = tot verzenden of annuleren). */
const DEFAULT_ACCOUNT_HOLD_DAYS = 14;
/** Vanaf welk bedrag (excl. btw) de knop Offerte aanvragen standaard verschijnt. */
const DEFAULT_QUOTE_REQUEST_MIN = 500;
/** Hoe lang we op Mollie wachten (milliseconden). */
const TIMEOUT_MS = 15000;

/**
 * Een fout van Mollie of bij het bereiken van Mollie.
 */
class MollieError extends Error {
  /**
   * Maakt de fout.
   * @param {string} message De melding (nooit de sleutel).
   * @param {number} [status] De HTTP-status van Mollie (0 als Mollie niet bereikbaar was).
   * @param {Error} [cause] De onderliggende fout (alleen voor het log en de debugmodus).
   */
  constructor(message, status = 0, cause = undefined) {
    super(message, cause ? { cause } : undefined);
    this.name = 'MollieError';
    this.status = status;
  }
}

/**
 * Maakt van het ingevulde webadres van de webshop een adres met slash achteraan.
 * Alleen https; http alleen voor localhost (tests en ontwikkeling).
 * @param {*} raw Het ingevulde adres.
 * @returns {string} Het gesaneerde adres, of een lege tekst.
 */
function cleanPublicUrl(raw) {
  let url;
  try { url = new URL(String(raw == null ? '' : raw).trim().slice(0, 200)); } catch { return ''; }
  const local = ['localhost', '127.0.0.1'].includes(url.hostname);
  if (url.protocol !== 'https:' && !(url.protocol === 'http:' && local)) return '';
  if (url.username || url.password) return '';
  const pathName = url.pathname.endsWith('/') ? url.pathname : `${url.pathname}/`;
  return `${url.origin}${pathName}`;
}

/** Betaalmethoden die in de voet van de webshop getoond kunnen worden (sleutel, naam), in vaste volgorde. */
const FOOTER_METHODS = [['ideal', 'iDEAL'], ['creditcard', 'Creditcard'], ['bancontact', 'Bancontact'], ['paypal', 'PayPal'], ['applepay', 'Apple Pay'], ['banktransfer', 'Overboeking'], ['bitcoin', 'Bitcoin']];

/** Standaard in de voet zolang er niets is ingesteld: alles behalve Bitcoin. */
const DEFAULT_FOOTER_METHODS = FOOTER_METHODS.map(([key]) => key).filter((key) => key !== 'bitcoin');

/**
 * Saneert de instelling `shopPayment`. Lege of onbruikbare invoer geeft de standaardwaarden.
 * @param {*} raw De ingevoerde instelling.
 * @returns {{ online: boolean, publicUrl: string, onAccount: string, holdHours: number, accountHoldDays: number, guestCheckout: boolean, footerMethods: string[], paymentReminder: boolean, quoteRequest: boolean, quoteRequestMin: number }} De gesaneerde instelling (footerMethods: sleutels van de betaalmethoden die in de voet staan, niet ingesteld = alles behalve Bitcoin; quoteRequest: knop Offerte aanvragen voor zakelijke klanten, standaard aan; quoteRequestMin: vanaf welk bedrag excl. btw die knop verschijnt, 1 tot 1.000.000 euro, standaard 500; paymentReminder: één herinneringsmail na een uur bij een niet afgeronde online betaling, standaard aan; guestCheckout: bestellen zonder account, standaard aan; werkt alleen als online betalen werkt).
 */
function sanitizePayment(raw) {
  const input = raw && typeof raw === 'object' && !Array.isArray(raw) ? raw : {};
  const hours = Math.floor(Number(input.holdHours));
  // Alleen hele dagen: 0,5 wordt niet stilletjes 0 (dat zou het vrijgeven uitzetten) maar valt terug op de standaard.
  const minimum = input.quoteRequestMin === '' || input.quoteRequestMin == null ? NaN : Number(input.quoteRequestMin);
  const days = input.accountHoldDays === '' || input.accountHoldDays == null ? NaN : Number(input.accountHoldDays);
  return {
    online: input.online === true,
    publicUrl: cleanPublicUrl(input.publicUrl),
    onAccount: ON_ACCOUNT.includes(input.onAccount) ? input.onAccount : 'iedereen',
    holdHours: Number.isFinite(hours) && hours >= 1 && hours <= 168 ? hours : DEFAULT_HOLD_HOURS,
    accountHoldDays: Number.isInteger(days) && days >= 0 && days <= 90 ? days : DEFAULT_ACCOUNT_HOLD_DAYS,
    guestCheckout: input.guestCheckout !== false,
    footerMethods: Array.isArray(input.footerMethods) ? FOOTER_METHODS.map(([key]) => key).filter((key) => input.footerMethods.includes(key)) : DEFAULT_FOOTER_METHODS,
    paymentReminder: input.paymentReminder !== false,
    quoteRequest: input.quoteRequest !== false,
    quoteRequestMin: Number.isFinite(minimum) && minimum >= 1 && minimum <= 1000000 ? Math.round(minimum * 100) / 100 : DEFAULT_QUOTE_REQUEST_MIN,
  };
}

/**
 * Of een tekst de vorm van een Mollie-API-sleutel heeft (test_ of live_ plus tekens).
 * @param {*} value De sleutel.
 * @returns {boolean} true bij een sleutel die Mollie kan accepteren.
 */
const validApiKey = (value) => /^(test|live)_[A-Za-z0-9]{8,}$/.test(String(value || ''));

/**
 * De betaalinstelling van een omgeving, met bepaald of online betalen kan.
 * @param {object} settings De instellingen van de omgeving (settingsFor).
 * @returns {{ online: boolean, wanted: boolean, apiKey: string, publicUrl: string, onAccount: string, holdHours: number, mode: string }} online is alleen waar als het aan staat, de sleutel de vorm test_/live_ heeft en het webadres klopt; wanted is of de beheerder online betalen heeft aangezet (ook als de sleutel of het webadres niet klopt); mode is test of live (naar de sleutel).
 */
function configOf(settings) {
  const config = sanitizePayment(settings.get('shopPayment'));
  const apiKey = String(settings.get('mollieApiKey') || '');
  return { ...config, apiKey, wanted: config.online, online: config.online && validApiKey(apiKey) && Boolean(config.publicUrl), mode: apiKey.startsWith('live_') ? 'live' : 'test' };
}

/**
 * Of een tekst een Mollie-betaling-id is.
 * @param {*} value De tekst.
 * @returns {boolean} true bij een geldig id (tr_…).
 */
const validPaymentId = (value) => /^tr_[A-Za-z0-9]{4,40}$/.test(String(value || ''));

/**
 * Maakt de Mollie-client.
 * @param {{ fetchImpl?: Function }} [options] fetchImpl vervangt de netwerkaanroep (tests).
 * @returns {{ createPayment: Function, getPayment: Function, createRefund: Function, listRefunds: Function, cancelPayment: Function, checkKey: Function }} De functies.
 */
function createMollie({ fetchImpl = fetch } = {}) {
  /**
   * Doet een aanroep naar Mollie en geeft het antwoord als object.
   * @param {string} apiKey De API-sleutel.
   * @param {string} method GET, POST of DELETE.
   * @param {string} apiPath Het pad onder /v2.
   * @param {{ body?: object, idempotencyKey?: string }} [options] De inhoud en de sleutel tegen dubbel aanmaken.
   * @returns {Promise<object>} Het antwoord van Mollie.
   */
  async function call(apiKey, method, apiPath, { body, idempotencyKey } = {}) {
    let response;
    try {
      response = await fetchImpl(`${API}${apiPath}`, {
        method,
        headers: { Authorization: `Bearer ${apiKey}`, Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}), ...(idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : {}) },
        body: body ? JSON.stringify(body) : undefined,
        signal: AbortSignal.timeout(TIMEOUT_MS),
      });
    } catch (error) {
      throw new MollieError(error && error.name === 'TimeoutError' ? 'Mollie antwoordt niet op tijd. Probeer het later opnieuw.' : 'Mollie is niet bereikbaar. Probeer het later opnieuw.', 0, error);
    }
    let payload = null;
    try { payload = await response.json(); } catch { payload = null; }
    if (!response.ok) {
      const detail = payload && (payload.detail || payload.title) ? String(payload.detail || payload.title).slice(0, 200) : `status ${response.status}`;
      throw new MollieError(`Mollie weigert het verzoek: ${detail}`, response.status);
    }
    return payload || {};
  }

  /**
   * Maakt een betaling aan.
   * @param {string} apiKey De API-sleutel.
   * @param {{ amount: number, description: string, redirectUrl: string, webhookUrl: string, metadata: object, idempotencyKey: string }} payment Bedrag in euro, omschrijving, waar de klant na het betalen heen gaat, de webhook, gegevens die Mollie terugstuurt en de sleutel tegen dubbel aanmaken.
   * @returns {Promise<{ id: string, status: string, checkoutUrl: string, mode: string }>} Het id, de status en het adres van de betaalpagina.
   */
  async function createPayment(apiKey, { amount, description, redirectUrl, webhookUrl, metadata, idempotencyKey }) {
    const out = await call(apiKey, 'POST', '/payments', {
      idempotencyKey,
      body: { amount: { currency: 'EUR', value: (Math.round(amount * 100) / 100).toFixed(2) }, description: String(description).slice(0, 255), redirectUrl, webhookUrl, locale: 'nl_NL', metadata },
    });
    const checkoutUrl = out._links && out._links.checkout && out._links.checkout.href;
    if (!validPaymentId(out.id) || !checkoutUrl) throw new MollieError('Mollie gaf geen betaalpagina terug.');
    return { id: out.id, status: String(out.status || 'open'), checkoutUrl: String(checkoutUrl), mode: String(out.mode || '') };
  }

  /**
   * Vraagt een betaling op.
   * @param {string} apiKey De API-sleutel.
   * @param {string} id Het Mollie-betaling-id (tr_…).
   * @returns {Promise<{ id: string, status: string, method: string, paidAt: ?string, amount: number, orderId: string, invoiceId: string, checkoutUrl: string, mode: string, amountRefunded: number, amountChargedBack: number }>} De stand van de betaling, met wat er is terugbetaald en teruggeboekt (chargeback).
   */
  async function getPayment(apiKey, id) {
    if (!validPaymentId(id)) throw new MollieError('Ongeldig betaling-id.', 422);
    const out = await call(apiKey, 'GET', `/payments/${id}`);
    const checkout = out._links && out._links.checkout && out._links.checkout.href;
    return {
      id: String(out.id || id), status: String(out.status || ''), method: String(out.method || ''), paidAt: out.paidAt ? String(out.paidAt) : null,
      amount: out.amount ? Number(out.amount.value) : NaN, orderId: out.metadata && typeof out.metadata === 'object' ? String(out.metadata.orderId || '') : '',
      invoiceId: out.metadata && typeof out.metadata === 'object' ? String(out.metadata.invoiceId || '') : '',
      checkoutUrl: checkout ? String(checkout) : '', mode: String(out.mode || ''),
      amountRefunded: out.amountRefunded ? Number(out.amountRefunded.value) || 0 : 0, amountChargedBack: out.amountChargedBack ? Number(out.amountChargedBack.value) || 0 : 0,
    };
  }

  /**
   * Betaalt (een deel van) een betaling terug (W-05 uit de audit van 1.7.3).
   * @param {string} apiKey De API-sleutel.
   * @param {string} paymentId Het Mollie-betaling-id (tr_…).
   * @param {{ amount: number, description: string, idempotencyKey: string, key?: string }} refund Bedrag in euro, omschrijving voor de klant, de sleutel tegen dubbel terugbetalen en onze eigen sleutel van de terugbetaling (gaat als metadata mee, zodat we hem later bij Mollie terugvinden).
   * @returns {Promise<{ id: string, status: string, amount: number }>} Het id van de terugbetaling (re_…), de status en het bedrag.
   */
  async function createRefund(apiKey, paymentId, { amount, description, idempotencyKey, key = '' }) {
    if (!validPaymentId(paymentId)) throw new MollieError('Ongeldig betaling-id.', 422);
    const out = await call(apiKey, 'POST', `/payments/${paymentId}/refunds`, {
      idempotencyKey,
      body: { amount: { currency: 'EUR', value: (Math.round(amount * 100) / 100).toFixed(2) }, description: String(description).slice(0, 140), ...(key ? { metadata: { key: String(key).slice(0, 100) } } : {}) },
    });
    if (!/^re_[A-Za-z0-9]{4,40}$/.test(String(out.id || ''))) throw new MollieError('Mollie gaf geen terugbetaling terug.');
    return { id: String(out.id), status: String(out.status || ''), amount: out.amount ? Number(out.amount.value) : amount };
  }

  /**
   * De terugbetalingen van een betaling zoals Mollie ze kent (hoogstens 50), om een aangevraagde terugbetaling waarvan het
   * antwoord verloren ging terug te vinden.
   * @param {string} apiKey De API-sleutel.
   * @param {string} paymentId Het Mollie-betaling-id (tr_…).
   * @returns {Promise<{ id: string, status: string, amount: number, key: string }[]>} Per terugbetaling het id, de status, het bedrag en onze sleutel uit de metadata (leeg als die er niet is).
   */
  async function listRefunds(apiKey, paymentId) {
    if (!validPaymentId(paymentId)) throw new MollieError('Ongeldig betaling-id.', 422);
    const out = await call(apiKey, 'GET', `/payments/${paymentId}/refunds?limit=50`);
    const list = out._embedded && Array.isArray(out._embedded.refunds) ? out._embedded.refunds : [];
    return list.filter((entry) => entry && /^re_[A-Za-z0-9]{4,40}$/.test(String(entry.id || ''))).map((entry) => ({
      id: String(entry.id), status: String(entry.status || ''), amount: entry.amount ? Number(entry.amount.value) || 0 : 0,
      key: entry.metadata && typeof entry.metadata === 'object' ? String(entry.metadata.key || '') : '',
    }));
  }

  /**
   * Annuleert een openstaande betaling bij Mollie, zodat de betaalpagina niet meer bruikbaar is. Kan alleen bij betalingen die
   * Mollie annuleerbaar noemt (niet elke betaalmethode); een weigering is dus geen storing.
   * @param {string} apiKey De API-sleutel.
   * @param {string} id Het Mollie-betaling-id (tr_…).
   * @returns {Promise<{ status: string }>} De stand van de betaling na het annuleren.
   */
  async function cancelPayment(apiKey, id) {
    if (!validPaymentId(id)) throw new MollieError('Ongeldig betaling-id.', 422);
    const out = await call(apiKey, 'DELETE', `/payments/${id}`);
    return { status: String(out.status || '') };
  }

  /**
   * Controleert of Mollie de API-sleutel nog accepteert, met een lichte opvraging (de actieve betaalmethodes). Voor de
   * bewaking (platform/monitoring-checks.js); er wordt niets aangemaakt.
   * @param {string} apiKey De API-sleutel.
   * @returns {Promise<{ methods: number }>} Het aantal actieve betaalmethodes.
   * @throws {MollieError} Met status 401 als Mollie de sleutel weigert, 0 als Mollie niet bereikbaar is.
   */
  async function checkKey(apiKey) {
    const out = await call(apiKey, 'GET', '/methods');
    const methods = out._embedded && Array.isArray(out._embedded.methods) ? out._embedded.methods.length : Number(out.count) || 0;
    return { methods };
  }

  return { createPayment, getPayment, createRefund, listRefunds, cancelPayment, checkKey };
}

module.exports = { FOOTER_METHODS, DEFAULT_QUOTE_REQUEST_MIN, createMollie, MollieError, sanitizePayment, configOf, validPaymentId, cleanPublicUrl, ON_ACCOUNT, DEFAULT_HOLD_HOURS, DEFAULT_ACCOUNT_HOLD_DAYS };
