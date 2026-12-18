// Bestellen in de webshop via de webshop-API van de nieuwe stack (ADR 0046, 0060): dezelfde functies als de bestelopslag
// (web-orders.js: priceCart, place, getForUser, listForUser, ...), het online betalen (web-payments.js: optionsFor, start,
// sync) en de toegang van gasten (guest-orders.js), maar prijzen, voorraad, bestellingen en betalingen komen uit de API.
// Verzendkosten rekent de shop zelf (shipping.js, via de oude bestelopslag); de API controleert methode en bedrag. Met
// verzendklassen (Melding: TAK-0080, ADR 0152) rekent de API de kosten voor Nederland: de shop toont ze en de API rekent ze bij het plaatsen.
// Een bestelling uit de API wordt omgezet naar de vorm die de bestelpagina's kennen (bedragen in euro's).

// @ts-check
const crypto = require('crypto');
const { parseCookies } = require('../beveiliging/auth');
const { ShopApiError } = require('./shop-api');
const { fillMsOf } = require('./form-fill');
const { readGrants } = require('./guest-orders');
const Shipping = require('./shipping');
const { sanitizeCheckout, deliverySameOf, dropshippingOf, totalsOf, STATUSES, stockQtyOf } = require('./web-orders');
const { rulesFromApi } = require('./api-storefront-data');
const DeliveryRules = require('./delivery-rules');

/** Naam van de cookie met de gasttokens van bestellingen in de API (eigen naam: de tokens hebben een andere vorm dan de oude). */
const GUEST_COOKIE = 'aquatech_shopgast';
/** Hoeveel bestellingen één browser onthoudt (de oudste valt eruit). */
const MAX_REMEMBERED = 5;
/** Hoe lang (s) de browser een token onthoudt (gelijk aan de oude gastlinks). */
const COOKIE_MAX_AGE = 180 * 24 * 60 * 60;
/** Een gasttoken: nieuw uit de API (gst_ + 40 tekens) of van een overgenomen oude bestelling (43 tekens base64url). */
const TOKEN_PATTERN = /^(gst_[A-Za-z0-9]{40}|[A-Za-z0-9_-]{43})$/;
/** Een bestellings-id (uuid). */
const ORDER_ID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
/** Een klant-id (uuid). */
const UUID = ORDER_ID_PATTERN;
/** De sleutel van één afrekenpoging uit het formulier (een uuid, zie storefront-order-pages.js). */
const ORDER_KEY = ORDER_ID_PATTERN;
/** Geen voorraadbeheer: het aantal dat de shop als "genoeg" ziet. */
const UNLIMITED = 9999;
/** Meldingen bij een weigering van de API, per foutcode, in de woorden van de oude shop. */
const REFUSALS = {
  customer_not_found: 'Je account kon niet worden gevonden. Log opnieuw in en probeer het nog eens.',
  guest_online_only: 'Een bestelling als gast betaal je direct online.',
  payment_unavailable: 'Online betalen is nu niet mogelijk. Kies een andere betaalwijze of probeer het later opnieuw.',
  pickup_is_free: 'Afhalen is gratis; vernieuw de pagina en probeer het opnieuw.',
  guest_limit: 'Je hebt het afgelopen uur al veel bestellingen geplaatst. Probeer het later opnieuw of neem contact met ons op.',
  guest_open_orders: 'Je hebt nog bestellingen openstaan die niet betaald zijn. Reken die eerst af (via de bestelpagina of de link in je mail) of probeer het later opnieuw.',
  idempotency_conflict: 'Deze bestelling is al geplaatst met andere gegevens. Vernieuw de pagina en probeer het opnieuw.',
  vat_invalid: 'Het btw-nummer van je account is volgens VIES (de btw-database van de EU) op dit moment niet geldig, dus de btw kan niet worden verlegd. Neem contact met ons op.',
  vat_unverified: 'VIES (de btw-database van de EU) is nu niet bereikbaar, dus de btw kan niet worden verlegd. Probeer het later opnieuw of neem contact met ons op.',
  vat_shift_not_allowed: 'De btw kan voor deze bestelling niet worden verlegd. Vernieuw de pagina en controleer het land en de verzendmethode.',
  vat_shift_guest: 'Btw verleggen kan alleen met een zakelijk account.',
  shipping_method_not_allowed: 'Deze bezorgmethode kan niet voor (het aantal van) een artikel in je winkelwagen. Kies een andere methode.',
  dropshipping_needs_account: 'Dropshipping kan alleen met een account. Log in en probeer het opnieuw.',
  dropshipping_no_pickup: 'Dropshipping kan alleen met bezorgen; kies een andere verzendmethode of schakel dropshipping uit.',
  shipping_class_blocked: 'Bezorgen kan niet voor een of meer artikelen in je winkelwagen (alleen afhalen, of niet naar de Waddeneilanden). Kies Afhalen of pas je winkelwagen aan.',
};
/** Het enige land waar de verzendklassen gelden (TAK-0080); elders blijven de verzendkosten van de shop. */
const CLASS_COUNTRY = 'NL';

/**
 * Zet centen om naar euro's (twee decimalen).
 * @param {*} cents Het bedrag in centen.
 * @returns {number} Het bedrag in euro's.
 */
const euros = (cents) => Math.round(Number(cents) || 0) / 100;
/**
 * Zet euro's om naar hele centen.
 * @param {*} amount Het bedrag in euro's.
 * @returns {number} Het bedrag in centen.
 */
const cents = (amount) => Math.round((Number(amount) || 0) * 100);
/**
 * Rondt af op centen.
 * @param {number} amount Het bedrag in euro's.
 * @returns {number} Het afgeronde bedrag.
 */
const round2 = (amount) => Math.round(amount * 100) / 100;

/**
 * De verzendklasse van de winkelwagen uit de API (`shipping_class`, TAK-0080) in euro's, of null als de API geen (actieve) klasse gaf.
 * @param {*} raw Het blok `shipping_class` uit `POST shop/prices`.
 * @returns {?{ name: string, totalExcl: number, freeFrom: ?number, free: boolean, remaining: ?number, deliveryPossible: boolean, blockedReason: string, blockedArticles: string[] }} De klasse.
 */
function shippingClassFromApi(raw) {
  if (!raw || typeof raw !== 'object' || !raw.active) return null;
  return {
    name: String(raw.class && raw.class.name || ''),
    totalExcl: euros(raw.total_excl_cents),
    freeFrom: raw.free_from_cents === null || raw.free_from_cents === undefined ? null : euros(raw.free_from_cents),
    free: Boolean(raw.free),
    remaining: raw.remaining_cents === null || raw.remaining_cents === undefined ? null : euros(raw.remaining_cents),
    deliveryPossible: raw.delivery_possible !== false,
    blockedReason: String(raw.blocked_reason || ''),
    blockedArticles: Array.isArray(raw.blocked_articles) ? raw.blocked_articles.map(String) : [],
  };
}

/**
 * De reden bij een bezorgmethode die door de verzendklassen niet kan (alleen afhalen, of niet naar de Waddeneilanden).
 * @param {{ blockedReason: string, blockedArticles: string[] }} shippingClass De klasse van de winkelwagen.
 * @returns {string} De melding voor de klant.
 */
function classBlockedReason(shippingClass) {
  const names = shippingClass.blockedArticles.slice(0, 3).join(', ');
  if (shippingClass.blockedReason === 'eiland') return names ? `Bezorgen naar de Waddeneilanden kan niet voor ${names}. Kies Afhalen.` : 'Bezorgen naar de Waddeneilanden kan niet voor deze winkelwagen. Kies Afhalen.';
  return names ? `${names} kun je alleen afhalen.` : 'Deze winkelwagen kun je alleen afhalen.';
}

/**
 * Zet de verzendklasse van de winkelwagen (TAK-0080) over de bezorgopties van de shop: in Nederland kost elke beschikbare
 * bezorgmethode wat de klasse zegt (de zwaarste klasse één keer, met de drempel voor gratis en de toeslag Waddeneilanden),
 * en kan bezorgen niet als de klassen dat uitsluiten. Afhalen blijft zoals het is. Zonder klasse blijven de opties gelijk.
 * De drempel vergelijkt de API zonder btw; de shop toont hem op dezelfde basis als het totaal van de winkelwagen.
 * @param {{ options: object[] }} quote De verzendopties van de shop (shippingQuote).
 * @param {{ shippingClass?: ?object, totals: { total: number, byRate?: { excl: number }[] } }} cart De geprijsde winkelwagen.
 * @param {string} country Het land van aflevering.
 * @returns {object} De verzendopties, met de klasse verwerkt.
 */
function withShippingClass(quote, cart, country) {
  const shippingClass = cart && cart.shippingClass;
  if (!shippingClass || country !== CLASS_COUNTRY) return quote;
  const goodsExcl = (cart.totals.byRate || []).reduce((sum, row) => sum + (Number(row.excl) || 0), 0);
  // Van een bedrag zonder btw naar de basis van het winkelwagentotaal (incl. btw, ook bij een zakelijke klant).
  const ratio = goodsExcl > 0 && cart.totals.total > 0 ? cart.totals.total / goodsExcl : 1 + Shipping.SHIPPING_VAT_RATE / 100;
  const price = round2(shippingClass.totalExcl * (1 + Shipping.SHIPPING_VAT_RATE / 100));
  const freeFrom = shippingClass.free && shippingClass.freeFrom !== null ? round2(shippingClass.freeFrom * ratio)
    : shippingClass.remaining !== null ? round2(cart.totals.total + shippingClass.remaining * ratio) : 0;
  const options = quote.options.map((option) => {
    if (option.method === 'ophalen' || !option.available) return option;
    if (!shippingClass.deliveryPossible) return { ...option, available: false, reason: classBlockedReason(shippingClass) };
    return { ...option, price, free: price === 0, freeFrom, shippingClass: shippingClass.name };
  });
  return { ...quote, options };
}

/**
 * Het land en de postcode van de aflevering uit het afrekenformulier, voor de verzendklassen (toeslag Waddeneilanden).
 * @param {object} input Het formulier (country, postcode of deliveryPostcode bij een afwijkend afleveradres).
 * @returns {{ country: string, postcode: string }} Land (twee letters) en postcode.
 */
function destinationOf(input) {
  const country = String(input && input.country || 'NL').toUpperCase();
  const postcode = String((deliverySameOf(input || {}) ? input && input.postcode : input && input.deliveryPostcode) || '').trim().slice(0, 10);
  return { country, postcode };
}

/**
 * Zet een geprijsde regel uit de API om naar een regel zoals priceCart in web-orders.js hem geeft.
 * @param {object} line Een regel uit `POST shop/prices`.
 * @param {boolean} business Of de prijzen voor een zakelijke klant zijn (dan ook lineExcl).
 * @returns {object} De regel.
 */
function lineFromApi(line, business) {
  const available = line.available === null || line.available === undefined ? UNLIMITED : Number(line.available);
  const wholesale = line.wholesale || null;
  return {
    itemId: line.article_id, code: line.code, baseCode: line.base_code || line.code, name: line.name, unit: line.unit, qty: Number(line.qty),
    available, unitExcl: euros(line.unit_excl_cents), vatRate: Number(line.vat_rate), unitIncl: euros(line.unit_incl_cents),
    lineTotal: euros(line.line_incl_cents), enough: Boolean(line.enough), weightGrams: Number(line.weight_grams) || 0, unitContent: null,
    ...(business ? { lineExcl: euros(line.line_excl_cents) } : {}),
    promo: line.promo ? { percent: Number(line.promo.percent), regularUnitIncl: euros(line.promo.regular_unit_incl_cents) } : null,
    ...(line.packaging ? { stockPer: Number(line.packaging.factor), itemName: line.name, packaging: { code: line.packaging.code, name: line.packaging.name, factor: Number(line.packaging.factor) } } : {}),
    ...(wholesale ? { listExcl: euros(line.list_excl_cents), discountPct: (Number(line.discount_bp) || 0) / 100, discountSource: line.discount_source || '', packSize: Number(wholesale.pack_size) || 1, minimum: Number(wholesale.minimum) || 0, packProblem: wholesale.problem || null } : {}),
  };
}

/**
 * Een adres uit de API als het adres van een oude bestelling (straat met huisnummer).
 * @param {?object} address Het adres uit de API.
 * @returns {{ street: string, postcode: string, city: string, country: string }} Het adres.
 */
const addressFromApi = (address) => ({
  street: [address && address.street, address && address.house_number].filter(Boolean).join(' '),
  postcode: String(address && address.postcode || ''), city: String(address && address.city || ''), country: String(address && address.country || ''),
});

/**
 * Splitst de straat uit het afrekenformulier (straat met huisnummer) in straat en huisnummer voor de API.
 * @param {string} street De straat met huisnummer en eventuele toevoeging.
 * @returns {{ street: string, house_number: string }} Straat en huisnummer (met toevoeging).
 */
function splitStreet(street) {
  const text = String(street || '').trim();
  const match = /^(.*?\S)\s+(\d+\s*[A-Za-z0-9\-/ ]{0,10})$/.exec(text);
  return match ? { street: match[1].trim(), house_number: match[2].replace(/\s+/g, ' ').trim() } : { street: text, house_number: '' };
}

/**
 * De levertijd van een bestelling uit de API in de vorm van `data.shipping.eta` (delivery-times.js).
 * @param {?{ text?: string, min?: ?number, max?: ?number, day_type?: ?string }} eta De momentopname uit de API, of null.
 * @returns {?{ text: string, min: ?number, max: ?number, dayType: ?string, indicative: boolean }} De levertijd, of null.
 */
function etaFromApi(eta) {
  if (!eta || typeof eta !== 'object') return null;
  return { text: String(eta.text || ''), min: eta.min ?? null, max: eta.max ?? null, dayType: eta.day_type || null, indicative: true };
}

/**
 * De leverstatus van een bestelling uit de API (`fulfilment`: regels met backorder en verwachte datum, en de zendingen).
 * @param {?object} fulfilment Het blok uit de API, of niets.
 * @returns {?{ hasBackorder: boolean, lines: object[], shipments: object[] }} De leverstatus, of null zonder blok.
 */
function fulfilmentFromApi(fulfilment) {
  if (!fulfilment || typeof fulfilment !== 'object') return null;
  return {
    hasBackorder: Boolean(fulfilment.has_backorder),
    lines: (fulfilment.lines || []).map((line) => ({
      code: String(line.code || ''), name: String(line.name || ''), unit: String(line.unit || ''), ordered: Number(line.ordered) || 0,
      delivered: Number(line.delivered) || 0, backorder: Number(line.backorder) || 0, status: String(line.status || ''), expectedOn: line.expected_on || null,
    })),
    shipments: (fulfilment.shipments || []).map((shipment) => ({ number: shipment.number, carrier: String(shipment.carrier || ''), trackingCode: String(shipment.tracking_code || ''), shippedAt: shipment.shipped_at || null })),
  };
}

/**
 * Een open backorderregel uit de API (`ListMyBackordersController`) voor het overzicht in Mijn bestellingen.
 * @param {object} row De regel.
 * @returns {{ orderId: string, orderNumber: string, orderedAt: ?string, code: string, name: string, unit: string, backorder: number, status: string, expectedOn: ?string }} De regel.
 */
const backorderFromApi = (row) => ({
  orderId: row.order_id, orderNumber: row.order_number, orderedAt: row.ordered_at || null, code: String(row.code || ''), name: String(row.name || ''),
  unit: String(row.unit || ''), backorder: Number(row.backorder) || 0, status: String(row.status || ''), expectedOn: row.expected_on || null,
});

/**
 * Zet een bestelling uit de API om naar de vorm van de bestelpagina's (storefront-order-pages.js).
 * @param {object} order De bestelling (`OrderData::full`).
 * @param {{ shippingLabel?: string }} [extra] Het label van de verzendmethode.
 * @returns {object} De bestelling.
 */
function orderFromApi(order, { shippingLabel = '' } = {}) {
  const business = order.customer_group === 'zakelijk';
  const lines = (order.lines || []).map((line) => ({
    itemId: line.article_id, code: line.code, name: line.name, unit: line.unit, qty: Number(line.qty), vatRate: Number(line.vat_rate),
    unitExcl: euros(line.unit_excl_cents), unitIncl: euros(line.unit_incl_cents), lineTotal: euros(line.line_incl_cents),
    ...(business ? { lineExcl: euros(line.line_excl_cents) } : {}),
  }));
  const shippingExcl = euros(order.shipping_excl_cents);
  const shippingVat = euros(order.shipping_vat_cents);
  const shifted = Boolean(order.vat_shifted);
  const shippingLines = shippingExcl > 0 ? [{ vatRate: shifted ? 0 : Shipping.SHIPPING_VAT_RATE, lineTotal: Math.round((shippingExcl + shippingVat) * 100) / 100, ...(business ? { lineExcl: shippingExcl } : {}) }] : [];
  const totals = { ...totalsOf([...lines, ...shippingLines]), total: euros(order.total_incl_cents) };
  const pickup = order.shipping_method === 'ophalen';
  const address = pickup ? { street: '', postcode: '', city: '', country: '' } : addressFromApi(order.address);
  const billing = order.billing_address ? addressFromApi(order.billing_address) : null;
  const online = order.payment_method === 'online';
  return {
    id: order.id, number: order.number, userId: order.customer_id || null, status: order.status, statusLabel: STATUSES[order.status] || order.status,
    customerName: order.name, email: order.email, total: euros(order.total_incl_cents), createdAt: order.created_at, updatedAt: order.created_at,
    lines, customer: { name: order.name, company: String(order.address && order.address.company || ''), email: order.email, phone: order.phone || '' },
    address, billingAddress: pickup ? null : billing || address, deliverySame: pickup || !billing || JSON.stringify(billing) === JSON.stringify(address),
    note: order.note || '', totals, history: [], shipping: { method: order.shipping_method, label: shippingLabel, price: Math.round((shippingExcl + shippingVat) * 100) / 100, priceExcl: shippingExcl, tracking: null, eta: etaFromApi(order.eta) },
    // Btw verlegd (ADR 0092): het goedgekeurde nummer en de vlag, zoals de bestelpagina en de mail ze kennen.
    customerGroup: order.customer_group || '', vat: business ? { number: String(order.vat_number || ''), shifted } : null, payment: online ? 'online' : 'op rekening',
    pay: online ? { status: order.pay_status || 'open', paidAt: order.paid_at || null, id: order.pay_status === 'open' ? 'api' : null } : null,
    guest: Boolean(order.guest), ...dropshippingFromApi(order.dropshipping), fulfilment: fulfilmentFromApi(order.fulfilment),
  };
}

/**
 * Dropshipping uit de API (ADR 0093) in de vorm van de bestelpagina's: het adres voor het afleverbewijs, de eigen pakbon van de
 * klant (zonder de PDF) en `packingSlip` = de pakbon is al afgedrukt (dan kan de klant hem niet meer wijzigen).
 * @param {?{ proof_email: ?string, slip: ?{ name: string, pages: number, printed_at: ?string } }} drop Het blok `dropshipping` van de bestelling.
 * @returns {{ dropshipping: ?{ proofEmail: string, slip: ?{ name: string, pages: number } }, packingSlip: ?{ printedAt: string } }} De velden.
 */
function dropshippingFromApi(drop) {
  if (!drop || typeof drop !== 'object') return { dropshipping: null, packingSlip: null };
  const slip = drop.slip && typeof drop.slip === 'object' ? drop.slip : null;
  return {
    dropshipping: { proofEmail: String(drop.proof_email || ''), slip: slip ? { name: String(slip.name || ''), pages: Number(slip.pages) || 1 } : null },
    packingSlip: slip && slip.printed_at ? { printedAt: String(slip.printed_at) } : null,
  };
}

/**
 * Een samenvatting uit de API (lijst van bestellingen) als regel van de bestelhistorie.
 * @param {object} order De samenvatting (`OrderData::summary`).
 * @returns {object} De regel.
 */
const summaryFromApi = (order) => ({
  id: order.id, number: order.number, userId: order.customer_id || null, status: order.status, statusLabel: STATUSES[order.status] || order.status,
  customerName: order.name, email: order.email, total: euros(order.total_incl_cents), createdAt: order.created_at, updatedAt: order.created_at,
  payStatus: order.payment_method === 'online' ? order.pay_status || null : null,
});

/**
 * Hangt de toegang (klant of gasttoken) onzichtbaar aan een bestelling, zodat betalen dezelfde toegang gebruikt.
 * @param {object} order De bestelling.
 * @param {{ customerId?: ?string, guestToken?: ?string }} access De toegang.
 * @returns {object} Dezelfde bestelling.
 */
const withAccess = (order, access) => Object.defineProperty(order, 'apiAccess', { value: access, enumerable: false });

/**
 * De naam van de gastcookie: over https met voorvoegsel `__Host-`.
 * @param {object} req Het verzoek.
 * @returns {string} De cookienaam.
 */
const cookieNameOf = (req) => (req.headers['x-forwarded-proto'] === 'https' ? `__Host-${GUEST_COOKIE}` : GUEST_COOKIE);

/**
 * Leest de gasttokens van deze browser: de eigen cookie en (voor overgenomen oude bestellingen) de oude gastcookie.
 * @param {object} req Het verzoek.
 * @returns {Map<string, string>} Het token per bestellings-id.
 */
function readApiGrants(req) {
  const grants = new Map();
  const raw = parseCookies(req.headers.cookie)[cookieNameOf(req)];
  if (raw && raw.length <= 1000) {
    for (const part of raw.split('~').slice(0, MAX_REMEMBERED)) {
      const [orderId, token, extra] = part.split('.');
      if (extra === undefined && ORDER_ID_PATTERN.test(orderId || '') && TOKEN_PATTERN.test(token || '')) grants.set(orderId, token);
    }
  }
  for (const [orderId, token] of readGrants(req)) if (!grants.has(orderId)) grants.set(orderId, token);
  return grants;
}

/**
 * Onthoudt het gasttoken van een bestelling in de eigen cookie (de nieuwste voorop, hoogstens vijf).
 * @param {object} req Het verzoek.
 * @param {object} res Het antwoord.
 * @param {string} orderId Id van de bestelling.
 * @param {string} token Het gasttoken.
 * @returns {void}
 */
function rememberApiGrant(req, res, orderId, token) {
  if (!ORDER_ID_PATTERN.test(String(orderId)) || !TOKEN_PATTERN.test(String(token))) return;
  const raw = parseCookies(req.headers.cookie)[cookieNameOf(req)];
  const known = new Map();
  if (raw && raw.length <= 1000) {
    for (const part of raw.split('~').slice(0, MAX_REMEMBERED)) {
      const [id, value, extra] = part.split('.');
      if (extra === undefined && ORDER_ID_PATTERN.test(id || '') && TOKEN_PATTERN.test(value || '')) known.set(id, value);
    }
  }
  known.delete(orderId);
  const entries = [[orderId, token], ...known].slice(0, MAX_REMEMBERED);
  const secure = req.headers['x-forwarded-proto'] === 'https';
  const attributes = [`${cookieNameOf(req)}=${entries.map(([id, value]) => `${id}.${value}`).join('~')}`, 'Path=/', `Max-Age=${COOKIE_MAX_AGE}`, 'HttpOnly', 'SameSite=Lax', ...(secure ? ['Secure'] : [])];
  const previous = res.getHeader('Set-Cookie');
  res.setHeader('Set-Cookie', [...(Array.isArray(previous) ? previous : previous ? [previous] : []), attributes.join('; ')]);
}

/**
 * Maakt de bestelfuncties van de shop op de API.
 * @param {{ api: { request: Function }, local: object }} deps De verbinding met de API (shop-api.js) en de oude bestelopslag (alleen voor shippingQuote en orderTotals: verzendkosten rekent de shop zelf).
 * @returns {object} Dezelfde functies als web-orders.js die de shop gebruikt (async waar de API wordt gevraagd).
 */
function createApiOrders({ api, local }) {
  /**
   * Prijst een winkelwagen via de API, in de vorm van priceCart in web-orders.js. Elke regel draagt de levermethoderegels die voor
   * zijn artikel gelden (artikel > artikelgroep > categorie, ADR 0093); daaruit volgen de geblokkeerde bezorgmethodes.
   * @param {string} tenantId Id van de omgeving (niet gebruikt: de shopsleutel bepaalt de organisatie).
   * @param {{ code: string, qty: number }[]} wanted De winkelwagen.
   * @param {{ customerId?: ?string, country?: string, postcode?: string }} [options] De ingelogde klant (zijn klantgroep en kortingen
   * bepaalt de API) en, bij het afrekenen, het land en de postcode van de aflevering (verzendklassen, TAK-0080).
   * @returns {Promise<object>} De geprijsde winkelwagen.
   */
  async function priceCart(tenantId, wanted, { customerId = null, country = '', postcode = '' } = {}) {
    const lines = (wanted || []).filter((line) => line && line.code && Number(line.qty) >= 1).map((line) => ({ code: String(line.code), qty: Math.floor(Number(line.qty)) }));
    if (!lines.length) return { lines: [], missing: [], delivery: { blocked: {}, overrides: [] }, totals: { total: 0, byRate: [] }, ok: false, pricesExcl: false };
    const destination = {
      ...(/^[A-Z]{2}$/.test(String(country)) ? { country: String(country) } : {}),
      ...(postcode ? { postcode: String(postcode).trim().slice(0, 10) } : {}),
    };
    const { status, data } = await api.request('POST', 'shop/prices', { body: { customer_id: customerId && UUID.test(String(customerId)) ? customerId : null, lines, ...destination } });
    if (status !== 200) throw new Error(`Prijzen ophalen bij de webshop-API mislukt (status ${status}).`);
    const business = Boolean(data.totals && data.totals.prices_excl);
    const apiLines = data.lines || [];
    const priced = apiLines.map((line) => lineFromApi(line, business));
    const byRate = ((data.totals && data.totals.by_rate) || []).map((row) => ({ rate: Number(row.rate), excl: euros(row.excl_cents), vat: euros(row.vat_cents), incl: euros(row.incl_cents) }));
    // Levermethoderegels per regel uit de API (ADR 0093), zoals web-orders.js: de zwaarste methode neemt de hele bestelling mee.
    const blocked = DeliveryRules.blockedMethods(priced.map((line, index) => ({ name: line.itemName || line.name, qty: stockQtyOf(line), rules: rulesFromApi(apiLines[index].delivery_rules) })));
    return {
      lines: priced, missing: data.missing || [], delivery: { blocked, overrides: priced.map(() => null) },
      totals: { total: euros(data.totals && data.totals.incl_cents), byRate }, ok: Boolean(data.ok), pricesExcl: business,
      // Of een zakelijke klant voor deze wagen een offerte mag aanvragen (ADR 0094): de API beslist.
      quoteRequest: Boolean(data.quote_request),
      // De verzendklasse van de wagen (TAK-0080): shippingQuote zet hem over de bezorgopties.
      shippingClass: shippingClassFromApi(data.shipping_class),
    };
  }

  /**
   * Rekent de totalen bij een verzendoptie zoals web-orders.js, met btw verleggen als dat van toepassing is (vat.js). Dat is
   * alleen de weergave en de vraag aan de API: de API beslist zelf (goedgekeurd nummer, land, VIES) en weigert anders.
   * @param {object} cart De geprijsde winkelwagen.
   * @param {object} option De verzendoptie.
   * @param {{ group: string, country: string, vatNumber?: string, approvedVatNumber?: string }} customer Klantgroep, land, ingevuld en goedgekeurd btw-nummer.
   * @returns {object} De totalen (zie orderTotals in web-orders.js).
   */
  const orderTotals = (cart, option, customer) => local.orderTotals(cart, option, { vatNumber: '', approvedVatNumber: '', ...customer });

  /**
   * Haalt één bestelling op met de toegang van de bezoeker.
   * @param {string} orderId Id van de bestelling.
   * @param {{ customerId?: ?string, guestToken?: ?string }} access De klant of het gasttoken.
   * @returns {Promise<?object>} De bestelling (omgezet), of null zonder toegang.
   */
  async function fetchOrder(orderId, access) {
    if (!ORDER_ID_PATTERN.test(String(orderId))) return null;
    const query = access.customerId ? `?customer_id=${encodeURIComponent(access.customerId)}` : '';
    const { status, data } = await api.request('GET', `shop/orders/${orderId}${query}`, { guestToken: access.guestToken || undefined });
    if (status === 404) return null;
    if (status !== 200) throw new Error(`Bestelling ophalen bij de webshop-API mislukt (status ${status}).`);
    return withAccess(orderFromApi(data.order), access);
  }

  /**
   * Plaatst een bestelling via de API, met dezelfde controles van het formulier als web-orders.js (place).
   * @param {string} tenantId Id van de omgeving.
   * @param {{ id: ?string, group?: string, vatNumber?: string, guest?: { token: string } }} user De klant (id = klant-id in de API) met het goedgekeurde btw-nummer van zijn account, of een gast (`guest`: het token komt erin na het plaatsen).
   * @param {object} rawFields De gegevens van het afrekenformulier.
   * @param {{ code: string, qty: number }[]} wanted De winkelwagen.
   * @param {object} shippingConfig De verzendinstelling (shipping.js).
   * @param {?number} expectedTotal Het totaal dat de klant bevestigde.
   * @param {string[]} paymentOptions De betaalwijzen die de klant mag kiezen.
   * @returns {Promise<{ order?: object, error?: string, field?: string, status?: number, cart?: object }>} De bestelling of een foutmelding.
   */
  async function place(tenantId, user, rawFields, wanted, shippingConfig = Shipping.DEFAULT_CONFIG, expectedTotal = null, paymentOptions = ['rekening']) {
    const input = rawFields && typeof rawFields === 'object' ? rawFields : {};
    const method = String(input.shippingMethod || '');
    const country = method === 'ophalen' ? 'NL' : String(input.country || 'NL').toUpperCase();
    if (!Shipping.METHODS.includes(method)) return { error: 'Kies een verzendmethode.', field: 'shippingMethod', status: 400 };
    const guest = user.guest || null;
    const group = !guest && user.group === 'zakelijk' ? 'zakelijk' : '';
    const billingCountry = deliverySameOf(input) ? country : String(input.billingCountry || 'NL').toUpperCase();
    if (method !== 'ophalen' && billingCountry !== country && !Shipping.countriesOf(shippingConfig).some((entry) => entry.code === billingCountry)) return { error: 'Kies een land voor het factuuradres.', field: 'billingCountry', status: 400 };
    const checked = sanitizeCheckout(input, { method, country, billingCountry, group });
    if (checked.error) return { error: checked.error, field: checked.field, status: 400 };
    // Dropshipping met een eigen pakbon (ADR 0093) vraagt een account; de pakbon uploadt de klant na het bestellen.
    const dropshipping = guest ? { value: null } : dropshippingOf(input, method);
    if (dropshipping.error) return { error: dropshipping.error, field: dropshipping.field, status: 400 };
    if (input.terms !== 'ja') return { error: 'Ga akkoord met de algemene voorwaarden om te bestellen.', field: 'terms', status: 400 };
    const asked = String(input.paymentMethod || '');
    const paymentMethod = paymentOptions.length === 1 && !asked ? paymentOptions[0] : asked;
    if (!paymentOptions.includes(paymentMethod)) return { error: 'Kies hoe je wilt betalen.', field: 'paymentMethod', status: 400 };
    if (guest && paymentMethod !== 'online') return { error: 'Een bestelling als gast betaal je direct online.', field: 'paymentMethod', status: 400 };
    const customerId = !guest && UUID.test(String(user.id)) ? user.id : null;
    // Met land en postcode van de aflevering: de verzendklassen (TAK-0080) rekenen dan dezelfde kosten als de API bij het plaatsen.
    const cart = await priceCart(tenantId, wanted, { customerId, ...(method === 'ophalen' ? {} : destinationOf(input)) });
    if (!cart.lines.length) return { error: 'Je winkelwagen is leeg.', status: 409, cart };
    if (cart.lines.some((line) => line.packProblem)) return { error: 'Een artikel in je winkelwagen voldoet niet aan de verpakkingseenheid of minimale afname. Controleer je winkelwagen.', status: 409, cart };
    if (!cart.ok) return { error: 'Een artikel in je winkelwagen is niet meer in de gevraagde hoeveelheid beschikbaar. Controleer je winkelwagen.', status: 409, cart };
    const quote = withShippingClass(local.shippingQuote(cart, shippingConfig, country), cart, country);
    const option = quote.options.find((candidate) => candidate.method === method);
    if (!option || !option.available) return { error: option ? option.reason : 'Deze verzendmethode is niet beschikbaar.', field: 'shippingMethod', status: 400 };
    const calculated = orderTotals(cart, option, { group, country, vatNumber: checked.value.vatNumber || '', approvedVatNumber: guest ? '' : String(user.vatNumber || '') });
    if (expectedTotal !== null && !(Math.abs(expectedTotal - calculated.totals.total) <= 0.005)) return { error: 'Het totaal is bijgewerkt voor je invoer. Controleer het bedrag en plaats je bestelling opnieuw.', status: 409 };
    const fields = checked.value;
    const billing = { name: fields.name, company: fields.company, ...splitStreet(fields.street), postcode: fields.postcode, city: fields.city, country: billingCountry };
    const delivery = fields.deliverySame ? { ...billing, country } : { name: fields.name, company: fields.company, ...splitStreet(fields.deliveryStreet), postcode: fields.deliveryPostcode, city: fields.deliveryCity, country };
    const body = {
      customer_id: customerId, name: fields.name, email: fields.email, phone: fields.phone || null,
      address: method === 'ophalen' ? null : delivery, billing_address: method === 'ophalen' || fields.deliverySame ? null : billing,
      shipping_method: method, shipping_excl_cents: method === 'ophalen' ? 0 : cents(calculated.shipping.priceExcl),
      payment_method: paymentMethod === 'online' ? 'online' : 'rekening', note: fields.note || null,
      ...(dropshipping.value ? { dropshipping: true, dropship_proof_email: dropshipping.value.proofEmail } : {}),
      lines: (wanted || []).map((line) => ({ code: String(line.code), qty: Math.floor(Number(line.qty)) })),
      // Btw verleggen (ADR 0092): de shop vraagt het alleen als zijn eigen berekening het zegt; de API controleert alles opnieuw.
      ...(calculated.shifted ? { vat_shift: true } : {}),
      // Spamcontrole van de API voor gastbestellingen (SpamGuard): leeg lokveld en invultijd; de captcha controleert de shop zelf.
      website: '', form_ms: fillMsOf(input),
      // De indicatieve levertijd die de klant zag (oud data.shipping.eta): de API bewaart hem voor de mail en de bestelpagina.
      eta: { text: String(option.leadText || '').slice(0, 40), min: option.lead ? option.lead.min : null, max: option.lead ? option.lead.max : null, day_type: option.lead ? option.lead.dayType : null },
    };
    // Eén sleutel per afrekenpoging (ADR 0090): na een time-out vraagt de shop één keer opnieuw met dezelfde sleutel, en een
    // tweede klik op het formulier stuurt hem ook mee; de API geeft dan de eerste bestelling terug in plaats van een tweede.
    const idempotencyKey = ORDER_KEY.test(String(input.orderKey || '')) ? String(input.orderKey) : crypto.randomUUID();
    let answer;
    try {
      answer = await api.request('POST', 'shop/orders', { body, idempotencyKey });
    } catch (error) {
      if (!(error instanceof ShopApiError)) throw error;
      answer = await api.request('POST', 'shop/orders', { body, idempotencyKey });
    }
    const { status, data } = answer;
    if (status === 201 || status === 200) {
      if (guest) guest.token = String(data.guest_token || '');
      const order = orderFromApi(data.order, { shippingLabel: option.label });
      return { order: withAccess(order, guest ? { guestToken: guest.token } : { customerId }) };
    }
    if (status === 409 && data.code === 'cart_not_orderable') return { error: 'Een artikel in je winkelwagen is niet meer in de gevraagde hoeveelheid beschikbaar. Controleer je winkelwagen.', status: 409, cart: await priceCart(tenantId, wanted, { customerId }) };
    if (status === 422 && data.errors) {
      const [field] = Object.keys(data.errors);
      return { error: `Controleer je gegevens: ${String((data.errors[field] || [])[0] || field)}`, field: '', status: 400 };
    }
    if (data && REFUSALS[data.code]) return { error: REFUSALS[data.code], status: status === 429 ? 429 : 409 };
    throw new Error(`Bestelling plaatsen bij de webshop-API mislukt (status ${status}${data && data.code ? `, ${data.code}` : ''}).`);
  }

  return {
    priceCart,
    orderTotals,
    place,
    /** De API controleert het btw-nummer zelf bij VIES bij het plaatsen (ADR 0092); de shop doet dat dan niet nog eens. */
    checksVies: true,
    /**
     * Verzendopties en -kosten rekent de shop zelf (shipping.js, via de oude bestelopslag); de verzendklasse van de wagen
     * (TAK-0080) gaat daaroverheen voor Nederland.
     * @param {object} cart De geprijsde winkelwagen.
     * @param {object} config De verzendinstelling.
     * @param {string} country Het land.
     * @returns {object} De verzendopties (zie web-orders.js).
     */
    shippingQuote: (cart, config, country) => withShippingClass(local.shippingQuote(cart, config, country), cart, country),
    /**
     * Levermethoderegels per categorie los opvragen hoeft niet: de API rekent ze al mee in de regels van elk artikel (catalogus en prijzen, ADR 0093).
     * @returns {Map<string, object>} Altijd leeg.
     */
    deliveryRulesOf: () => new Map(),
    /**
     * De limieten op bestellen houdt de API bij (per bezoeker, per e-mailadres en open gastbestellingen); de shop telt niet zelf.
     * @returns {number} Altijd 0.
     */
    countSince: () => 0,
    /**
     * Zie countSince: de API telt gastbestellingen per e-mailadres.
     * @returns {number} Altijd 0.
     */
    countGuestSince: () => 0,
    /**
     * Zie countSince: de API telt open gastbestellingen.
     * @returns {number} Altijd 0.
     */
    countOpenUnpaidGuest: () => 0,
    /**
     * Zie countSince: de API houdt open onbetaalde bestellingen bij.
     * @returns {string[]} Altijd leeg.
     */
    unpaidAmong: () => [],
    /**
     * Zonder toegang weet de shop niet of een bestelling van een gast is: de neutrale pagina zegt niets over de bestelling.
     * @returns {boolean} Altijd true.
     */
    guestAccessOf: () => true,
    /**
     * Een gastbestelling aan een account koppelen is in de API nog niet omgezet.
     * @returns {boolean} Altijd false.
     */
    attachToUser: () => false,
    /**
     * Wie een bestelling mag zien: de ingelogde klant (eigen bestelling) of een gast met een token in de cookie.
     * @param {string} tenantId Id van de omgeving.
     * @param {object} req Het verzoek (cookies).
     * @param {string} orderId Id uit de URL.
     * @param {?object} viewer De ingelogde klant (id = klant-id).
     * @returns {Promise<?{ order: object, viewer: ?object, guest: boolean }>} De bestelling en hoe de bezoeker er bij kwam, of null.
     */
    async accessOf(tenantId, req, orderId, viewer) {
      if (viewer && viewer.isCustomer && UUID.test(String(viewer.id))) {
        const own = await fetchOrder(orderId, { customerId: viewer.id });
        if (own) return { order: own, viewer, guest: false };
      }
      const token = readApiGrants(req).get(String(orderId));
      if (token) {
        const order = await fetchOrder(orderId, { guestToken: token });
        if (order && order.guest) return { order, viewer, guest: true };
      }
      return null;
    },
    /**
     * Haalt een bestelling van een klant op.
     * @param {string} tenantId Id van de omgeving.
     * @param {string} customerId Id van de klant.
     * @param {string} orderId Id van de bestelling.
     * @returns {Promise<?object>} De bestelling, of null.
     */
    getForUser: (tenantId, customerId, orderId) => (UUID.test(String(customerId)) ? fetchOrder(orderId, { customerId }) : Promise.resolve(null)),
    /**
     * Een bestelling zonder toegangsgegevens: die geeft de API niet.
     * @returns {null} Altijd null.
     */
    get: () => null,
    /**
     * De bestellingen van een klant, nieuwste eerst, per pagina.
     * @param {string} tenantId Id van de omgeving.
     * @param {string} customerId Id van de klant.
     * @param {{ limit?: number, offset?: number }} [page] Pagina.
     * @returns {Promise<{ items: object[], total: number }>} De bestellingen en het totaal.
     */
    async listForUser(tenantId, customerId, { limit = 20, offset = 0 } = {}) {
      if (!UUID.test(String(customerId))) return { items: [], total: 0 };
      // De API pagineert zelf (ADR 0090); de shop vraagt in pagina's van `limit` (hoogstens 50).
      const perPage = Math.max(1, Math.min(50, Math.floor(limit)));
      const page = Math.floor(Math.max(0, offset) / perPage) + 1;
      const { status, data } = await api.request('GET', `shop/customers/${customerId}/orders?page=${page}&per_page=${perPage}`);
      if (status !== 200) throw new Error(`Bestellingen ophalen bij de webshop-API mislukt (status ${status}).`);
      const items = (data.data || []).map(summaryFromApi);
      return { items, total: Number(data.meta && data.meta.total) || items.length };
    },
    /**
     * De openstaande backorderregels van een klant over al zijn bestellingen (TAK-0046, TAK-0087), oudste bestelling eerst.
     * @param {string} tenantId Id van de omgeving.
     * @param {string} customerId Id van de klant.
     * @returns {Promise<object[]>} De regels; leeg bij een fout of zonder backorders, zodat de bestelhistorie altijd laadt.
     */
    async backordersForUser(tenantId, customerId) {
      if (!UUID.test(String(customerId))) return [];
      try {
        const { status, data } = await api.request('GET', `shop/customers/${customerId}/backorders`);
        return status === 200 ? (data.data || []).map(backorderFromApi) : [];
      } catch {
        return [];
      }
    },
    /**
     * Controleert een gastlink (`?k=`) bij de API.
     * @param {string} orderId Id van de bestelling.
     * @param {*} token Het token uit de link.
     * @returns {Promise<boolean>} true als het token toegang geeft.
     */
    async guestTokenValid(orderId, token) {
      if (typeof token !== 'string' || !TOKEN_PATTERN.test(token)) return false;
      const order = await fetchOrder(orderId, { guestToken: token });
      return Boolean(order && order.guest);
    },
  };
}

/**
 * De toegang van gasten tot hun bestelling als de shop op de API draait (vervangt guest-orders.js in de shop).
 * @param {{ orders: { guestTokenValid: Function } }} deps De bestelfuncties op de API.
 * @returns {{ newAccess: Function, hasAccess: Function, grantedToken: Function, remember: Function }} De functies.
 */
function createApiGuestOrders({ orders }) {
  return {
    /**
     * Een lege toegang: het token komt van de API na het plaatsen (zie place).
     * @returns {{ token: string }} De toegang.
     */
    newAccess: () => ({ token: '' }),
    /**
     * Controleert een gastlink bij de API.
     * @param {string} tenantId Id van de omgeving.
     * @param {string} orderId Id van de bestelling.
     * @param {*} token Het token uit de link.
     * @returns {Promise<boolean>} true als het token toegang geeft.
     */
    hasAccess: (tenantId, orderId, token) => orders.guestTokenValid(orderId, token),
    /**
     * Het gasttoken van een bestelling uit de cookie van de browser.
     * @param {string} tenantId Id van de omgeving.
     * @param {object} req Het verzoek.
     * @param {string} orderId Id van de bestelling.
     * @returns {?string} Het onthouden token (de API controleert het bij elke aanroep).
     */
    grantedToken: (tenantId, req, orderId) => readApiGrants(req).get(String(orderId)) || null,
    remember: rememberApiGrant,
  };
}

/**
 * Online betalen via de API (vervangt web-payments.js in de shop): de betaling start en wordt opgevraagd in de API; de melding van
 * Mollie gaat rechtstreeks naar de API.
 * @param {{ api: { request: Function }, onlineOf: (tenantId: string) => boolean, local?: ?object, guestCheckoutOn?: (tenantId: string) => boolean }} deps De verbinding, of online betalen in de API werkt (uit de catalogus), de oude betaalfuncties (voor de instelling op rekening) en of bestellen als gast aan staat in Beheer.
 * @returns {{ optionsFor: Function, guestCheckoutAllowed: Function, start: Function, sync: Function }} De functies.
 */
function createApiPayments({ api, onlineOf, local = null, guestCheckoutOn = () => true }) {
  /**
   * De aanroep naar een betaalroute met de toegang van de bestelling.
   * @param {object} order De bestelling (met apiAccess, zie withAccess).
   * @param {string} path Het pad na de bestelling ('payment' of 'payment/sync').
   * @returns {Promise<{ status: number, data: any }>} Het antwoord.
   */
  const callPayment = (order, path) => {
    const access = order.apiAccess || {};
    return api.request('POST', `shop/orders/${order.id}/${path}`, { body: access.customerId ? { customer_id: access.customerId } : {}, guestToken: access.guestToken || undefined });
  };
  return {
    /**
     * De betaalwijzen voor een klant: op rekening zoals ingesteld in de shop, online als de API het kan.
     * @param {string} tenantId Id van de omgeving.
     * @param {?object} viewer De ingelogde klant.
     * @returns {string[]} 'rekening' en/of 'online'.
     */
    optionsFor(tenantId, viewer) {
      const own = (local ? local.optionsFor(tenantId, viewer) : ['rekening']).filter((option) => option !== 'online');
      return onlineOf(tenantId) ? [...own, 'online'] : own;
    },
    /**
     * Of een gast kan afrekenen: online betalen werkt in de API en bestellen als gast staat aan.
     * @param {string} tenantId Id van de omgeving.
     * @returns {boolean} true als bestellen als gast kan.
     */
    guestCheckoutAllowed: (tenantId) => onlineOf(tenantId) && guestCheckoutOn(tenantId),
    /**
     * Start (of hervat) de betaling van een bestelling.
     * @param {string} tenantId Id van de omgeving.
     * @param {object} order De bestelling (uit accessOf).
     * @returns {Promise<{ paid?: boolean, checkoutUrl?: string, status?: number, soldOut?: boolean }>} De uitkomst zoals web-payments.js start.
     */
    async start(tenantId, order) {
      const { status, data } = await callPayment(order, 'payment');
      if (status === 200 && data.checkout_url) return { checkoutUrl: String(data.checkout_url) };
      if (status === 409 && data.code === 'already_paid') return { paid: true };
      if (status === 409 && data.code === 'cart_not_orderable') return { soldOut: true };
      if (status >= 500) return { status: 502 };
      return { status };
    },
    /**
     * Vraagt de stand van de betaling op (de API vraagt Mollie) en haalt de bestelling opnieuw op.
     * @param {string} tenantId Id van de omgeving.
     * @param {string} orderId Id van de bestelling.
     * @param {{ order?: object }} [options] De bestelling met zijn toegang.
     * @returns {Promise<{ order?: object }>} Met de bijgewerkte bestelling als de betaalstand veranderde.
     */
    async sync(tenantId, orderId, { order } = {}) {
      if (!order) return {};
      const { status, data } = await callPayment(order, 'payment/sync');
      if (status !== 200 || data.pay_status === (order.pay && order.pay.status)) return {};
      // De toegang (niet-opsombaar) gaat mee, zodat factuur en retouren daarna dezelfde toegang gebruiken.
      return { order: withAccess({ ...order, pay: { ...(order.pay || {}), status: data.pay_status } }, order.apiAccess || {}) };
    },
  };
}

module.exports = { createApiOrders, createApiGuestOrders, createApiPayments, orderFromApi, lineFromApi, shippingClassFromApi, withShippingClass, destinationOf, splitStreet, readApiGrants, rememberApiGrant, GUEST_COOKIE, TOKEN_PATTERN };
