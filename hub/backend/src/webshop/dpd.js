// Koppeling met DPD Nederland (Shipper Webservice, REST/JSON) voor verzendlabels in de orderpick-app: inloggen (token 24 uur),
// een zending aanmaken en het label (PDF, A6) met de volgcode terugkrijgen. De instelling `dpd` (Delis ID, depot, afzender,
// testmodus) en het wachtwoord (geheim `dpdPassword`) staan in Beheer > Koppelingen; het wachtwoord gaat nooit naar de browser.
// Past in de haak van shipping-labels.js: `{ configured(tenantId), create(tenantId, { order, shipment }) }`.
// @ts-check

/** Basisadressen van de Shipper Webservice: live en de testomgeving (labels uit de test zijn niet geldig). */
const HOSTS = { live: 'https://wsshipper.dpd.nl', test: 'https://wsshippertest.dpd.nl' };
/** Paden onder de basisadressen. */
const LOGIN_PATH = '/rest/services/LoginService/V2_1/getAuth';
const STORE_PATH = '/rest/services/ShipmentService/V3_5/storeOrders';
/** Hoe lang we op DPD wachten (milliseconden). */
const TIMEOUT_MS = 20000;
/** Zo lang bewaren we een token als DPD geen bruikbare verloopdatum geeft (DPD: 24 uur geldig). */
const DEFAULT_TOKEN_MS = 23 * 60 * 60 * 1000;
/** Een token wordt vernieuwd als het over minder dan zoveel milliseconden verloopt. */
const TOKEN_MARGIN_MS = 5 * 60 * 1000;
/** Zwaarste pakket dat DPD aanneemt, in decagram (31,5 kg). */
const MAX_WEIGHT_DECAGRAM = 3150;
/** Gewicht in gram als de bestelling er geen heeft. */
const FALLBACK_WEIGHT_GRAMS = 1000;

/**
 * Een fout van DPD of bij het bereiken van DPD. De melding is leesbaar voor de picker en bevat nooit het wachtwoord of het token.
 */
class DpdError extends Error {
  /**
   * Maakt de fout.
   * @param {string} message De melding.
   * @param {number} [status] De HTTP-status van DPD (0 als DPD niet bereikbaar was).
   * @param {Error} [cause] De onderliggende fout (alleen voor het log en de debugmodus).
   */
  constructor(message, status = 0, cause = undefined) {
    super(message, cause ? { cause } : undefined);
    this.name = 'DpdError';
    this.status = status;
    /** Laat shipping-labels.js deze melding aan de picker tonen in plaats van de algemene. */
    this.readable = true;
  }
}

/**
 * Kort een tekst in tot hoogstens `max` tekens (zonder losse witruimte).
 * @param {*} value De tekst.
 * @param {number} max Maximale lengte.
 * @returns {string} De ingekorte tekst.
 */
function clean(value, max) {
  return String(value == null ? '' : value).replace(/[\u0000-\u001f\u007f]/g, ' ').replace(/\s+/g, ' ').trim().slice(0, max);
}

/**
 * Saneert de instelling `dpd`. Lege of onbruikbare invoer geeft de standaardwaarden (uit, testmodus aan).
 * @param {*} raw De ingevoerde instelling.
 * @returns {{ enabled: boolean, test: boolean, delisId: string, depot: string, sender: { name: string, street: string, postcode: string, city: string, phone: string, email: string } }} De gesaneerde instelling (depot = 4 cijfers; testmodus gebruikt de testomgeving van DPD).
 */
function sanitizeDpd(raw) {
  const input = raw && typeof raw === 'object' && !Array.isArray(raw) ? raw : {};
  const sender = input.sender && typeof input.sender === 'object' && !Array.isArray(input.sender) ? input.sender : {};
  const depot = clean(input.depot, 10).replace(/\s/g, '');
  return {
    enabled: input.enabled === true,
    test: input.test !== false,
    delisId: clean(input.delisId, 10).replace(/\s/g, ''),
    depot: /^[0-9]{4}$/.test(depot) ? depot : '',
    sender: {
      name: clean(sender.name, 35), street: clean(sender.street, 60), postcode: clean(sender.postcode, 9).replace(/[\s-]/g, '').toUpperCase(),
      city: clean(sender.city, 35), phone: clean(sender.phone, 30), email: clean(sender.email, 50),
    },
  };
}

/**
 * Wat er in de instelling nog ontbreekt voordat er labels gemaakt kunnen worden.
 * @param {ReturnType<typeof sanitizeDpd>} config De gesaneerde instelling.
 * @param {string} password Het wachtwoord.
 * @returns {string[]} De namen van de ontbrekende velden (leeg = klaar).
 */
function missingFields(config, password) {
  const missing = [];
  if (!config.delisId) missing.push('Delis ID');
  if (!password) missing.push('wachtwoord');
  if (!config.depot) missing.push('depot');
  if (!config.sender.name) missing.push('naam afzender');
  if (!config.sender.street) missing.push('straat afzender');
  if (!config.sender.postcode) missing.push('postcode afzender');
  if (!config.sender.city) missing.push('plaats afzender');
  if (!config.sender.email) missing.push('e-mailadres afzender');
  return missing;
}

/**
 * Splitst "Hoofdstraat 12 A" in straat en huisnummer; zonder herkenbaar huisnummer blijft alles de straat.
 * @param {string} line De adresregel.
 * @returns {{ street: string, houseNo: string }} Straat (hoogstens 35 tekens) en huisnummer (hoogstens 8).
 */
function splitStreet(line) {
  const text = clean(line, 120);
  const match = /^(.*?\S)[\s,]+([0-9]+[A-Za-z0-9\-/ ]{0,7})$/.exec(text);
  if (match && match[1]) return { street: match[1].slice(0, 35), houseNo: match[2].trim() };
  return { street: text.slice(0, 35), houseNo: '' };
}

/**
 * Het gewicht van één zending in decagram (DPD: 300 = 3 kg): het besteld gewicht naar verhouding van wat er in de zending zit.
 * @param {{ shipping?: { weightGrams?: number }|null, lines?: { qty: number }[] }} order De bestelling.
 * @param {{ lines?: { index: number, qty: number }[] }} shipment De zending.
 * @returns {number} Decagram, minimaal 1 (kan boven het maximum uitkomen; de aanroeper controleert dat).
 */
function parcelWeightOf(order, shipment) {
  const total = order.shipping && Number(order.shipping.weightGrams) > 0 ? Number(order.shipping.weightGrams) : FALLBACK_WEIGHT_GRAMS;
  const lines = Array.isArray(order.lines) ? order.lines : [];
  const ordered = lines.reduce((sum, line) => sum + (Number(line.qty) || 0), 0);
  const sent = (Array.isArray(shipment.lines) ? shipment.lines : []).reduce((sum, entry) => sum + (Number(entry.qty) || 0), 0);
  const share = ordered > 0 && sent > 0 ? Math.min(1, sent / ordered) : 1;
  return Math.max(1, Math.round((total * share) / 10));
}

/**
 * Maakt het storeOrders-verzoek voor één zending.
 * @param {{ delisId: string, token: string }} auth Delis ID en token.
 * @param {ReturnType<typeof sanitizeDpd>} config De instelling.
 * @param {object} order De bestelling (customer, address, customerGroup, number, shipping, lines).
 * @param {object} shipment De zending.
 * @returns {object} De JSON-inhoud voor DPD.
 * @throws {DpdError} Bij een onbruikbaar afleveradres of een te zwaar pakket.
 */
function buildShipmentRequest(auth, config, order, shipment) {
  const address = order.address || {};
  const customer = order.customer || {};
  const country = clean(address.country || 'NL', 2).toUpperCase();
  const recipientStreet = splitStreet(address.street);
  const zipCode = clean(address.postcode, 9).replace(/[\s-]/g, '').toUpperCase();
  if (!recipientStreet.street || !zipCode || !clean(address.city, 35)) throw new DpdError('Het afleveradres van deze bestelling is niet volledig: er kan geen label worden gemaakt.');
  const email = clean(customer.email, 50);
  if (!email) throw new DpdError('Er is geen e-mailadres van de klant: DPD vraagt er een voor het label.');
  const weight = parcelWeightOf(order, shipment);
  if (weight > MAX_WEIGHT_DECAGRAM) throw new DpdError('Deze zending is zwaarder dan 31,5 kg en past niet in één DPD-pakket. Splits de zending of kies pallet.');
  const company = clean(customer.company, 35);
  const name = clean(customer.name, 35);
  const senderStreet = splitStreet(config.sender.street);
  const reference = clean(order.number, 35);
  return {
    authentication: { delisId: auth.delisId, authToken: auth.token, messageLanguage: 'nl_NL' },
    storeOrders: {
      printOptions: { printerLanguage: 'PDF', paperFormat: 'A6' },
      order: [{
        generalShipmentData: {
          sendingDepot: config.depot,
          product: order.customerGroup === 'zakelijk' ? 'B2B' : 'B2C',
          sender: {
            name1: config.sender.name, street: senderStreet.street, ...(senderStreet.houseNo ? { houseNo: senderStreet.houseNo } : {}), country: 'NL',
            zipCode: config.sender.postcode, city: config.sender.city, ...(config.sender.phone ? { phone: config.sender.phone } : {}), email: config.sender.email,
          },
          recipient: {
            name1: company || name || 'Klant', ...(company && name ? { name2: name } : {}), street: recipientStreet.street, ...(recipientStreet.houseNo ? { houseNo: recipientStreet.houseNo } : {}),
            country, zipCode, city: clean(address.city, 35), ...(name ? { contact: name } : {}), ...(clean(customer.phone, 30) ? { phone: clean(customer.phone, 30) } : {}), email,
          },
        },
        parcels: [{ ...(reference ? { customerReferenceNumber1: reference } : {}), weight }],
        productAndServiceData: { orderType: 'consignment' },
      }],
    },
  };
}

/**
 * Een leesbare tekst uit de fouten van DPD (zonder te veel details).
 * @param {*} faults De lijst `faults` of een enkele fout uit het antwoord.
 * @returns {string} De melding, of een lege tekst.
 */
function faultText(faults) {
  const list = Array.isArray(faults) ? faults : (faults ? [faults] : []);
  return list.map((fault) => (typeof fault === 'string' ? fault : clean(fault && (fault.message || fault.detail || fault.faultCode || fault.code), 160))).filter(Boolean).slice(0, 3).join('; ').slice(0, 300);
}

/**
 * Maakt de DPD-koppeling.
 * @param {{ fetchImpl?: Function, settingsFor: (tenantId: string) => { get: (key: string) => any }, now?: () => number }} options fetchImpl vervangt de netwerkaanroep (tests); settingsFor geeft de instellingen van een omgeving.
 * @returns {{ configured: Function, create: Function, check: Function, view: Function, forgetToken: Function }} De functies.
 */
function createDpd({ fetchImpl = fetch, settingsFor, now = Date.now }) {
  /** Tokens per omgeving en testmodus, in het geheugen (nooit in de database of het log). */
  const tokens = new Map();

  /**
   * De instelling van een omgeving met het wachtwoord erbij.
   * @param {string} tenantId Id van de omgeving.
   * @returns {{ config: ReturnType<typeof sanitizeDpd>, password: string }} De instelling en het wachtwoord.
   */
  function configOf(tenantId) {
    const settings = settingsFor(tenantId);
    return { config: sanitizeDpd(settings.get('dpd')), password: String(settings.get('dpdPassword') || '') };
  }

  /**
   * Doet een POST naar DPD en geeft status en JSON terug.
   * @param {string} url Het adres.
   * @param {object} body De JSON-inhoud.
   * @returns {Promise<{ status: number, payload: any }>} Het antwoord.
   * @throws {DpdError} Als DPD niet bereikbaar is.
   */
  async function post(url, body) {
    let response;
    try {
      response = await fetchImpl(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(body), signal: AbortSignal.timeout(TIMEOUT_MS) });
    } catch (error) {
      throw new DpdError(error && error.name === 'TimeoutError' ? 'DPD antwoordt niet op tijd. Probeer het zo opnieuw.' : 'DPD is niet bereikbaar. Probeer het zo opnieuw.', 0, error);
    }
    let payload = null;
    try { payload = await response.json(); } catch { payload = null; }
    return { status: response.status, payload };
  }

  /**
   * Of een antwoord van DPD zegt dat het inloggen mislukt of het token niet (meer) geldig is.
   * @param {number} status De HTTP-status.
   * @param {any} payload Het antwoord.
   * @returns {boolean} true bij een afgewezen login of token.
   */
  const authRejected = (status, payload) => status === 401 || status === 403 || JSON.stringify(payload || {}).includes('DELICOM_ERR_AUTHENTICATION');

  /**
   * Logt in bij DPD (of geeft het bewaarde token terug).
   * @param {ReturnType<typeof sanitizeDpd>} config De instelling.
   * @param {string} password Het wachtwoord.
   * @param {{ force?: boolean }} [options] force = altijd opnieuw inloggen.
   * @returns {Promise<{ token: string, depot: string }>} Het token en het depot van het account.
   * @throws {DpdError} Bij een afgewezen login of een fout van DPD.
   */
  async function login(config, password, { force = false } = {}) {
    const key = `${config.test ? 'test' : 'live'}:${config.delisId}`;
    const cached = tokens.get(key);
    if (!force && cached && cached.password === password && cached.expires - TOKEN_MARGIN_MS > now()) return { token: cached.token, depot: cached.depot };
    const { status, payload } = await post(`${config.test ? HOSTS.test : HOSTS.live}${LOGIN_PATH}`, { delisId: config.delisId, password, messageLanguage: 'nl_NL' });
    if (authRejected(status, payload)) throw new DpdError('DPD weigert het inloggen. Controleer het Delis ID en het wachtwoord (de testomgeving heeft eigen inloggegevens).', 401);
    const result = payload && payload.getAuthResponse && payload.getAuthResponse.return;
    if (status < 200 || status >= 300 || !result || !result.authToken) throw new DpdError('DPD gaf geen bruikbaar antwoord bij het inloggen. Probeer het later opnieuw.', status);
    const parsed = Date.parse(String(result.authTokenExpires || ''));
    const expires = Number.isFinite(parsed) && parsed > now() ? parsed : now() + DEFAULT_TOKEN_MS;
    tokens.set(key, { token: String(result.authToken), depot: clean(result.depot, 10), expires, password });
    return { token: String(result.authToken), depot: clean(result.depot, 10) };
  }

  /**
   * Of er voor deze omgeving labels gemaakt kunnen worden (aan, en alles ingevuld).
   * @param {string} tenantId Id van de omgeving.
   * @returns {boolean} true als de koppeling klaar is voor gebruik.
   */
  function configured(tenantId) {
    const { config, password } = configOf(tenantId);
    return config.enabled && missingFields(config, password).length === 0;
  }

  /**
   * Maakt het label van een zending bij DPD.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ order: object, shipment: object }} input De bestelling en de zending.
   * @returns {Promise<{ pdf: Buffer, trackingCode: string }>} Het label (PDF, A6) en de volgcode (14 cijfers).
   * @throws {DpdError} Met een leesbare melding als DPD de zending weigert of niet bereikbaar is.
   */
  async function create(tenantId, { order, shipment }) {
    const { config, password } = configOf(tenantId);
    if (!config.enabled || missingFields(config, password).length) throw new DpdError('De DPD-koppeling is nog niet ingesteld.');
    const url = `${config.test ? HOSTS.test : HOSTS.live}${STORE_PATH}`;
    let answer = null;
    for (let attempt = 0; attempt < 2; attempt += 1) {
      const auth = await login(config, password, { force: attempt > 0 });
      answer = await post(url, buildShipmentRequest({ delisId: config.delisId, token: auth.token }, config, order, shipment));
      // Een verlopen of ingetrokken token: één keer opnieuw inloggen.
      if (!authRejected(answer.status, answer.payload)) break;
      if (attempt === 1) throw new DpdError('DPD weigert het inloggen. Controleer het Delis ID en het wachtwoord.', 401);
    }
    const { status, payload } = /** @type {{ status: number, payload: any }} */ (answer);
    const result = payload && payload.orderResult;
    const responses = result && Array.isArray(result.shipmentResponses) ? result.shipmentResponses : [];
    const faults = faultText(responses.flatMap((entry) => (Array.isArray(entry && entry.faults) ? entry.faults : [])));
    const detail = faults || (result && Array.isArray(result.messages) ? faultText(result.messages) : '') || faultText(payload && payload.status && payload.status.type !== 'OK' ? payload.status.message : '');
    const trackingCode = clean(responses[0] && responses[0].parcelInformation && responses[0].parcelInformation[0] && responses[0].parcelInformation[0].parcelLabelNumber, 40);
    const base64 = result && typeof result.parcellabelsPDF === 'string' ? result.parcellabelsPDF : '';
    if (status < 200 || status >= 300 || faults || !base64 || !trackingCode) {
      throw new DpdError(`DPD heeft de zending niet geaccepteerd${detail ? `: ${detail}` : '. Controleer het afleveradres'}.`, status);
    }
    const pdf = Buffer.from(base64, 'base64');
    if (!pdf.length || pdf.subarray(0, 4).toString('latin1') !== '%PDF') throw new DpdError('DPD gaf geen geldig label terug.', status);
    return { pdf, trackingCode };
  }

  /**
   * Controleert de ingestelde gegevens door in te loggen (ook het token wordt daarbij ververst).
   * @param {string} tenantId Id van de omgeving.
   * @returns {Promise<{ ok: true, depot: string, test: boolean }>} De uitkomst: het depot van het account bij DPD.
   * @throws {DpdError} Met een leesbare melding als er iets ontbreekt of DPD het weigert.
   */
  async function check(tenantId) {
    const { config, password } = configOf(tenantId);
    const missing = missingFields({ ...config, depot: config.depot || '0000', sender: { ...config.sender, name: 'x', street: 'x', postcode: 'x', city: 'x', email: 'x' } }, password);
    if (missing.length) throw new DpdError(`Vul eerst in: ${missing.join(', ')}.`);
    const auth = await login(config, password, { force: true });
    return { ok: true, depot: auth.depot, test: config.test };
  }

  /**
   * De instelling zoals Beheer hem toont (zonder het wachtwoord).
   * @param {string} tenantId Id van de omgeving.
   * @returns {object} De instelling, of het wachtwoord is ingesteld, en wat er nog ontbreekt.
   */
  function view(tenantId) {
    const { config, password } = configOf(tenantId);
    return { ...config, passwordSet: Boolean(password), missing: missingFields(config, password), ready: config.enabled && missingFields(config, password).length === 0 };
  }

  /** Vergeet de bewaarde tokens (na een wijziging van de gegevens). */
  function forgetToken() { tokens.clear(); }

  return { configured, create, check, view, forgetToken };
}

module.exports = { createDpd, sanitizeDpd, missingFields, splitStreet, parcelWeightOf, buildShipmentRequest, DpdError, HOSTS };
