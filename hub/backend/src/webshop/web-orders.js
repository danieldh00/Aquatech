// Bestellingen in de eigen webshop (storefront.js): een klant met een account
// plaatst een bestelling op rekening. De prijzen en de voorraad komen bij het
// afrekenen opnieuw uit de database (nooit uit de winkelwagen van de klant);
// bij het plaatsen reserveert de bestelling de voorraad (stock.reserveOrder),
// bij Verzonden boekt hij de artikelen af en bij Geannuleerd vervalt de
// reservering. Tabel web_orders (migratie 37); beheer via /api/admin/web-orders
// (Verkoop > Webshopbestellingen). Alles per omgeving (tenantId). Betalen: op rekening,
// of online via Mollie (web-payments.js): de bestelling krijgt dan `data.pay`
// (status open, betaald, mislukt of verlopen) en kan pas op Verzonden als hij
// betaald is; een onbetaalde online bestelling houdt de voorraad vast tot hij
// betaald, geannuleerd of verlopen is.
// @ts-check
const { floorOf } = require('../platform/number-floors');
const { archiveModeOf, archiveClause } = require('../platform/archive-filter');
const crypto = require('crypto');
const ItemPromo = require('../artikelen/item-promo');
const { transaction } = require('../database/db');
const { validEmail } = require('../platform/mailer');
const { withCause } = require('../platform/error-report');
const { createRateLimiter } = require('../beveiliging/rate-limit');
const Shipping = require('./shipping');
const Vat = require('./vat');
const Wholesale = require('./wholesale');
const DeliveryRules = require('./delivery-rules');
const DeliveryTimes = require('./delivery-times');
const { createFulfilment, remainingOf } = require('./fulfilment');
const { visibleFor: packagingVisibleFor } = require('../artikelen/packagings');

/** Statussen van een bestelling met hun weergavenaam. */
const STATUSES = { nieuw: 'Nieuw', verzonden: 'Verzonden', afgerond: 'Afgerond', geannuleerd: 'Geannuleerd' };
/** Statussen van WordPress-bestellingen in de lijst (alleen lezen); de filtersleutel is `wp-<status>`. */
/** Redenen waarom een regel (deels) in backorder gaat tijdens het verwerken (sleutel: label). */
const BACKORDER_REASONS = { voorraad_klopte_niet: 'Voorraad klopte niet', onvoldoende_voorraad: 'Onvoldoende voorraad (bestelling groter dan voorraad)' };
const WP_STATUSES = { completed: 'Afgerond', processing: 'In behandeling', 'on-hold': 'In de wacht', pending: 'Wacht op betaling', cancelled: 'Geannuleerd', refunded: 'Terugbetaald', failed: 'Mislukt' };
/** De bronnen van de lijst: de eigen webshop, de oude WordPress-webshop, of beide. */
const SOURCES = ['alle', 'systeem', 'wordpress'];
/** Welke status op welke mag volgen. */
const TRANSITIONS = { nieuw: ['verzonden', 'geannuleerd'], verzonden: ['afgerond'], afgerond: [], geannuleerd: [] };
/** Hoogstens zoveel regels in een winkelwagen (de wagen staat in een cookie van hooguit 4 kB). */
const MAX_LINES = 60;
/** Hoogstens zoveel stuks van één artikel per bestelling (groothandelsklanten bestellen in bulk; de beschikbare voorraad begrenst het echte aantal). */
const MAX_QTY = 9999;
/** Hoogstens zoveel bestellingen per pagina in Beheer. */
const PAGE_LIMIT = 200;
/** Hoogstens zoveel bestellingen met regels per aanvraag (de export haalt meerdere pagina's op). */
const EXPORT_LIMIT = 500;

/**
 * Zoveel minuten houdt een online bestelling de voorraad vast zolang hij niet betaald is (audit 1.33.0 B-13). Elke keer dat de
 * klant naar de betaalpagina gaat begint die tijd opnieuw; daarna komt de voorraad vrij, de bestelling zelf blijft tot de
 * bewaartijd (`reservedUntil`) betaalbaar zolang de voorraad strekt.
 */
const PAY_HOLD_MINUTES = 30;
/** Hoeveel keer de betaalpagina de voorraadreservering van een onbetaalde bestelling mag verlengen (BV-16). */
const MAX_HOLD_RENEWALS = 2;
/** Hoeveel minuten na het plaatsen een lopende voorraadreservering via de betaalpagina hoogstens verlengd wordt (BV-16). */
const MAX_HOLD_MINUTES = 90;

/**
 * Tot wanneer een nieuwe bestelling de voorraad vasthoudt (8): online kort (de bewaartijd van een onbetaalde
 * bestelling), op rekening lang (dagen), of zonder einde.
 * @param {string} placedAt Moment van bestellen (ISO).
 * @param {boolean} online Of de klant online betaalt.
 * @param {{ holdHours?: number, accountHoldDays?: number }} hold De bewaartijden uit de instelling shopPayment.
 * @returns {string|null} Het moment (ISO), of null als de reservering blijft tot verzenden of annuleren.
 */
function reservedUntilOf(placedAt, online, hold) {
  const start = Date.parse(placedAt);
  if (online) return Number(hold.holdHours) > 0 ? new Date(start + Number(hold.holdHours) * 3600 * 1000).toISOString() : null;
  return Number(hold.accountHoldDays) > 0 ? new Date(start + Number(hold.accountHoldDays) * 86400 * 1000).toISOString() : null;
}

/**
 * Rondt af op twee decimalen.
 * @param {*} value Het bedrag.
 * @returns {number} Het afgeronde bedrag.
 */
const round2 = (value) => Math.round((Number(value) || 0) * 100) / 100;
/**
 * Het huidige moment.
 * @returns {string} Tijdstip als ISO-tekst.
 */
const currentTimestamp = () => new Date().toISOString();
/**
 * Maakt een invoer tot getrimde tekst van hoogstens een bepaalde lengte.
 * @param {*} value De invoer.
 * @param {number} max Maximale lengte (tekens).
 * @returns {string} De opgeschoonde tekst.
 */
const clean = (value, max) => Array.from(String(value == null ? '' : value).replace(/[\u0000-\u001f\u007f]+/g, ' ').trim()).slice(0, max).join('');

/**
 * Berekent de totalen van de regels: totaal incl. btw en per btw-tarief het
 * bedrag excl., de btw en het bedrag incl.
 * Heeft elke regel van een tarief een bedrag excl. btw (`lineExcl`, zakelijke
 * klanten), dan rekent dat tarief vanuit het bedrag excl.; anders vanuit incl.
 * @param {{ vatRate: number, lineTotal: number, lineExcl?: number }[]} lines De regels (lineTotal = incl. btw).
 * @returns {{ total: number, byRate: { rate: number, excl: number, vat: number, incl: number }[] }} De totalen.
 */
function totalsOf(lines) {
  const groups = new Map();
  for (const line of lines) {
    const group = groups.get(line.vatRate) || { incl: 0, excl: 0, exclKnown: true };
    group.incl = round2(group.incl + line.lineTotal);
    if (line.lineExcl === undefined) group.exclKnown = false; else group.excl = round2(group.excl + line.lineExcl);
    groups.set(line.vatRate, group);
  }
  const rows = [...groups].sort((left, right) => right[0] - left[0]).map(([rate, group]) => {
    if (group.exclKnown) {
      const vat = round2(group.excl * rate / 100);
      return { rate, excl: group.excl, vat, incl: round2(group.excl + vat) };
    }
    const vat = round2(group.incl - group.incl / (1 + rate / 100));
    return { rate, excl: round2(group.incl - vat), vat, incl: group.incl };
  });
  return { total: round2(rows.reduce((sum, row) => sum + row.incl, 0)), byRate: rows };
}

/**
 * Splitst een winkelwagencode in de artikelcode en de code van de verpakking (CODE@PAL).
 * @param {string} cartCode De code in de winkelwagen, in hoofdletters.
 * @returns {{ baseCode: string, packCode: string }} De artikelcode en de verpakkingscode (leeg voor de basiseenheid).
 */
function splitCartCode(cartCode) {
  const text = String(cartCode || '');
  const at = text.indexOf('@');
  return at === -1 ? { baseCode: text, packCode: '' } : { baseCode: text.slice(0, at), packCode: text.slice(at + 1) };
}

/**
 * Het aantal basiseenheden dat een bestelregel van de voorraad vraagt (een regel in dozen of pallets telt de factor mee).
 * @param {{ qty: number, stockPer?: number }} line De regel.
 * @returns {number} Het aantal in de basiseenheid.
 */
function stockQtyOf(line) {
  return Number(line.qty) * (Number(line.stockPer) > 1 ? Number(line.stockPer) : 1);
}

/**
 * De voorraadmutaties van een bestelling: per artikel één regel in de basiseenheid (stuks en een pallet van hetzelfde artikel tellen samen).
 * @param {{ itemId: string, qty: number, stockPer?: number }[]} lines De bestelregels.
 * @returns {{ itemId: string, qty: number }[]} Per artikel het totale aantal basiseenheden.
 */
function stockLinesOf(lines) {
  const totals = new Map();
  for (const line of lines) totals.set(line.itemId, (totals.get(line.itemId) || 0) + stockQtyOf(line));
  return [...totals].map(([itemId, qty]) => ({ itemId, qty }));
}

/**
 * Of het afleveradres gelijk is aan het factuuradres. Het afrekenformulier stuurt `deliveryForm=1` mee (zodat een niet-aangevinkt
 * vakje te onderscheiden is van een oudere aanroep zonder dit veld); alleen dan telt een ontbrekend `deliverySame=ja` als "afwijkend".
 * @param {object} input De invoer van het afrekenformulier.
 * @returns {boolean} true als het afleveradres gelijk is aan het factuuradres (standaard).
 */
function deliverySameOf(input) {
  const fields = input && typeof input === 'object' ? input : {};
  return !(String(fields.deliveryForm || '') === '1' && String(fields.deliverySame || '') !== 'ja');
}

/**
 * Controleert één adres (straat, postcode, woonplaats) op volledigheid.
 * @param {{ street: string, postcode: string, city: string }} address Het opgeschoonde adres; de postcode wordt voor Nederland netjes gezet.
 * @param {string} country Het land (landcode) waarvoor de postcode moet kloppen.
 * @param {boolean} [delivery] true voor het afleveradres (andere veldnamen en meldingen dan het factuuradres).
 * @returns {{ error: string, field: string }|null} De eerste fout, of null.
 */
function addressProblem(address, country, delivery = false) {
  /**
   * De veldnaam bij dit adres (voorvoegsel `delivery` voor het afleveradres).
   * @param {string} name Basisnaam (street, postcode, city).
   * @returns {string} De veldnaam.
   */
  const field = (name) => (delivery ? `delivery${name[0].toUpperCase()}${name.slice(1)}` : name);
  if (address.street.length < 3) return { error: delivery ? 'Vul de straat en het huisnummer van het afleveradres in.' : 'Vul je straat en huisnummer in.', field: field('street') };
  if (!Shipping.validPostcode(country, address.postcode)) return { error: country === 'NL' ? `Vul ${delivery ? 'bij het afleveradres ' : ''}een geldige postcode in, bijvoorbeeld 8071 AB.` : `Vul ${delivery ? 'bij het afleveradres ' : ''}een geldige postcode in.`, field: field('postcode') };
  if (address.city.length < 2) return { error: delivery ? 'Vul de woonplaats van het afleveradres in.' : 'Vul je woonplaats in.', field: field('city') };
  if (country === 'NL') address.postcode = address.postcode.replace(/^([0-9]{4})\s?([A-Z]{2})$/, '$1 $2');
  return null;
}

/**
 * Leest de dropshippingkeuze van het afrekenformulier: de klant laat de bestelling rechtstreeks bij zijn eigen klant bezorgen
 * (met zijn eigen pakbon, die hij na het bestellen uploadt) en geeft het e-mailadres dat het afleverbewijs krijgt.
 * @param {object} input De formuliervelden (dropshipping = 'ja', dropshipProofEmail).
 * @param {string} method De gekozen verzendmethode (bij ophalen kan het niet).
 * @returns {{ value?: ?{ proofEmail: string, slip: null }, error?: string, field?: string }} Leeg (`value` null) als de klant het niet vroeg, de gegevens voor `data.dropshipping`, of een foutmelding.
 */
function dropshippingOf(input, method) {
  if (String(input.dropshipping || '') !== 'ja') return { value: null };
  if (method === 'ophalen') return { error: 'Dropshipping kan alleen met bezorgen; kies een andere verzendmethode of schakel dropshipping uit.', field: 'dropshipping' };
  const proofEmail = clean(input.dropshipProofEmail, 200).toLowerCase();
  if (!validEmail(proofEmail)) return { error: 'Vul het e-mailadres in waar het afleverbewijs naartoe moet.', field: 'dropshipProofEmail' };
  return { value: { proofEmail, slip: null } };
}

/**
 * Controleert de gegevens die de klant bij het afrekenen invult.
 * @param {object} raw De invoer (name, company, email, phone, street, postcode, city, note en bij een afwijkend afleveradres deliveryStreet, deliveryPostcode, deliveryCity).
 * @param {{ method?: string, country?: string, billingCountry?: string, group?: string }} [choice] De gekozen verzendmethode (afhalen, DPD, pallet of eigen transport), het land van aflevering (bij ophalen is een adres niet nodig), het land van het factuuradres (standaard hetzelfde) en de klantgroep (zakelijk: bedrijfsnaam verplicht en een eventueel btw-nummer wordt gecontroleerd).
 * @returns {{ value?: object, error?: string, field?: string }} De opgeschoonde gegevens (met `deliverySame` en bij afwijkend de `delivery*`-velden) of een foutmelding.
 */
function sanitizeCheckout(raw, { method = 'dpd', country = 'NL', billingCountry = country, group = '' } = {}) {
  const input = raw && typeof raw === 'object' ? raw : {};
  const value = {
    name: clean(input.name, 80), company: clean(input.company, 80), email: clean(input.email, 200).toLowerCase(), phone: clean(input.phone, 30),
    street: clean(input.street, 120), postcode: clean(input.postcode, 10).toUpperCase(), city: clean(input.city, 60),
    deliverySame: deliverySameOf(input),
    note: Array.from(String(input.note == null ? '' : input.note).replace(/\r/g, '').replace(/[\u0000-\u0009\u000b-\u001f\u007f]+/g, ' ').trim()).slice(0, 500).join(''),
    vatNumber: group === 'zakelijk' ? Vat.normalizeVatNumber(input.vatNumber) : '',
  };
  if (value.name.length < 2) return { error: 'Vul je naam in.', field: 'name' };
  if (!validEmail(value.email)) return { error: 'Vul een geldig e-mailadres in.', field: 'email' };
  if (group === 'zakelijk') {
    if (value.company.length < 2) return { error: 'Vul de bedrijfsnaam in.', field: 'company' };
    if (value.vatNumber && !Vat.validVatNumber(value.vatNumber)) return { error: 'Vul een geldig btw-nummer in, bijvoorbeeld NL123456789B01, of laat het leeg.', field: 'vatNumber' };
  }
  if (method === 'ophalen') return { value };
  const billingProblem = addressProblem(value, value.deliverySame ? country : billingCountry);
  if (billingProblem) return billingProblem;
  if (!value.deliverySame) {
    value.deliveryStreet = clean(input.deliveryStreet, 120);
    value.deliveryPostcode = clean(input.deliveryPostcode, 10).toUpperCase();
    value.deliveryCity = clean(input.deliveryCity, 60);
    const delivery = { street: value.deliveryStreet, postcode: value.deliveryPostcode, city: value.deliveryCity };
    const deliveryProblem = addressProblem(delivery, country, true);
    if (deliveryProblem) return deliveryProblem;
    value.deliveryPostcode = delivery.postcode;
  }
  return { value };
}

/**
 * Maakt de opslag voor bestellingen van de eigen webshop.
 * @param {object} db De database.
 * @param {{ stock: object, categoryDiscountsOf?: Function, deliveryRulesOf?: Function }} deps De voorraadopslag (reserveren en afboeken), categoryDiscountsOf(tenantId) = per artikelcode de categoriekorting (%) voor zakelijke klanten (zonder: geen) en deliveryRulesOf(tenantId) = per artikelcode de levermethoderegels van de categorie (zonder: geen).
 * @returns {Object<string, Function>} De functies van de bestelopslag (naam → functie).
 */
function createWebOrderStore(db, { stock, categoryDiscountsOf = () => new Map(), deliveryRulesOf = () => new Map() }) {
  const shippedHooks = [];
  // Haken die na een deellevering draaien (er blijft nog iets op backorder).
  const partialHooks = [];
  const fulfilment = createFulfilment(db);
  // Haken die na het annuleren van een bestelling draaien.
  const cancelledHooks = [];
  const trackingHooks = [];
  // Haken die na het plaatsen van een bestelling draaien (buiten de transactie).
  const placedHooks = [];
  /**
   * Bereidt een SQL-opdracht voor.
   * @param {string} sql De SQL.
   * @returns {object} De voorbereide opdracht.
   */
  const prepare = (sql) => db.prepare(sql);

  /**
   * Prijst een winkelwagen met de gegevens van nu: verkoopprijs, btw en de
   * beschikbare voorraad (stand min gereserveerd). Alleen artikelen die in de
   * webshop staan (Naar webshop aan, met verkoopprijs) tellen mee.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ code: string, qty: number }[]} wanted De gewenste artikelen en aantallen.
   * @param {{ group?: string, wholesale?: ?{ discountPct: number } }} [customer] De klantgroep: 'zakelijk' rekent met de zakelijke prijs (excl. btw, anders de verkoopprijs) en toont prijzen excl. btw. Met `wholesale` (alleen bij zakelijk) gelden ook de groothandelsvoorwaarden: staffelkorting, de vaste korting `discountPct` van de klant, verpakkingseenheid en minimale afname.
   * @returns {{ lines: object[], missing: string[], delivery: object, totals: object, ok: boolean, pricesExcl: boolean }} De regels (itemId, code, name, unit, unitContent, qty, available, unitExcl, vatRate, unitIncl, lineTotal, enough, weightGrams en bij zakelijk lineExcl; bij groothandel ook listExcl, discountPct, discountSource en packProblem), de codes die niet (meer) te koop zijn, de totalen, of er besteld kan worden en of de prijzen excl. btw getoond worden.
   */
  function priceCart(tenantId, wanted, { group = '', wholesale = null } = {}) {
    const business = group === 'zakelijk';
    const wholesaleTerms = business && wholesale ? wholesale : null;
    // Korting per productcategorie, alleen voor zakelijke klanten en alleen voor artikelen zonder eigen zakelijke prijs (zie category-discounts.js).
    const categoryDiscounts = business ? categoryDiscountsOf(tenantId) : new Map();
    const unique = new Map();
    for (const line of wanted) {
      const code = String(line.code || '').trim().toUpperCase();
      const qty = Math.floor(Number(line.qty));
      if (code && qty >= 1) unique.set(code, Math.min(MAX_QTY, (unique.get(code) || 0) + qty));
    }
    const codes = [...unique.keys()].slice(0, MAX_LINES);
    const today = ItemPromo.todayOf();
    // Een artikelcode die zelf een @ bevat blijft werken: de volledige code gaat voor, anders wordt gesplitst in artikel en verpakking.
    const baseCodes = [...new Set(codes.flatMap((code) => [code, splitCartCode(code).baseCode]))];
    const rows = baseCodes.length ? prepare(`SELECT i.id, i.code, i.name, i.unit, i.on_hand, i.stock_managed, i.sale_price, i.business_price, i.promo_kind, i.promo_value, i.promo_from, i.promo_until, i.vat_rate, i.weight_grams, i.sub_values, i.order_pack_size, i.order_min_qty, i.price_tiers, i.unit_content, i.delivery_rules, i.lead_days_min, i.lead_days_max, p.delivery_rules AS parent_delivery_rules, p.name AS group_name,
        (SELECT sp.in_stock FROM shop_products sp WHERE sp.tenant_id = i.tenant_id AND sp.id = i.shop_product_id) AS shop_in_stock,
        COALESCE((SELECT SUM(r.qty) FROM stock_reservations r WHERE r.tenant_id = i.tenant_id AND r.item_id = i.id), 0) AS reserved
      FROM stock_items i
      LEFT JOIN stock_items p ON p.tenant_id = i.tenant_id AND p.id = i.group_id
      WHERE i.tenant_id = ? AND i.archived = 0 AND i.is_group = 0 AND i.shop_sync = 1 AND i.sale_price IS NOT NULL
        AND i.code IN (${baseCodes.map(() => '?').join(', ')})`).all(tenantId, ...baseCodes) : [];
    const byCode = new Map(rows.map((row) => [row.code, row]));
    // Verpakkingen (doos, pallet) van de artikelen waarvoor een verpakking is gevraagd: één query voor de hele wagen.
    /**
     * Zoekt de artikelcode en verpakking bij een wagencode.
     * @param {string} cartCode De code in de wagen.
     * @returns {{ baseCode: string, packCode: string }} Artikelcode en verpakkingscode.
     */
    const resolve = (cartCode) => (byCode.has(cartCode) ? { baseCode: cartCode, packCode: '' } : splitCartCode(cartCode));
    const packagedIds = [...new Set(codes.filter((code) => resolve(code).packCode).map((code) => byCode.get(resolve(code).baseCode)).filter(Boolean).map((row) => row.id))];
    const packagingRows = packagedIds.length ? prepare(`SELECT item_id, code, name, factor, sale_price, business_price, audience FROM item_packagings
      WHERE tenant_id = ? AND active = 1 AND item_id IN (${packagedIds.map(() => '?').join(', ')})`).all(tenantId, ...packagedIds) : [];
    const packagingOf = new Map(packagingRows.map((row) => [`${row.item_id}|${row.code}`, row]));
    const lines = [];
    const lineRows = [];
    const missing = [];
    for (const cartCode of codes) {
      const { baseCode, packCode } = resolve(cartCode);
      const row = byCode.get(baseCode);
      if (!row) { missing.push(cartCode); continue; }
      const packaging = packCode ? packagingOf.get(`${row.id}|${packCode}`) : null;
      // Een onbekende, uitgezette of voor deze klant verborgen verpakking is niet meer te koop.
      if (packCode && (!packaging || !packagingVisibleFor(packaging.audience, { group, wholesale: Boolean(wholesaleTerms) }))) { missing.push(cartCode); continue; }
      let values = {};
      try { values = JSON.parse(row.sub_values || '{}') || {}; } catch { values = {}; }
      const label = Object.values(values).join(' / ');
      const itemName = row.group_name && label ? `${row.group_name} (${label})` : row.name;
      const qty = unique.get(cartCode);
      const vatRate = Number(row.vat_rate ?? 21);
      const hasOwnBusinessPrice = business && row.business_price != null;
      // Tijdelijke prijsaanpassing (TAK-0013): een particulier betaalt de actieprijs; een zakelijke klant rekent over de brutoprijs en betaalt nooit meer dan de actieprijs.
      const promoApplied = ItemPromo.applyTo(Number(row.sale_price), ItemPromo.fromRow(row), today);
      const itemExcl = hasOwnBusinessPrice ? Number(row.business_price) : (business ? Number(row.sale_price) : promoApplied.priceExcl);
      const categoryPct = hasOwnBusinessPrice ? 0 : categoryDiscounts.get(row.code) || 0;
      // Een verpakking heeft een eigen prijs; zonder prijs geldt factor × de stukprijs (met de categoriekorting). Groothandelsvoorwaarden gelden alleen voor de basiseenheid.
      const factor = packaging ? Number(packaging.factor) : 1;
      const packagingPrice = packaging ? (business && packaging.business_price != null ? packaging.business_price : packaging.sale_price) : null;
      const listExcl = packaging ? round2(packagingPrice != null ? Number(packagingPrice) : itemExcl * factor) : itemExcl;
      const terms = { packSize: Number(row.order_pack_size) || 1, orderMinQty: Number(row.order_min_qty) || 1 };
      const priced = wholesaleTerms && !packaging ? Wholesale.wholesalePrice(listExcl, qty, Wholesale.tiersOf(row.price_tiers), wholesaleTerms.discountPct, categoryPct) : null;
      // Zonder groothandelsvoorwaarden geldt de categoriekorting direct; een verpakking met een eigen prijs krijgt geen korting.
      const packagingDerived = packaging && packagingPrice == null;
      // Een afgeleide verpakking (zonder eigen prijs) van een groothandelsklant krijgt de hoogste van klant- en categoriekorting (geen staffel: die geldt per stuk).
      const packagingPct = packagingDerived ? Math.max(categoryPct, wholesaleTerms ? Math.max(0, Number(wholesaleTerms.discountPct) || 0) : 0) : 0;
      const appliedCategoryPct = priced ? (priced.source === 'categorie' ? priced.discountPct : 0) : (packaging ? packagingPct : categoryPct);
      const discountedExcl = priced ? priced.unitExcl : round2(listExcl * (1 - appliedCategoryPct / 100));
      // Het vangnet geldt niet voor een verpakking met een eigen prijs (die staat los van de stukprijs).
      const promoCapExcl = business && promoApplied.lowered && !(packaging && packagingPrice != null) ? round2(promoApplied.priceExcl * factor) : null;
      const unitExcl = promoCapExcl === null ? discountedExcl : Math.min(discountedExcl, promoCapExcl);
      const unitIncl = round2(unitExcl * (1 + vatRate / 100));
      const lineExcl = round2(unitExcl * qty);
      // Zonder voorraadbeheer (stock_managed = 0) telt alleen of het artikel in de oude webshop op voorraad staat: wel = genoeg, niet = 0.
      const unmanaged = Number(row.stock_managed) === 0;
      const availableBase = unmanaged
        ? (row.shop_in_stock != null && !Number(row.shop_in_stock) ? 0 : qty * factor)
        : Math.round((Number(row.on_hand) - Number(row.reserved)) * 1000) / 1000;
      // Beschikbaar in de eenheid van de regel: bij een verpakking het aantal hele dozen of pallets.
      const available = packaging ? Math.floor(availableBase / factor) : availableBase;
      lineRows.push(row);
      lines.push({
        itemId: row.id, code: cartCode, baseCode: row.code, name: packaging ? `${itemName} – ${packaging.name} (${factor} ${row.unit || 'st'})` : itemName, unit: packaging ? packaging.name : row.unit || 'st', qty, available, availableBase, managed: !unmanaged,
        unitExcl, vatRate, unitIncl, lineTotal: business ? round2(lineExcl * (1 + vatRate / 100)) : round2(unitIncl * qty), enough: available >= qty,
        weightGrams: row.weight_grams == null ? null : Number(row.weight_grams) * factor, unitContent: packaging || row.unit_content == null ? null : Number(row.unit_content), ...(business ? { lineExcl } : {}),
        ...(!business && promoApplied.lowered && !(packaging && packagingPrice != null) ? { promo: { percent: promoApplied.percent, regularUnitIncl: round2(round2(Number(row.sale_price) * factor) * (1 + vatRate / 100)) } } : {}),
        ...(packaging ? { stockPer: factor, itemName, packaging: { code: packaging.code, name: packaging.name, factor } } : {}),
        ...(!wholesaleTerms && appliedCategoryPct > 0 ? { listExcl, discountPct: appliedCategoryPct, discountSource: 'categorie' } : {}),
        ...(wholesaleTerms ? { listExcl, discountPct: priced ? priced.discountPct : appliedCategoryPct, discountSource: priced ? priced.source : (appliedCategoryPct > 0 ? (appliedCategoryPct > categoryPct ? 'klant' : 'categorie') : 'verpakking'), packSize: packaging ? 1 : terms.packSize, minimum: packaging ? 1 : Wholesale.minimumOf(terms), packProblem: packaging ? null : Wholesale.quantityProblem(qty, terms) } : {}),
      });
    }
    // Staat hetzelfde artikel in meerdere regels (stuks en een pallet), dan moet de voorraad voor alle regels samen genoeg zijn.
    const demandOf = new Map();
    for (const line of lines) demandOf.set(line.itemId, (demandOf.get(line.itemId) || 0) + stockQtyOf(line));
    for (const line of lines) {
      if (line.managed && line.enough && demandOf.get(line.itemId) > stockQtyOf(line)) line.enough = line.availableBase >= demandOf.get(line.itemId);
      delete line.availableBase;
      delete line.managed;
    }
    // Levermethoderegels (artikel > artikelgroep > categorie) en de eigen levertijd per regel, in de volgorde van de regels; blijft buiten de bestelregels.
    const categoryRules = lines.length ? deliveryRulesOf(tenantId) : new Map();
    const delivery = {
      blocked: DeliveryRules.blockedMethods(lines.map((line, index) => ({
        name: line.itemName || line.name, qty: stockQtyOf(line),
        rules: DeliveryRules.effectiveRules(lineRows[index].delivery_rules, lineRows[index].parent_delivery_rules, categoryRules.get(lineRows[index].code)),
      }))),
      overrides: lineRows.map((row) => (row.lead_days_min == null ? null : DeliveryTimes.sanitizeLead({ min: row.lead_days_min, max: row.lead_days_max }))),
    };
    return { lines, missing, delivery, totals: totalsOf(lines), ok: lines.length > 0 && !missing.length && lines.every((line) => line.enough && !line.packProblem), pricesExcl: business };
  }

  /**
   * Volgnummer van de bestelling: WEB-<jaar>-0001, per omgeving.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} year Het jaar.
   * @returns {string} Het nummer.
   */
  function nextNumber(tenantId, year) {
    const head = `WEB-${year}-`;
    // Alleen het hoogste volgnummer via de unieke index (tenant_id, number), niet alle bestellingen van het jaar (W-09).
    // De grenzen houden het bij nummers met een cijfer na het voorvoegsel (':' komt na '9').
    const row = prepare('SELECT MAX(CAST(substr(number, ?) AS INTEGER)) AS last FROM web_orders WHERE tenant_id = ? AND number > ? AND number < ?')
      .get(head.length + 1, tenantId, head, `${head}:`);
    const max = Math.max(Number(row && row.last) || 0, floorOf(prepare, tenantId, 'bestellingen', head));
    return `${head}${String(max + 1).padStart(4, '0')}`;
  }

  /**
   * Telt de bestellingen die een account sinds een moment heeft geplaatst (voor de bestellimiet per account, W-12).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} userId Id van het account.
   * @param {string} since ISO-moment.
   * @returns {number} Het aantal bestellingen.
   */
  function countSince(tenantId, userId, since) {
    return Number(prepare('SELECT COUNT(*) AS n FROM web_orders WHERE tenant_id = ? AND user_id = ? AND created_at > ?').get(tenantId, String(userId), since).n) || 0;
  }

  /**
   * Zet een rij om naar het formaat van de API (zonder regels).
   * @param {Partial<import("../database/row-types").WebOrdersRow> & { pay_status?: string|null }} row Rij met id, number, user_id, status, customer_name, email, total, created_at en updated_at.
   * @returns {object} De bestelling.
   */
  const shape = (row) => ({
    id: row.id, number: row.number, userId: row.user_id || null, status: row.status, statusLabel: STATUSES[row.status] || row.status,
    customerName: row.customer_name, email: row.email, total: Number(row.total), createdAt: row.created_at, updatedAt: row.updated_at,
    ...(row.pay_status !== undefined ? { payStatus: row.pay_status || null } : {}),
  });
  /**
   * Zet een rij met data om naar de volledige bestelling.
   * @param {Partial<import("../database/row-types").WebOrdersRow>} row De rij, met data.
   * @returns {object} De bestelling met regels, adres, opmerking, totalen en verloop.
   */
  const shapeFull = (row) => {
    const data = JSON.parse(row.data);
    return { ...shape(row), lines: data.lines, customer: data.customer, address: data.address, billingAddress: data.billingAddress || null, deliverySame: data.deliverySame !== false, note: data.note, totals: data.totals, history: data.history, mail: data.mail || null, shipping: data.shipping || null, customerGroup: data.customerGroup || '', vat: data.vat || null, consent: data.consent || null, invoiceError: data.invoiceError || '', shipMail: data.shipMail || null, payment: data.payment || 'op rekening', pay: data.pay || null, creditNote: data.creditNote || null, reservedUntil: data.reservedUntil || null, stockHoldUntil: data.stockHoldUntil || null, reservationReleasedAt: data.reservationReleasedAt || null, quote: data.quote || null, paymentDays: data.paymentDays === undefined ? null : data.paymentDays, language: data.language === 'en' ? 'en' : 'nl', packingSlip: data.packingSlip || null, dropshipping: data.dropshipping || null, allowPartial: data.allowPartial !== false, shipments: data.shipments || [], backorderSince: data.backorderSince || null, backorderReadyAt: data.backorderReadyAt || null, backorderLog: data.backorderLog || [], vatCheck: data.vatCheck || null, guest: Boolean(data.guest) };
  };
  const COLUMNS = 'id, number, user_id, status, customer_name, email, total, created_at, updated_at';

  /**
   * Vergrendelt de voorraadartikelen van een winkelwagen tot het einde van de
   * transactie, zodat twee gelijktijdige bestellingen niet dezelfde voorraad
   * kunnen claimen.
   * Moet binnen een transactie lopen; vaste volgorde voorkomt deadlocks.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ code: string }[]} wanted De winkelwagen.
   * @returns {void}
   */
  function lockItems(tenantId, wanted) {
    // Dezelfde codes als priceCart: de volledige wagencode én de artikelcode (een oude artikelcode kan zelf een @ bevatten).
    const codes = [...new Set(wanted.flatMap((line) => {
      const code = String(line.code || '').trim().toUpperCase();
      return [code, splitCartCode(code).baseCode];
    }).filter(Boolean))].sort().slice(0, MAX_LINES * 2);
    if (!codes.length) return;
    prepare(`SELECT id FROM stock_items WHERE tenant_id = ? AND code IN (${codes.map(() => '?').join(', ')}) ORDER BY id FOR UPDATE`).all(tenantId, ...codes);
  }

  /**
   * Vergrendelt de voorraadrijen van een geplaatste bestelling op id (in vaste volgorde), zodat een gewijzigde
   * artikelcode het slot niet omzeilt. Moet binnen een transactie lopen.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ itemId: string }[]} lines De regels van de bestelling.
   * @returns {void}
   */
  function lockItemIds(tenantId, lines) {
    const ids = [...new Set(lines.map((line) => String(line.itemId || '')).filter(Boolean))].sort().slice(0, MAX_LINES);
    if (!ids.length) return;
    prepare(`SELECT id FROM stock_items WHERE tenant_id = ? AND id IN (${ids.map(() => '?').join(', ')}) ORDER BY id FOR UPDATE`).all(tenantId, ...ids);
  }

  /**
   * Leest de bestelling voor een wijziging; met een rijslot tot het einde van de transactie.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {string} columns De kolommen om te lezen.
   * @returns {object|undefined} De rij.
   */
  function readForUpdate(tenantId, id, columns) {
    return prepare(`SELECT ${columns} FROM web_orders WHERE tenant_id = ? AND id = ? FOR UPDATE`).get(tenantId, String(id));
  }

  /**
   * De verzendopties voor een winkelwagen: de landen, het gewicht en per methode de kosten.
   * @param {object} cart De geprijsde winkelwagen (priceCart).
   * @param {object} config De verzendinstelling (shipping.js, sanitizeShipping).
   * @param {string} country Het gekozen land (landcode).
   * @returns {{ weightGrams: number, countries: object[], options: object[] }} Gewicht, bezorgbare landen en de opties (bezorgmethodes die aan staan en afhalen).
   */
  function shippingQuote(cart, config, country) {
    const weightGrams = Shipping.weightOf(cart.lines, config);
    const delivery = cart.delivery || { blocked: {}, overrides: [] };
    const options = Shipping.optionsFor(config, { country, weightGrams, subtotal: cart.totals.total, quantity: Shipping.quantityOf(cart.lines), blocked: delivery.blocked });
    // Indicatieve levertijd per methode: de langzaamste regel (alles in de wagen is op voorraad; een eigen levertijd van een artikel gaat voor).
    for (const option of options) {
      const lead = DeliveryTimes.slowestOf(cart.lines.map((line, index) => DeliveryTimes.leadFor({ override: delivery.overrides[index] || null, inStock: true, methodLead: option.leadDays, dayType: option.dayType })));
      option.lead = lead;
      option.leadText = DeliveryTimes.leadText(lead);
    }
    return { weightGrams, countries: Shipping.countriesOf(config), options };
  }

  /**
   * Rekent de regels, de verzendkosten en de totalen van een bestelling uit,
   * met btw-verlegging als die van toepassing is (zie vat.js).
   * @param {object} cart De geprijsde winkelwagen (priceCart, met dezelfde klantgroep).
   * @param {object} option De gekozen verzendoptie (shippingQuote, options).
   * @param {{ group: string, country: string, vatNumber: string, approvedVatNumber?: string }} customer Klantgroep, land van aflevering, genormaliseerd btw-nummer en het door een beheerder goedgekeurde btw-nummer van het account.
   * @returns {{ lines: object[], shipping: { price: number, priceExcl: number, vatRate: number }, shifted: boolean, otherNumber: boolean, totals: object }} De regels (bij verlegging zonder btw), de verzendkosten incl. en excl. btw, of de btw is verlegd, of verleggen alleen faalt op een ander nummer dan dat van het account, en de totalen.
   */
  function orderTotals(cart, option, { group, country, vatNumber, approvedVatNumber = '' }) {
    const shifted = Vat.vatShifted({ group, method: option.method, country, vatNumber, approvedVatNumber });
    // Verleggen zou kunnen, maar niet met dit nummer: de klant krijgt uitleg bij het totaal.
    const otherNumber = !shifted && Vat.vatShiftPossible({ group, method: option.method, country, vatNumber });
    const lines = shifted ? cart.lines.map((line) => ({ ...line, vatRate: 0, unitIncl: line.unitExcl, lineTotal: line.lineExcl })) : cart.lines;
    const shippingExcl = round2(option.price / (1 + Shipping.SHIPPING_VAT_RATE / 100));
    const shippingRate = shifted ? 0 : Shipping.SHIPPING_VAT_RATE;
    const business = group === 'zakelijk';
    const shipping = { price: shifted ? shippingExcl : option.price, priceExcl: shippingExcl, vatRate: shippingRate };
    const shippingLine = option.price > 0 ? [business ? { vatRate: shippingRate, lineExcl: shippingExcl, lineTotal: shifted ? shippingExcl : round2(shippingExcl * (1 + shippingRate / 100)) } : { vatRate: shippingRate, lineTotal: option.price }] : [];
    return { lines, shipping, shifted, otherNumber, totals: totalsOf([...lines, ...shippingLine]) };
  }

  /**
   * Plaatst een bestelling: controleert prijzen, voorraad en verzending
   * opnieuw, legt de bestelling vast en reserveert de voorraad, alles in één
   * transactie.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ id: ?string, group?: string, wholesale?: ?{ discountPct: number }, vatNumber?: string, vies?: object, vatCheck?: { number: string, status: string, checkedAt: string, name?: string }, addressUnverified?: boolean, deliveryUnverified?: boolean, guest?: { hash: string, sealFor: Function } }} user De klant die bestelt, met zijn klantgroep ('zakelijk' of leeg), bij een groothandelsklant zijn vaste korting, het goedgekeurde btw-nummer van het account en de uitkomst van de VIES-controle (vies.js) als bewijs bij verlegging, bij een niet-zakelijke klant de uitslag van de btw-controle (`vatCheck`, alleen vastgelegd: de btw blijft 21%), en of het factuuradres (addressUnverified) en het afwijkende afleveradres (deliveryUnverified) met de hand zijn ingevuld zonder PDOK-controle. Een gast (`guest`, id leeg; zie guest-orders.js) is altijd een particulier zonder dropshipping en betaalt altijd online; `guest.hash` is de SHA-256 van zijn toegangstoken en `guest.sealFor(orderId)` geeft het versleutelde token voor de links in de mails.
   * @param {object} rawFields De gegevens van het afrekenformulier (zie sanitizeCheckout, plus shippingMethod en country).
   * @param {{ code: string, qty: number }[]} wanted De winkelwagen.
   * @param {object} [shippingConfig] De verzendinstelling (shipping.js); standaard de startwaarden.
   * @param {?number} [expectedTotal] Het totaal dat de klant bevestigde; wijkt het berekende totaal af, dan volgt een fout (409) en wordt niet besteld.
   * @param {string[]} [paymentOptions] De betaalwijzen die de klant mag kiezen: 'rekening' en/of 'online'. Is er maar één, dan hoeft de klant niets te kiezen.
   * @param {{ holdHours?: number, accountHoldDays?: number }} [hold] Hoe lang de bestelling de voorraad vasthoudt: online zoveel uur, op rekening zoveel dagen (0 = tot verzenden of annuleren). Het moment komt in `data.reservedUntil`.
   * @returns {{ order?: object, error?: string, field?: string, status?: number, cart?: object }} De bestelling, of een foutmelding (met de actuele winkelwagen bij een probleem met prijs of voorraad).
   */
  function place(tenantId, user, rawFields, wanted, shippingConfig = Shipping.DEFAULT_CONFIG, expectedTotal = null, paymentOptions = ['rekening'], hold = {}) {
    const input = rawFields && typeof rawFields === 'object' ? rawFields : {};
    const method = String(input.shippingMethod || '');
    const country = method === 'ophalen' ? 'NL' : String(input.country || 'NL').toUpperCase();
    if (!Shipping.METHODS.includes(method)) return { error: 'Kies een verzendmethode.', field: 'shippingMethod', status: 400 };
    const guest = user.guest || null;
    // Een gast is altijd een particulier: zakelijke prijzen, btw verleggen en groothandelsvoorwaarden horen bij een account.
    const group = !guest && user.group === 'zakelijk' ? 'zakelijk' : '';
    // Het land van het factuuradres is dat van de aflevering, tenzij het afleveradres afwijkt: dan kiest de klant het zelf (standaard Nederland).
    const billingCountry = deliverySameOf(input) ? country : String(input.billingCountry || 'NL').toUpperCase();
    if (method !== 'ophalen' && billingCountry !== country && !Shipping.countriesOf(shippingConfig).some((entry) => entry.code === billingCountry)) return { error: 'Kies een land voor het factuuradres.', field: 'billingCountry', status: 400 };
    const checked = sanitizeCheckout(input, { method, country, billingCountry, group });
    if (checked.error) return { error: checked.error, field: checked.field, status: 400 };
    // Dropshipping (met eigen pakbon uploaden) vraagt een account.
    const dropshipping = guest ? { value: null } : dropshippingOf(input, method);
    if (dropshipping.error) return { error: dropshipping.error, field: dropshipping.field, status: 400 };
    if (input.terms !== 'ja') return { error: 'Ga akkoord met de algemene voorwaarden om te bestellen.', field: 'terms', status: 400 };
    const asked = String(input.paymentMethod || '');
    const paymentMethod = paymentOptions.length === 1 && !asked ? paymentOptions[0] : asked;
    if (!paymentOptions.includes(paymentMethod)) return { error: 'Kies hoe je wilt betalen.', field: 'paymentMethod', status: 400 };
    const online = paymentMethod === 'online';
    if (guest && !online) return { error: 'Een bestelling als gast betaal je direct online.', field: 'paymentMethod', status: 400 };
    return transaction(db, () => {
      lockItems(tenantId, wanted);
      const cart = priceCart(tenantId, wanted, { group, wholesale: group === 'zakelijk' ? user.wholesale || null : null });
      if (!cart.lines.length) return { error: 'Je winkelwagen is leeg.', status: 409, cart };
      if (cart.lines.some((line) => line.packProblem)) return { error: 'Een artikel in je winkelwagen voldoet niet aan de verpakkingseenheid of minimale afname. Controleer je winkelwagen.', status: 409, cart };
      if (!cart.ok) return { error: 'Een artikel in je winkelwagen is niet meer in de gevraagde hoeveelheid beschikbaar. Controleer je winkelwagen.', status: 409, cart };
      const quote = shippingQuote(cart, shippingConfig, country);
      const option = quote.options.find((candidate) => candidate.method === method);
      if (!option || !option.available) return { error: option ? option.reason : 'Deze verzendmethode is niet beschikbaar.', field: 'shippingMethod', status: 400 };
      const fields = checked.value;
      const timestamp = currentTimestamp();
      const id = crypto.randomUUID();
      const reservedUntil = reservedUntilOf(timestamp, online, hold);
      prepare('SELECT pg_advisory_xact_lock(hashtext(?)) AS locked').get(`web-orders:${tenantId}:${timestamp.slice(0, 4)}`);
      const number = nextNumber(tenantId, timestamp.slice(0, 4));
      // De verzendkosten zijn een eigen regel in de btw-opbouw (alleen als ze niet gratis zijn).
      const calculated = orderTotals(cart, option, { group, country, vatNumber: fields.vatNumber, approvedVatNumber: user.vatNumber || '' });
      const totals = calculated.totals;
      if (expectedTotal !== null && !(Math.abs(expectedTotal - totals.total) <= 0.005)) return { error: 'Het totaal is bijgewerkt voor je invoer. Controleer het bedrag en plaats je bestelling opnieuw.', status: 409 };
      const data = {
        lines: calculated.lines.map((line) => ({ itemId: line.itemId, code: line.code, ...(line.stockPer ? { baseCode: line.baseCode, stockPer: line.stockPer, itemName: line.itemName } : {}), name: line.name, unit: line.unit, qty: line.qty, unitExcl: line.unitExcl, vatRate: line.vatRate, unitIncl: line.unitIncl, lineTotal: line.lineTotal, ...(line.lineExcl !== undefined ? { lineExcl: line.lineExcl } : {}) })),
        customer: { name: fields.name, company: fields.company, email: fields.email, phone: fields.phone },
        // `address` is het afleveradres (voor verzenden en de pakbon), `billingAddress` het factuuradres; bij ophalen is geen van beide nodig.
        address: method === 'ophalen' ? { street: '', postcode: '', city: '', country: '' }
          : fields.deliverySame ? { street: fields.street, postcode: fields.postcode, city: fields.city, country, ...(user.addressUnverified ? { unverified: true } : {}) }
            : { street: fields.deliveryStreet, postcode: fields.deliveryPostcode, city: fields.deliveryCity, country, ...(user.deliveryUnverified ? { unverified: true } : {}) },
        ...(method === 'ophalen' ? {} : { billingAddress: { street: fields.street, postcode: fields.postcode, city: fields.city, country: billingCountry, ...(user.addressUnverified ? { unverified: true } : {}) } }),
        deliverySame: method === 'ophalen' ? true : fields.deliverySame,
        shipping: { method, label: option.label, price: calculated.shipping.price, priceExcl: calculated.shipping.priceExcl, free: option.free && method !== 'ophalen', vatRate: calculated.shipping.vatRate, weightGrams: quote.weightGrams, tracking: null, eta: { text: option.leadText, min: option.lead ? option.lead.min : null, max: option.lead ? option.lead.max : null, dayType: option.lead ? option.lead.dayType : null, indicative: true } },
        ...(user.vatCheck && group !== 'zakelijk' && !guest ? { vatCheck: user.vatCheck } : {}),
        customerGroup: group, vat: group === 'zakelijk' ? { number: fields.vatNumber, shifted: calculated.shifted, ...(calculated.shifted && user.vies ? { vies: user.vies } : {}) } : null,
        note: fields.note, totals, payment: online ? 'online' : 'op rekening', consent: { terms: true, at: timestamp },
        ...(dropshipping.value ? { dropshipping: dropshipping.value } : {}),
        ...(guest ? { guest: { hash: guest.hash, sealed: guest.sealFor(id) } } : {}),
        ...(online ? { pay: { provider: 'mollie', status: 'open', id: null, ids: [], checkoutUrl: '', createdAt: timestamp, paidAt: null } } : {}),
        ...(reservedUntil ? { reservedUntil } : {}),
        // Onbetaald houdt een online bestelling de voorraad maar kort vast (B-13); de bestelling zelf blijft langer betaalbaar.
        ...(online ? { stockHoldUntil: new Date(Date.parse(timestamp) + PAY_HOLD_MINUTES * 60 * 1000).toISOString() } : {}),
        history: [{ at: timestamp, status: 'nieuw', by: fields.name }],
      };
      prepare(`INSERT INTO web_orders (id, tenant_id, number, user_id, status, customer_name, email, total, data, created_at, updated_at)
        VALUES (?, ?, ?, ?, 'nieuw', ?, ?, ?, ?, ?, ?)`)
        .run(id, tenantId, number, guest ? null : user.id, fields.company || fields.name, fields.email, totals.total, JSON.stringify(data), timestamp, timestamp);
      stock.reserveOrder(tenantId, id, stockLinesOf(cart.lines));
      return { order: shapeFull(prepare(`SELECT ${COLUMNS}, data FROM web_orders WHERE tenant_id = ? AND id = ?`).get(tenantId, id)) };
    });
  }

  /**
   * Zoekt bij offerteregels het voorraadartikel (en de verpakking) op de code en vult itemId, baseCode, stockPer en itemName in.
   * Een regel zonder code, met een onbekende code, een artikelgroep (met subartikelen), een negatief aantal of een onbekende verpakking is
   * een vrije regel (itemId leeg): die telt mee in het bedrag maar raakt de voorraad niet. Twee queries voor alle regels.
   * @param {string} tenantId Id van de omgeving.
   * @param {object[]} lines De regels (code, name, unit, qty, unitExcl, vatRate, unitIncl, lineExcl, lineTotal).
   * @returns {object[]} De bestelregels.
   */
  function resolveQuoteLines(tenantId, lines) {
    const parts = lines.map((line) => splitCartCode(String(line.code || '').trim().toUpperCase()));
    const codes = [...new Set(parts.map((part) => part.baseCode).filter(Boolean))];
    const items = codes.length ? prepare(`SELECT id, code, name, unit FROM stock_items WHERE tenant_id = ? AND is_group = 0 AND archived = 0 AND UPPER(code) IN (${codes.map(() => '?').join(', ')})`).all(tenantId, ...codes) : [];
    const itemOf = new Map(items.map((item) => [String(item.code).toUpperCase(), item]));
    // Een offerte met de oude code van een omgezet artikel (zie code-conversion.js) wijst naar het artikel met de nieuwe code.
    const missing = codes.filter((code) => !itemOf.has(code));
    const renamed = missing.length ? prepare(`SELECT UPPER(a.alias) AS alias, i.id, i.code, i.name, i.unit FROM item_aliases a JOIN stock_items i ON i.tenant_id = a.tenant_id AND i.id = a.item_id
      WHERE a.tenant_id = ? AND a.kind = 'oud' AND i.is_group = 0 AND i.archived = 0 AND UPPER(a.alias) IN (${missing.map(() => '?').join(', ')})`).all(tenantId, ...missing) : [];
    for (const row of renamed) itemOf.set(row.alias, row);
    const packagedIds = [...new Set(parts.filter((part) => part.packCode && itemOf.has(part.baseCode)).map((part) => itemOf.get(part.baseCode).id))];
    const packagings = packagedIds.length ? prepare(`SELECT item_id, code, name, factor FROM item_packagings WHERE tenant_id = ? AND active = 1 AND item_id IN (${packagedIds.map(() => '?').join(', ')})`).all(tenantId, ...packagedIds) : [];
    const packagingOf = new Map(packagings.map((row) => [`${row.item_id}|${String(row.code).toUpperCase()}`, row]));
    return lines.map((line, index) => {
      const { baseCode, packCode } = parts[index];
      const item = itemOf.get(baseCode);
      const packaging = item && packCode ? packagingOf.get(`${item.id}|${packCode}`) : null;
      const usable = item && line.qty > 0 && (!packCode || packaging);
      const base = { code: String(line.code || '').trim(), name: line.name, unit: line.unit || (item && !packaging ? item.unit : '') || 'st', qty: line.qty, unitExcl: line.unitExcl, vatRate: line.vatRate, unitIncl: line.unitIncl, lineTotal: line.lineTotal, lineExcl: line.lineExcl };
      if (!usable) return { ...base, itemId: '' };
      return { ...base, itemId: item.id, ...(packaging ? { baseCode: item.code, stockPer: Number(packaging.factor), itemName: item.name } : {}) };
    });
  }

  /**
   * Maakt een bestelling van een geaccordeerde offerte, tegen de prijzen en voorwaarden van de offerte (niet de webshopprijzen).
   * Artikelen met een bekende code reserveren voorraad (ook als die tekortschiet: de offerte is afgesproken); vrije regels niet.
   * Draait NIET in een eigen transactie: de aanroeper (quote-orders.js) legt de koppeling met de offerte in dezelfde transactie vast.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ userId: ?string, customer: object, address: object, billingAddress: ?object, deliverySame: boolean, lines: object[], totals: object, customerGroup: string, vat: ?object, paymentDays: ?number, language: string, quote: { id: string, number: string }, by: string }} spec De gegevens uit de offerte.
   * @returns {{ order: object, shortages: object[] }} De bestelling en de artikelen waarvan de vrije voorraad tekortschiet.
   */
  function createFromQuote(tenantId, spec) {
    const timestamp = currentTimestamp();
    const id = crypto.randomUUID();
    prepare('SELECT pg_advisory_xact_lock(hashtext(?)) AS locked').get(`web-orders:${tenantId}:${timestamp.slice(0, 4)}`);
    const number = nextNumber(tenantId, timestamp.slice(0, 4));
    const lines = resolveQuoteLines(tenantId, spec.lines);
    const reserved = stockLinesOf(lines.filter((line) => line.itemId));
    // Het tekort vóór het reserveren: de eigen reservering telt niet mee, en een tekort betekent dat de bestelling (deels) op backorder komt.
    if (reserved.length) lockItemIds(tenantId, lines);
    const shortages = reserved.length ? stock.shortageFor(tenantId, reserved, `order:${id}`) : [];
    const data = {
      ...(shortages.length ? { backorderSince: timestamp } : {}),
      lines, customer: spec.customer, address: spec.address, ...(spec.billingAddress ? { billingAddress: spec.billingAddress } : {}), deliverySame: spec.deliverySame,
      shipping: null, customerGroup: spec.customerGroup, vat: spec.vat, note: '', totals: spec.totals, payment: 'op rekening',
      ...(spec.paymentDays !== null && spec.paymentDays !== undefined ? { paymentDays: spec.paymentDays } : {}), language: spec.language === 'en' ? 'en' : 'nl',
      quote: spec.quote, history: [{ at: timestamp, status: 'nieuw', by: spec.by }],
    };
    prepare(`INSERT INTO web_orders (id, tenant_id, number, user_id, status, customer_name, email, total, data, created_at, updated_at)
      VALUES (?, ?, ?, ?, 'nieuw', ?, ?, ?, ?, ?, ?)`)
      .run(id, tenantId, number, spec.userId || null, spec.customer.company || spec.customer.name || spec.quote.number, spec.customer.email || '', spec.totals.total, JSON.stringify(data), timestamp, timestamp);
    if (reserved.length) stock.reserveOrder(tenantId, id, reserved);
    return { order: get(tenantId, id), shortages };
  }

  /**
   * Eén bestelling met regels.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @returns {object|null} De bestelling, of null.
   */
  function get(tenantId, id) {
    const row = prepare(`SELECT ${COLUMNS}, data FROM web_orders WHERE tenant_id = ? AND id = ?`).get(tenantId, String(id));
    return row ? shapeFull(row) : null;
  }

  /**
   * Eén bestelling van een klant (een ander account krijgt niets).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} userId Id van de klant.
   * @param {string} id Id van de bestelling.
   * @returns {object|null} De bestelling, of null.
   */
  function getForUser(tenantId, userId, id) {
    const row = prepare(`SELECT ${COLUMNS}, data FROM web_orders WHERE tenant_id = ? AND user_id = ? AND id = ?`).get(tenantId, String(userId), String(id));
    return row ? shapeFull(row) : null;
  }

  /**
   * De toegangsgegevens van een gastbestelling: de SHA-256 van het toegangstoken en het versleutelde token (voor de links in mails).
   * Staat bewust niet in de bestelling zelf, zodat ze nooit mee kunnen naar Beheer of een API-antwoord.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @returns {{ hash: string, sealed: string, createdAt: string, updatedAt: string }|null} De gegevens, of null als het geen gastbestelling is (of niet bestaat).
   */
  function guestAccessOf(tenantId, id) {
    const row = prepare('SELECT data, created_at, updated_at FROM web_orders WHERE tenant_id = ? AND id = ?').get(tenantId, String(id));
    if (!row) return null;
    const guest = JSON.parse(row.data).guest;
    return guest && guest.hash ? { hash: String(guest.hash), sealed: String(guest.sealed || ''), createdAt: row.created_at, updatedAt: row.updated_at } : null;
  }

  /**
   * Telt de bestellingen als gast met dit e-mailadres sinds een moment (bestellimiet per adres, tegen misbruik van andermans adres).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} email Het e-mailadres (kleine letters).
   * @param {string} since ISO-moment.
   * @returns {number} Het aantal bestellingen.
   */
  function countGuestSince(tenantId, email, since) {
    return Number(prepare('SELECT COUNT(*) AS n FROM web_orders WHERE tenant_id = ? AND user_id IS NULL AND email = ? AND created_at > ?').get(tenantId, String(email || '').trim().toLowerCase(), since).n) || 0;
  }

  /**
   * Telt de nieuwe, nog niet betaalde online bestellingen als gast met dit e-mailadres die nog voorraad vasthouden (plafond op wat tegelijk openstaat, B-13).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} email Het e-mailadres.
   * @returns {number} Het aantal openstaande onbetaalde gastbestellingen.
   */
  function countOpenUnpaidGuest(tenantId, email) {
    // `lower(email)` past op de index web_orders_email (tenant_id, lower(email)). Een bestelling waarvan de voorraad al is vrijgegeven telt niet meer:
    // het plafond beschermt de voorraad, en zo kan niemand met het adres van een ander diens bestellen langer dan de vasthoudtijd hinderen.
    return Number(prepare("SELECT COUNT(*) AS n FROM web_orders WHERE tenant_id = ? AND status = 'nieuw' AND user_id IS NULL AND lower(email) = ? AND data->>'payment' = 'online' AND COALESCE(data->'pay'->>'status', '') <> 'betaald' AND NOT jsonb_exists(data, 'reservationReleasedAt')")
      .get(tenantId, String(email || '').trim().toLowerCase()).n) || 0;
  }

  /**
   * Welke van deze bestellingen nog nieuw en onbetaald zijn (online). Eén query.
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} ids Id's van bestellingen.
   * @returns {string[]} De id's die nog openstaan.
   */
  function unpaidAmong(tenantId, ids) {
    const wanted = [...new Set((ids || []).map(String))].slice(0, 50);
    if (!wanted.length) return [];
    return prepare("SELECT id FROM web_orders WHERE tenant_id = ? AND id = ANY(?::uuid[]) AND status = 'nieuw' AND data->>'payment' = 'online' AND COALESCE(data->'pay'->>'status', '') <> 'betaald'")
      .all(tenantId, wanted).map((row) => row.id);
  }

  /**
   * Koppelt een gastbestelling aan een (nieuw) account, met de retouren die als gast bij die bestelling zijn aangevraagd. Alleen als de bestelling nog van niemand is; een tweede poging doet niets.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {string} userId Id van het account.
   * @returns {boolean} true als de bestelling nu aan het account hangt.
   */
  function attachToUser(tenantId, id, userId) {
    return transaction(db, () => {
      const attached = prepare('UPDATE web_orders SET user_id = ? WHERE tenant_id = ? AND id = ? AND user_id IS NULL').run(String(userId), tenantId, String(id)).changes > 0;
      // De retouren die als gast bij deze bestelling zijn aangevraagd gaan mee naar het account (T-19).
      if (attached) prepare('UPDATE web_returns SET user_id = ? WHERE tenant_id = ? AND order_id = ? AND user_id IS NULL').run(String(userId), tenantId, String(id));
      return attached;
    });
  }

  /**
   * De bestellingen van één klant, nieuwste eerst (zonder regels; het detail haalt getForUser op).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} userId Id van de klant.
   * @param {{ limit?: number, offset?: number }} [paging] Hoogstens zoveel bestellingen (standaard 25, ten hoogste 200) vanaf deze plek.
   * @returns {{ items: object[], total: number }} De bestellingen (id, nummer, status, totaal, datum) van deze pagina en het totaal aantal.
   */
  function listForUser(tenantId, userId, { limit = 25, offset = 0 } = {}) {
    const size = Math.min(200, Math.max(1, Math.floor(Number(limit)) || 25));
    const start = Math.max(0, Math.floor(Number(offset)) || 0);
    const total = Number(prepare('SELECT COUNT(*) AS n FROM web_orders WHERE tenant_id = ? AND user_id = ?').get(tenantId, String(userId)).n);
    const items = prepare(`SELECT ${COLUMNS} FROM web_orders WHERE tenant_id = ? AND user_id = ? ORDER BY created_at DESC, number DESC LIMIT ? OFFSET ?`).all(tenantId, String(userId), size, start).map(shape);
    return { items, total };
  }

  /**
   * Bestellingen voor Beheer, nieuwste eerst, met een telling per status.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ status?: string, query?: string, limit?: number, offset?: number, withLines?: boolean, archive?: string, source?: string }} [options] Filter op status en zoekterm (nummer, naam of e-mail), paginering en of de regels meekomen (export).
   * @returns {{ total: number, items: object[], counts: Object<string, number>, wordpress?: number }} Aantal, bestellingen en aantal per status.
   */
  function list(tenantId, options = {}) {
    const { status = '', query = '', limit = 50, offset = 0, withLines = false, archive = 'verberg', source = 'systeem' } = options;
    if (!withLines && (source === 'alle' || source === 'wordpress')) return listWithWordPress(tenantId, { status, query, limit, offset, archive, source });
    const plan = listQuery(tenantId, { status, query, limit, offset, withLines, archive });
    const total = Number(prepare(plan.totalSql).get(...plan.args).n);
    const rows = prepare(plan.rowsSql).all(...plan.args, plan.size, plan.start);
    const counts = plan.emptyCounts;
    for (const row of prepare(plan.countsSql).all(tenantId)) counts[row.status] = Number(row.n);
    return { total, items: rows.map((row) => (withLines ? shapeFull(row) : shape(row))), counts, wordpress: wordpressCount(tenantId) };
  }

  /**
   * Zelfde lijst als list, maar de queries lopen via de pool (db.async). De lijst met WordPress-bestellingen blijft synchroon.
   * @param {string} tenantId Id van de omgeving.
   * @param {object} [options] Zie list.
   * @returns {Promise<{ total: number, items: object[], counts: Object<string, number>, wordpress?: number }>} Zie list.
   */
  async function listAsync(tenantId, options = {}) {
    const { status = '', query = '', limit = 50, offset = 0, withLines = false, archive = 'verberg', source = 'systeem' } = options;
    if (!withLines && (source === 'alle' || source === 'wordpress')) return list(tenantId, options);
    const plan = listQuery(tenantId, { status, query, limit, offset, withLines, archive });
    const [totalRow, rows, countRows, wordpress] = await Promise.all([
      db.async.get(plan.totalSql, ...plan.args), db.async.all(plan.rowsSql, ...plan.args, plan.size, plan.start),
      db.async.all(plan.countsSql, tenantId), db.async.get('SELECT COUNT(*) AS n FROM wp_orders WHERE tenant_id = ?', tenantId)]);
    const counts = plan.emptyCounts;
    for (const row of countRows) counts[row.status] = Number(row.n);
    return { total: Number(totalRow.n), items: rows.map((row) => (withLines ? shapeFull(row) : shape(row))), counts, wordpress: Number(wordpress.n) };
  }

  /**
   * De SQL en parameters van de bestellijst (gedeeld door list en listAsync).
   * @param {string} tenantId Id van de omgeving.
   * @param {{ status: string, query: string, limit: *, offset: *, withLines: boolean, archive: string }} options De filters.
   * @returns {{ totalSql: string, rowsSql: string, countsSql: string, args: any[], size: number, start: number, emptyCounts: Object<string, number> }} De queries.
   */
  function listQuery(tenantId, { status, query, limit, offset, withLines, archive }) {
    const where = ['tenant_id = ?'];
    const args = [tenantId];
    const archiveSql = archiveClause('archived_at', archive).replace(/^ AND /, '');
    if (archiveSql) where.push(archiveSql);
    if (STATUSES[status]) { where.push('status = ?'); args.push(status); }
    const words = String(query || '').replace(/[%_\\]/g, ' ').trim().toLowerCase().slice(0, 80);
    if (words) { where.push('(lower(number) LIKE ? OR lower(customer_name) LIKE ? OR lower(email) LIKE ?)'); args.push(`%${words}%`, `%${words}%`, `%${words}%`); }
    const cap = withLines ? EXPORT_LIMIT : PAGE_LIMIT;
    const clause = where.join(' AND ');
    const payStatus = "((data)::jsonb -> 'pay' ->> 'status')";
    return {
      totalSql: `SELECT COUNT(*) AS n FROM web_orders WHERE ${clause}`,
      rowsSql: `SELECT ${COLUMNS}${withLines ? ', data' : `, ${payStatus} AS pay_status`} FROM web_orders WHERE ${clause} ORDER BY created_at DESC, number DESC LIMIT ? OFFSET ?`,
      countsSql: `SELECT status, COUNT(*) AS n FROM web_orders WHERE tenant_id = ?${archiveClause('archived_at', archive)} GROUP BY status`,
      args,
      size: Math.min(cap, Math.max(1, Math.floor(Number(limit)) || 50)),
      start: Math.max(0, Math.floor(Number(offset)) || 0),
      emptyCounts: Object.fromEntries(Object.keys(STATUSES).map((key) => [key, 0])),
    };
  }

  /**
   * Het aantal WordPress-bestellingen van een omgeving (voor de telregel).
   * @param {string} tenantId Id van de omgeving.
   * @returns {number} Aantal opgehaalde WordPress-bestellingen.
   */
  const wordpressCount = (tenantId) => Number(prepare('SELECT COUNT(*) AS n FROM wp_orders WHERE tenant_id = ?').get(tenantId).n);

  /**
   * De lijst met ook de (alleen lezen) WordPress-bestellingen: beide bronnen op tijd gesorteerd, met bronfilter, statusfilter (`wp-<status>` voor WordPress) en zoekterm.
   * WordPress-bestellingen hebben geen archief: ze staan in 'verberg' en 'toon', niet in 'alleen'.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ status: string, query: string, limit: *, offset: *, archive: string, source: string }} options De filters.
   * @returns {{ total: number, items: object[], counts: Object<string, number>, wordpress: number }} Zoals list(), met bij elke bestelling `source` (`systeem` of `wordpress`).
   */
  function listWithWordPress(tenantId, { status, query, limit, offset, archive, source }) {
    const words = String(query || '').replace(/[%_\\]/g, ' ').trim().toLowerCase().slice(0, 80);
    // Het nummer staat in de lijst als WP-1005; zoeken op die vorm moet ook werken.
    const wpWords = words.replace(/^wp-/, '');
    const wpStatus = String(status || '').startsWith('wp-') ? String(status).slice(3) : '';
    const systemWhere = ['1 = 1'];
    const systemArgs = [];
    const wpWhere = ['1 = 1'];
    const wpArgs = [];
    const archiveSql = archiveClause('archived_at', archive).replace(/^ AND /, '');
    if (archiveSql) systemWhere.push(archiveSql);
    if (words) {
      systemWhere.push('(lower(number) LIKE ? OR lower(customer_name) LIKE ? OR lower(email) LIKE ?)'); systemArgs.push(`%${words}%`, `%${words}%`, `%${words}%`);
      wpWhere.push('(lower(number) LIKE ? OR lower(customer_name) LIKE ? OR lower(email) LIKE ?)'); wpArgs.push(`%${wpWords}%`, `%${words}%`, `%${words}%`);
    }
    if (STATUSES[status]) { systemWhere.push('status = ?'); systemArgs.push(status); wpWhere.push('1 = 0'); }
    else if (wpStatus) { wpWhere.push('status = ?'); wpArgs.push(wpStatus); systemWhere.push('1 = 0'); }
    if (source === 'wordpress') systemWhere.push('1 = 0');
    if (archive === 'alleen') wpWhere.push('1 = 0');
    const size = Math.min(PAGE_LIMIT, Math.max(1, Math.floor(Number(limit)) || 50));
    const start = Math.max(0, Math.floor(Number(offset)) || 0);
    const payStatus = "((data)::jsonb -> 'pay' ->> 'status')";
    const merged = `SELECT id::text AS id, number, user_id::text AS user_id, status, customer_name, email, total, created_at AS at, updated_at, ${payStatus} AS pay_status, 'systeem' AS source FROM web_orders WHERE tenant_id = ? AND ${systemWhere.join(' AND ')}
      UNION ALL SELECT id::text, number, NULL, 'wp-' || status, customer_name, email, total, ordered_at, NULL, NULL, 'wordpress' FROM wp_orders WHERE tenant_id = ? AND ${wpWhere.join(' AND ')}`;
    const args = [tenantId, ...systemArgs, tenantId, ...wpArgs];
    const total = Number(prepare(`SELECT COUNT(*) AS n FROM (${merged}) AS combined`).get(...args).n);
    const rows = prepare(`SELECT id, number, user_id, status, customer_name, email, total, at, updated_at, pay_status, source FROM (${merged}) AS combined ORDER BY at DESC, number DESC LIMIT ? OFFSET ?`).all(...args, size, start);
    const counts = Object.fromEntries(Object.keys(STATUSES).map((key) => [key, 0]));
    for (const row of prepare(`SELECT status, COUNT(*) AS n FROM web_orders WHERE tenant_id = ?${archiveClause('archived_at', archive)} GROUP BY status`).all(tenantId)) counts[row.status] = Number(row.n);
    const items = rows.map((row) => (row.source === 'wordpress'
      ? { id: row.id, number: `WP-${row.number}`, source: 'wordpress', status: row.status, statusLabel: WP_STATUSES[row.status.slice(3)] || row.status.slice(3), customerName: row.customer_name, email: row.email, total: Number(row.total), createdAt: new Date(row.at).toISOString() }
      : { ...shape({ ...row, created_at: row.at }), source: 'systeem' }));
    return { total, items, counts, wordpress: wordpressCount(tenantId) };
  }

  /**
   * Eén WordPress-bestelling met zijn regels, alleen lezen.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de rij in `wp_orders`.
   * @returns {?object} De bestelling met `lines` (naam, sku, aantal, gekoppeld artikel), of null.
   */
  function getWordPress(tenantId, id) {
    const row = prepare('SELECT id, wp_order_id, number, status, ordered_at, customer_name, company, email, phone, total, payment_title FROM wp_orders WHERE tenant_id = ? AND id::text = ?').get(tenantId, String(id || ''));
    if (!row) return null;
    const lines = prepare(`SELECT l.name, l.sku, l.qty, i.code AS item_code FROM wp_order_lines l LEFT JOIN stock_items i ON i.id = l.item_id AND i.tenant_id = l.tenant_id
      WHERE l.tenant_id = ? AND l.wp_order_id = ? ORDER BY l.wp_line_id`).all(tenantId, row.wp_order_id);
    return {
      id: row.id, source: 'wordpress', number: `WP-${row.number}`, status: row.status, statusLabel: WP_STATUSES[row.status] || row.status, createdAt: new Date(row.ordered_at).toISOString(),
      customerName: row.customer_name, company: row.company, email: row.email, phone: row.phone, total: Number(row.total), paymentTitle: row.payment_title,
      lines: lines.map((line) => ({ name: line.name, sku: line.sku, qty: Number(line.qty), itemCode: line.item_code || '' })),
    };
  }

  /**
   * Of een bestelling klaar is om te picken: status Nieuw, bij online betalen al betaald en bij dropshipping met de pakbon van de klant erbij.
   * @param {object} order De bestelling (status, payment, pay, dropshipping).
   * @returns {boolean} True als hij nu gepickt en verzonden kan worden.
   */
  const pickable = (order) => order.status === 'nieuw' && (order.payment !== 'online' || !!(order.pay && order.pay.status === 'betaald'))
    && !(order.dropshipping && !order.dropshipping.slip);

  /**
   * De bestellingen die gepickt moeten worden (Te picken): status Nieuw, bij online betalen alleen de betaalde, oudste eerst.
   * @param {string} tenantId Id van de omgeving.
   * @param {number} [limit] Hoogstens zoveel bestellingen (standaard 200).
   * @returns {{ items: object[], waitingForSlip: { id: string, number: string }[], waitingForStock: { id: string, number: string }[], truncated: boolean }} De bestellingen met regels, adres, verzending en leverstatus (`fulfilment`), de dropshippingbestellingen die nog op de pakbon van de klant wachten, de bestellingen die op voorraad wachten, en of er meer waren dan `limit` (dan ontbreken de nieuwste).
   */
  function listToPick(tenantId, limit = PAGE_LIMIT) {
    const { sql, size } = toPickQuery(limit);
    const rows = prepare(sql).all(tenantId, size + 1);
    const { shaped, waitingForSlip, candidates } = toPickCandidates(rows, size);
    return finishToPick(tenantId, rows, size, shaped, waitingForSlip, candidates, candidates.length ? fulfilment.plan(tenantId, candidates) : new Map());
  }

  /**
   * Zoals `listToPick`, maar de queries (bestellingen en voorraadgegevens) lopen via de pool.
   * @param {string} tenantId Id van de omgeving.
   * @param {number} [limit] Hoogstens zoveel bestellingen (standaard 200).
   * @returns {Promise<{ items: object[], waitingForSlip: { id: string, number: string }[], waitingForStock: { id: string, number: string }[], truncated: boolean }>} Hetzelfde als `listToPick`.
   */
  async function listToPickAsync(tenantId, limit = PAGE_LIMIT) {
    const { sql, size } = toPickQuery(limit);
    const rows = await db.async.all(sql, tenantId, size + 1);
    const { shaped, waitingForSlip, candidates } = toPickCandidates(rows, size);
    return finishToPick(tenantId, rows, size, shaped, waitingForSlip, candidates, candidates.length ? await fulfilment.planAsync(tenantId, candidates) : new Map());
  }

  /**
   * De query voor Te picken: status Nieuw, online alleen betaald, oudste eerst.
   * @param {number} limit Gevraagde limiet.
   * @returns {{ sql: string, size: number }} De query (parameters: omgeving, size + 1) en de gebruikte limiet.
   */
  function toPickQuery(limit) {
    // Online bestellingen alleen als ze betaald zijn: in SQL, zodat onbetaalde de lijst niet vullen of de limiet opeten.
    const payment = "((data)::jsonb ->> 'payment')";
    const payStatus = "((data)::jsonb -> 'pay' ->> 'status')";
    return {
      sql: `SELECT ${COLUMNS}, data FROM web_orders WHERE tenant_id = ? AND status = 'nieuw' AND (COALESCE(${payment}, 'op rekening') <> 'online' OR ${payStatus} = 'betaald') ORDER BY created_at ASC, number ASC LIMIT ?`,
      size: Math.min(limit, EXPORT_LIMIT),
    };
  }

  /**
   * Maakt van de rijen van Te picken de bestellingen en bepaalt welke gepickt kunnen worden.
   * @param {object[]} rows De rijen (hoogstens size + 1).
   * @param {number} size De limiet.
   * @returns {{ shaped: object[], waitingForSlip: { id: string, number: string }[], candidates: object[] }} Alle bestellingen, de dropshipping-wachtenden en de kandidaten.
   */
  function toPickCandidates(rows, size) {
    const shaped = rows.slice(0, size).map(shapeFull);
    // Dropshipping zonder pakbon van de klant staat niet in de lijst, maar wordt wel gemeld (anders lijkt de bestelling zoek).
    const waitingForSlip = shaped.filter((order) => order.status === 'nieuw' && order.dropshipping && !order.dropshipping.slip).map((order) => ({ id: order.id, number: order.number }));
    // Alleen wat er nu uit het magazijn gehaald kan worden: bij een tekort wacht de bestelling (of gaat een deel mee als deellevering is toegestaan).
    return { shaped, waitingForSlip, candidates: shaped.filter(pickable) };
  }

  /**
   * Zet de leverstatus bij de kandidaten en splitst in te picken en wachtend op voorraad.
   * @param {string} tenantId Id van de omgeving.
   * @param {object[]} rows De rijen van de query.
   * @param {number} size De limiet.
   * @param {object[]} shaped Alle bestellingen.
   * @param {{ id: string, number: string }[]} waitingForSlip Wachtend op de pakbon van de klant.
   * @param {object[]} candidates De kandidaten.
   * @param {Map<string, any>} plans De leverstatus per bestelling.
   * @returns {{ items: object[], waitingForSlip: object[], waitingForStock: object[], truncated: boolean }} De uitkomst van Te picken.
   */
  function finishToPick(tenantId, rows, size, shaped, waitingForSlip, candidates, plans) {
    rememberBackorders(tenantId, candidates.map((order) => ({ ...order, fulfilment: plans.get(order.id) })));
    const items = candidates.filter((order) => plans.get(order.id).canShip).map((order) => ({ ...order, fulfilment: plans.get(order.id) }));
    const waitingForStock = candidates.filter((order) => !plans.get(order.id).canShip).map((order) => ({ id: order.id, number: order.number }));
    return { items, waitingForSlip, waitingForStock, truncated: rows.length > size };
  }

  /**
   * De binnengekomen bestellingen die nog niet verwerkt (verzonden) zijn, voor het dashboard: status Nieuw, bij online betalen alleen de betaalde (een onbetaalde bestelling is nog geen order), oudste eerst. Zonder regels en zonder voorraadcontrole, dus goedkoop.
   * @param {string} tenantId Id van de omgeving.
   * @param {number} [limit] Hoogstens zoveel bestellingen in de lijst (standaard 5, ten hoogste 20).
   * @returns {Promise<{ total: number, items: { id: string, number: string, customerName: string, total: number, createdAt: string, payment: string }[] }>} Het totale aantal en de oudste bestellingen.
   */
  async function listUnprocessed(tenantId, limit = 5) {
    const payment = "((data)::jsonb ->> 'payment')";
    const payStatus = "((data)::jsonb -> 'pay' ->> 'status')";
    const unprocessed = `status = 'nieuw' AND (COALESCE(${payment}, 'op rekening') <> 'online' OR ${payStatus} = 'betaald')`;
    const size = Math.min(20, Math.max(1, Math.floor(Number(limit)) || 5));
    const [counted, rows] = await Promise.all([
      db.async.get(`SELECT COUNT(*) AS n FROM web_orders WHERE tenant_id = ? AND ${unprocessed}`, tenantId),
      db.async.all(`SELECT id, number, customer_name, total, created_at, COALESCE(${payment}, 'op rekening') AS payment FROM web_orders WHERE tenant_id = ? AND ${unprocessed} ORDER BY created_at ASC, number ASC LIMIT ?`, tenantId, size),
    ]);
    return {
      total: Number(counted.n),
      items: rows.map((row) => ({ id: row.id, number: row.number, customerName: row.customer_name, total: Number(row.total), createdAt: row.created_at, payment: row.payment })),
    };
  }

  /**
   * Meerdere bestellingen in één query (voor de pakbonnen), in de volgorde van de ids; onbekende ids (of van een andere omgeving) ontbreken.
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} ids De ids.
   * @returns {object[]} De bestellingen met regels, adres en verzending.
   */
  function getMany(tenantId, ids) {
    const wanted = Array.from(new Set(ids.map(String)));
    if (!wanted.length) return [];
    const rows = prepare(`SELECT ${COLUMNS}, data FROM web_orders WHERE tenant_id = ? AND id IN (${wanted.map(() => '?').join(', ')})`).all(tenantId, ...wanted);
    const byId = new Map(rows.map((row) => [row.id, shapeFull(row)]));
    return wanted.map((id) => byId.get(id)).filter(Boolean);
  }

  /**
   * Legt vast dat de pakbonnen van de bestellingen zijn afgedrukt (`data.packingSlip`: moment en hoe vaak; de naam van wie afdrukte staat in het auditlogboek, niet hier, want de bestelling gaat ook naar de klant), alles of niets in één transactie.
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} ids Ids van de bestellingen (onbekende of van een andere omgeving worden overgeslagen).
   * @returns {void}
   */
  function markPackingSlipsPrinted(tenantId, ids) {
    const wanted = Array.from(new Set(ids.map(String)));
    if (!wanted.length) return;
    const timestamp = currentTimestamp();
    transaction(db, () => {
      const rows = prepare(`SELECT id, data FROM web_orders WHERE tenant_id = ? AND id IN (${wanted.map(() => '?').join(', ')}) FOR UPDATE`).all(tenantId, ...wanted);
      for (const row of rows) {
        const data = JSON.parse(row.data);
        data.packingSlip = { printedAt: timestamp, count: (Number(data.packingSlip && data.packingSlip.count) || 0) + 1 };
        prepare('UPDATE web_orders SET data = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(data), tenantId, row.id);
      }
    });
  }

  /**
   * Zet een bestelling op een nieuwe status. Verzonden boekt de artikelen af
   * van de voorraad, Geannuleerd laat de reservering vervallen.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {string} status De nieuwe status.
   * @param {{ id: string, display_name?: string }|null} user Wie de status wijzigt.
   * @param {{ trackingCode?: string }} [options] Bij Verzonden: de volgcode van DPD (leeg mag).
   * @returns {{ order?: object, error?: string, status?: number }} De bijgewerkte bestelling of een foutmelding.
   */
  function setStatus(tenantId, id, status, user, { trackingCode = '' } = {}) {
    const out = changeStatus(tenantId, id, status, user, { trackingCode });
    if (out.order && status === 'verzonden') {
      for (const hook of shippedHooks) {
        try { Promise.resolve(hook(tenantId, out.order, user)).catch((error) => console.warn(`Na verzenden: ${error.message}`)); } catch (error) { console.warn(`Na verzenden: ${error.message}`); }
      }
    }
    if (out.order && status === 'geannuleerd') {
      for (const hook of cancelledHooks) {
        try { Promise.resolve(hook(tenantId, out.order, user)).catch((error) => console.warn(`Na annuleren: ${error.message}`)); } catch (error) { console.warn(`Na annuleren: ${error.message}`); }
      }
    }
    return out;
  }

  /**
   * Voegt de leverstatus (`fulfilment`: per regel besteld, geleverd, nu leverbaar en backorder met de verwachte datum) toe aan open bestellingen.
   * Andere bestellingen krijgen geen leverstatus.
   * @param {string} tenantId Id van de omgeving.
   * @param {object[]} list De bestellingen (shapeFull).
   * @returns {object[]} Dezelfde bestellingen met `fulfilment` (alleen bij status Nieuw).
   */
  function withFulfilment(tenantId, list) {
    const open = list.filter((order) => order.status === 'nieuw');
    const plans = open.length ? fulfilment.plan(tenantId, open) : new Map();
    return list.map((order) => (plans.has(order.id) ? { ...order, fulfilment: plans.get(order.id) } : order));
  }

  /**
   * Eén bestelling met regels en leverstatus (voor het detail in Beheer).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @returns {object|null} De bestelling, of null.
   */
  function getDetailed(tenantId, id) {
    const order = get(tenantId, id);
    return order ? withFulfilment(tenantId, [order])[0] : null;
  }

  /**
   * Controleert de gevraagde delen van een zending tegen de leverstatus.
   * @param {object} order De bestelling (shapeFull).
   * @param {{ lines: object[] }} plan De leverstatus van de bestelling (fulfilment.plan).
   * @param {*} parts Lijst { index, qty }, of null voor alles wat nu leverbaar is.
   * @param {boolean} ignoreStock Of ook meer dan de nu leverbare hoeveelheid mag (er ligt fysiek meer dan de voorraadstand zegt).
   * @returns {{ wanted?: { index: number, qty: number }[], error?: string }} De geldige delen, of een foutmelding.
   */
  function checkParts(order, plan, parts, ignoreStock) {
    if (parts === null || parts === undefined) {
      return { wanted: plan.lines.filter((entry) => entry.ready > 0).map((entry) => ({ index: entry.index, qty: entry.ready })) };
    }
    if (!Array.isArray(parts) || parts.length > MAX_LINES) return { error: 'Geef de te verzenden regels op.' };
    const seen = new Set();
    const wanted = [];
    for (const part of parts) {
      const index = part && Number(part.index);
      const qty = part && Number(part.qty);
      if (!Number.isInteger(index) || index < 0 || index >= order.lines.length || seen.has(index) || !Number.isFinite(qty) || qty < 0) return { error: 'Ongeldige regel of ongeldig aantal.' };
      seen.add(index);
      const entry = plan.lines[index];
      const line = order.lines[index];
      if (qty > entry.remaining + 0.0005) return { error: `Van ${line.name} moet nog ${entry.remaining} geleverd worden, niet ${qty}.` };
      if (Number(line.stockPer) > 1 && !Number.isInteger(qty)) return { error: `${line.name} wordt in hele ${line.unit || 'verpakkingen'} geleverd.` };
      if (qty > entry.ready + 0.0005 && !ignoreStock) return { error: `Van ${line.name} is nu maar ${entry.ready} leverbaar.` };
      if (qty > 0) wanted.push({ index, qty: Math.round(qty * 1000) / 1000 });
    }
    return { wanted };
  }

  /**
   * Verzendt (een deel van) een bestelling: de gekozen regels gaan van de voorraad, de rest blijft op backorder. Zijn alle regels geleverd,
   * dan wordt de bestelling Verzonden (factuur en verzendmail volgen); anders blijft hij Nieuw en volgt een mail over de deellevering.
   * Alles of niets in één transactie.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {{ index: number, qty: number }[]|null} parts De regels en aantallen (in de eenheid van de orderregel); null = alles wat nu leverbaar is. Een minder gepickt aantal laat het verschil op backorder staan.
   * @param {object|null} user Wie verzendt.
   * @param {{ trackingCode?: string, ignoreStock?: boolean, expectedShipments?: number, reasons?: { index: number, reason: string, actualStock?: number }[] }} [options] De volgcode van DPD (leeg mag), of meer dan de nu leverbare hoeveelheid mag en het aantal zendingen dat de aanroeper kent (orderpick: is er intussen verzonden, dan 409 `changed` en gebeurt er niets). `reasons`: per regel die minder dan het restant krijgt de reden van de backorder (`BACKORDER_REASONS`); bij `voorraad_klopte_niet` hoort het werkelijke aantal op voorraad (`actualStock`, basiseenheid), dat vóór het verzenden als voorraadcorrectie met verwijzing naar de bestelling wordt geboekt. Alles gaat in dezelfde transactie en wordt bij de bestelling gelogd (`backorderLog`).
   * @returns {{ order?: object, shipment?: object, complete?: boolean, error?: string, code?: string, status?: number }} De bijgewerkte bestelling, de zending en of alles geleverd is, of een foutmelding.
   */
  function ship(tenantId, id, parts, user, options = {}) {
    try {
      return shipOnce(tenantId, id, parts, user, options);
    } catch (error) {
      // Een mislukte controle ná een voorraadcorrectie draait de hele transactie terug: er blijft niets half geboekt.
      if (error && error.shipError) return error.shipError;
      throw error;
    }
  }

  /**
   * Controleert de redenen van een backorder tegen de gevraagde delen.
   * @param {*} reasons Lijst { index, reason, actualStock } of niets.
   * @param {*} parts De gevraagde delen van `ship` (een reden mag alleen bij een regel in die lijst).
   * @returns {{ list?: { index: number, reason: string, actualStock: ?number }[], error?: string }} De geldige redenen (leeg zonder redenen) of een foutmelding.
   */
  function checkReasons(reasons, parts) {
    if (reasons === null || reasons === undefined) return { list: [] };
    if (!Array.isArray(reasons) || reasons.length > MAX_LINES || !Array.isArray(parts)) return { error: 'Een reden voor de backorder hoort bij een gekozen regel.' };
    const seen = new Set();
    const list = [];
    for (const entry of reasons) {
      const index = entry && Number(entry.index);
      const reason = entry && String(entry.reason || '');
      if (!Number.isInteger(index) || seen.has(index) || !Object.hasOwn(BACKORDER_REASONS, reason) || !parts.some((part) => part && Number(part.index) === index)) return { error: 'Ongeldige regel of reden voor de backorder.' };
      seen.add(index);
      const actual = entry.actualStock === undefined || entry.actualStock === null || entry.actualStock === '' ? null : Number(entry.actualStock);
      if (reason === 'voorraad_klopte_niet' && (actual === null || !Number.isFinite(actual) || actual < 0)) return { error: 'Vul bij "Voorraad klopte niet" het werkelijke aantal op voorraad in.' };
      list.push({ index, reason, actualStock: reason === 'voorraad_klopte_niet' ? Math.round(actual * 1000) / 1000 : null });
    }
    return { list };
  }

  /**
   * De eigenlijke verzending van `ship` (een fout met `shipError` na een voorraadcorrectie rolt de transactie terug).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {{ index: number, qty: number }[]|null} parts De regels en aantallen.
   * @param {object|null} user Wie verzendt.
   * @param {{ trackingCode?: string, ignoreStock?: boolean, expectedShipments?: number, reasons?: object[] }} options Zie `ship`.
   * @returns {object} Zie `ship`.
   */
  function shipOnce(tenantId, id, parts, user, { trackingCode = '', ignoreStock = false, expectedShipments = null, reasons = null } = {}) {
    const checkedReasons = checkReasons(reasons, parts);
    if (checkedReasons.error) return { error: checkedReasons.error, status: 400 };
    const tracking = String(trackingCode || '').trim() ? Shipping.trackingOf(trackingCode) : null;
    if (String(trackingCode || '').trim() && !tracking) return { error: 'Ongeldige volgcode (6 tot 40 letters, cijfers of streepjes).', status: 400 };
    const out = transaction(db, () => {
      const row = readForUpdate(tenantId, id, `${COLUMNS}, data`);
      if (!row) return { error: 'Bestelling niet gevonden.', status: 404 };
      if (row.status !== 'nieuw') return { error: `Een bestelling met status ${STATUSES[row.status]} kan niet meer verzonden worden.`, status: 409 };
      const data = JSON.parse(row.data);
      if (data.payment === 'online' && !(data.pay && data.pay.status === 'betaald')) return { error: 'Deze bestelling is nog niet betaald: verzenden kan pas na de betaling.', status: 409 };
      if (expectedShipments !== null && (Array.isArray(data.shipments) ? data.shipments.length : 0) !== expectedShipments) return { error: 'Deze bestelling is intussen al (deels) verzonden of aangepast. Ververs de bestelling.', code: 'changed', status: 409 };
      // Rijsloten op id: tot het einde van de transactie kan niemand deze voorraad reserveren of afboeken.
      lockItemIds(tenantId, data.lines);
      const timestamp = currentTimestamp();
      const by = user ? user.display_name || user.displayName || '' : '';
      // Een backorder-reden hoort bij een regel die minder krijgt dan er nog te leveren is; bij "voorraad klopte niet" gaat de voorraad eerst naar het werkelijke aantal.
      const reasonLog = [];
      /**
       * Geeft een fout terug; na een voorraadcorrectie wordt hij gegooid zodat de transactie terugdraait.
       * @param {object} failure De foutuitkomst van ship.
       * @returns {object} De foutuitkomst (alleen zonder correctie).
       */
      const fail = (failure) => {
        if (reasonLog.some((entry) => entry.stockBefore !== undefined)) throw Object.assign(new Error(failure.error), { shipError: failure });
        return failure;
      };
      for (const entry of checkedReasons.list) {
        const line = data.lines[entry.index];
        const wantedQty = Number(parts.find((part) => Number(part.index) === entry.index).qty) || 0;
        if (!line || wantedQty >= remainingOf(line) - 0.0005) return fail({ error: 'Een reden voor de backorder hoort bij een regel die minder dan het restant krijgt.', status: 400 });
        let stockBefore = null;
        if (entry.reason === 'voorraad_klopte_niet') {
          if (!line.itemId) return fail({ error: `${line.name} heeft geen voorraadartikel: er valt niets te corrigeren.`, status: 400 });
          const item = prepare('SELECT on_hand FROM stock_items WHERE tenant_id = ? AND id = ?').get(tenantId, line.itemId);
          if (!item) return fail({ error: `Het artikel van ${line.name} bestaat niet meer.`, status: 409 });
          stockBefore = Number(item.on_hand);
          const delta = Math.round((entry.actualStock - stockBefore) * 1000) / 1000;
          if (delta) stock.book(tenantId, line.itemId, delta, { kind: 'correctie', source: `bestelling:${row.number}`, note: `Voorraadcorrectie bij bestelling ${row.number}: voorraad klopte niet (was ${stockBefore}, werkelijk ${entry.actualStock})`, user });
        }
        reasonLog.push({ at: timestamp, by, index: entry.index, code: line.code || '', name: line.name || '', reason: entry.reason, reasonLabel: BACKORDER_REASONS[entry.reason], ...(stockBefore !== null ? { stockBefore, stockAfter: entry.actualStock } : {}) });
      }
      const order = shapeFull(row);
      const plan = fulfilment.plan(tenantId, [order]).get(order.id);
      const checked = checkParts(order, plan, parts, ignoreStock);
      if (checked.error) return fail({ error: checked.error, status: 400 });
      if (!checked.wanted.length) return fail({ error: 'Er is niets om te verzenden: er is nu niets leverbaar.', code: 'nothing_to_ship', status: 409 });
      const shippedNow = new Map(checked.wanted.map((entry) => [entry.index, entry.qty]));
      const afterLines = data.lines.map((line, index) => ({ ...line, shippedQty: Math.round(((Number(line.shippedQty) || 0) + (shippedNow.get(index) || 0)) * 1000) / 1000 }));
      const rest = afterLines.map((line) => ({ ...line, qty: remainingOf(line) })).filter((line) => line.qty > 0);
      const complete = rest.length === 0;
      if (!complete && data.allowPartial === false) return fail({ error: 'Deellevering is niet toegestaan voor deze bestelling: verzend alle regels in één keer, of sta deellevering toe.', code: 'partial_not_allowed', status: 409 });
      const sentLines = checked.wanted.map((entry) => ({ ...data.lines[entry.index], qty: entry.qty })).filter((line) => line.itemId);
      stock.issueOrderPart(tenantId, { id: row.id, number: row.number }, stockLinesOf(sentLines), stockLinesOf(rest.filter((line) => line.itemId)), user, { keepReservation: !data.reservationReleasedAt });
      data.lines = afterLines;
      const shipment = { id: crypto.randomUUID(), at: timestamp, by, lines: checked.wanted, ...(tracking && data.shipping && data.shipping.method === 'dpd' ? { tracking: tracking.code } : {}) };
      data.shipments = [...(Array.isArray(data.shipments) ? data.shipments : []), shipment];
      if (tracking && data.shipping && data.shipping.method === 'dpd') data.shipping.tracking = tracking;
      if (complete && !tracking && data.shipping && data.shipping.method === 'dpd' && !data.shipping.tracking) {
        // De laatste zending sluit de bestelling af: een volgcode van een eerder gemaakt label (orderpick) gaat dan bij de bestelling, voor de verzendmail.
        const labelled = data.shipments.map((entry) => (entry.label ? Shipping.trackingOf(entry.label.trackingCode) : null)).find(Boolean);
        if (labelled) data.shipping.tracking = labelled;
      }
      delete data.backorderReadyAt;
      if (complete) delete data.backorderSince; else data.backorderSince = data.backorderSince || timestamp;
      data.history.push({ at: timestamp, status: complete ? 'verzonden' : 'nieuw', by, ...(complete ? {} : { note: 'Deellevering verzonden; de rest staat op backorder' }) });
      if (reasonLog.length) data.backorderLog = [...(Array.isArray(data.backorderLog) ? data.backorderLog : []), ...reasonLog.map((entry) => ({ ...entry, shipmentId: shipment.id, qty: remainingOf(afterLines[entry.index]) }))];
      prepare('UPDATE web_orders SET status = ?, data = ?, updated_at = ? WHERE tenant_id = ? AND id = ?').run(complete ? 'verzonden' : 'nieuw', JSON.stringify(data), timestamp, tenantId, row.id);
      return { shipment, complete };
    });
    if (out.error) return out;
    const order = getDetailed(tenantId, id);
    const hooks = out.complete ? shippedHooks : partialHooks;
    for (const hook of hooks) {
      try { Promise.resolve(out.complete ? hook(tenantId, order, user) : hook(tenantId, order, out.shipment, user)).catch((error) => console.warn(`Na verzenden: ${error.message}`)); } catch (error) { console.warn(`Na verzenden: ${error.message}`); }
    }
    return { order, shipment: out.shipment, complete: out.complete };
  }

  /**
   * Legt vast dat voor een zending een verzendlabel is gemaakt (`shipment.label` {at, trackingCode}), zodat er nooit een tweede label
   * voor dezelfde zending wordt gemaakt. Een tweede aanroep voor dezelfde zending verandert niets.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {string} shipmentId Id van de zending.
   * @param {string} trackingCode De volgcode van het label (mag leeg).
   * @returns {{ recorded?: boolean, existing?: { at: string, trackingCode: string }, error?: string, status?: number }} `recorded` bij het eerste label, `existing` als er al een was.
   */
  function recordShipmentLabel(tenantId, id, shipmentId, trackingCode) {
    return transaction(db, () => {
      const row = readForUpdate(tenantId, id, 'status, data');
      if (!row) return { error: 'Bestelling niet gevonden.', status: 404 };
      const data = JSON.parse(row.data);
      const shipment = (data.shipments || []).find((entry) => entry.id === shipmentId);
      if (!shipment) return { error: 'Zending niet gevonden.', status: 404 };
      if (shipment.label) return { existing: shipment.label };
      shipment.label = { at: currentTimestamp(), trackingCode: String(trackingCode || '') };
      prepare('UPDATE web_orders SET data = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(data), tenantId, id);
      return { recorded: true };
    });
  }

  /**
   * Zet Deellevering toestaan aan of uit voor een open bestelling.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {boolean} allow Of een deel mag worden verzonden terwijl de rest op backorder staat.
   * @returns {{ order?: object, error?: string, status?: number }} De bijgewerkte bestelling of een foutmelding.
   */
  function setAllowPartial(tenantId, id, allow) {
    return transaction(db, () => {
      const row = readForUpdate(tenantId, id, `${COLUMNS}, data`);
      if (!row) return { error: 'Bestelling niet gevonden.', status: 404 };
      if (row.status !== 'nieuw') return { error: 'Alleen bij een nieuwe bestelling kan deellevering nog worden aangepast.', status: 409 };
      const data = JSON.parse(row.data);
      data.allowPartial = Boolean(allow);
      prepare('UPDATE web_orders SET data = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(data), tenantId, row.id);
      return { order: getDetailed(tenantId, row.id) };
    });
  }

  /**
   * Onthoudt (`backorderSince`) welke open bestellingen nu een backorder hebben, ook als die door een telverschil is ontstaan,
   * zodat een latere ontvangst ze kan markeren. Schrijft alleen voor bestellingen waar het nog niet staat.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ id: string, backorderSince: ?string, fulfilment: { backorder: boolean } }[]} list De bestellingen met leverstatus.
   * @returns {void}
   */
  function rememberBackorders(tenantId, list) {
    const timestamp = currentTimestamp();
    for (const order of list.filter((entry) => entry.fulfilment && entry.fulfilment.backorder && !entry.backorderSince)) {
      transaction(db, () => {
        const row = readForUpdate(tenantId, order.id, 'status, data');
        if (!row || row.status !== 'nieuw') return;
        const data = JSON.parse(row.data);
        if (data.backorderSince) return;
        data.backorderSince = timestamp;
        prepare('UPDATE web_orders SET data = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(data), tenantId, order.id);
      });
    }
  }

  /**
   * Alle open bestellingen met een backorder (een regel die niet volledig leverbaar is, of waarvan al een deel is verzonden), oudste eerst.
   * @param {string} tenantId Id van de omgeving.
   * @returns {{ items: object[], truncated: boolean }} De bestellingen met leverstatus (online bestellingen alleen als ze betaald zijn) en of er meer waren dan de limiet.
   */
  function listBackorders(tenantId) {
    const { sql } = backorderQuery();
    const rows = prepare(sql).all(tenantId, EXPORT_LIMIT + 1);
    const shaped = rows.slice(0, EXPORT_LIMIT).map(shapeFull);
    return backorderResult(tenantId, rows, shaped, fulfilment.plan(tenantId, shaped));
  }

  /**
   * Zoals `listBackorders`, maar de queries lopen via de pool.
   * @param {string} tenantId Id van de omgeving.
   * @returns {Promise<{ items: object[], truncated: boolean }>} Hetzelfde als `listBackorders`.
   */
  async function listBackordersAsync(tenantId) {
    const { sql } = backorderQuery();
    const rows = await db.async.all(sql, tenantId, EXPORT_LIMIT + 1);
    const shaped = rows.slice(0, EXPORT_LIMIT).map(shapeFull);
    return backorderResult(tenantId, rows, shaped, await fulfilment.planAsync(tenantId, shaped));
  }

  /**
   * De query voor backorders: open bestellingen, online alleen betaald, oudste eerst (parameters: omgeving, limiet).
   * @returns {{ sql: string }} De query.
   */
  function backorderQuery() {
    const payment = "((data)::jsonb ->> 'payment')";
    const payStatus = "((data)::jsonb -> 'pay' ->> 'status')";
    return { sql: `SELECT ${COLUMNS}, data FROM web_orders WHERE tenant_id = ? AND status = 'nieuw' AND (COALESCE(${payment}, 'op rekening') <> 'online' OR ${payStatus} = 'betaald') ORDER BY created_at ASC, number ASC LIMIT ?` };
  }

  /**
   * Zet de backorders om naar het openstaande aantal per artikel (basiseenheid), met de bestellingen waar het bij hoort.
   * Een bestelling waarvan de reservering is vervallen telt niet mee (die houdt de voorraad niet meer vast).
   * @param {{ items: object[] }} backorders De uitkomst van `listBackorders`.
   * @returns {Map<string, { qty: number, orders: { number: string, qty: number }[] }>} Per artikel-id het backorder-aantal en de bestellingen.
   */
  function demandOf(backorders) {
    const demand = new Map();
    for (const order of backorders.items) {
      if (order.reservationReleasedAt) continue;
      for (const status of order.fulfilment.lines) {
        const line = order.lines[status.index];
        if (!(status.backorder > 0) || !line || !line.itemId) continue;
        const qty = Math.round(status.backorder * (Number(line.stockPer) > 1 ? Number(line.stockPer) : 1) * 1000) / 1000;
        const entry = demand.get(String(line.itemId)) || { qty: 0, orders: [] };
        entry.qty = Math.round((entry.qty + qty) * 1000) / 1000;
        entry.orders.push({ number: order.number, qty });
        demand.set(String(line.itemId), entry);
      }
    }
    return demand;
  }

  /**
   * Het openstaande backorder-aantal per artikel voor het bestelvoorstel. Alleen lezen (anders dan `listBackorders` onthoudt dit niets),
   * zodat het ook binnen een transactie kan.
   * @param {string} tenantId Id van de omgeving.
   * @returns {Map<string, { qty: number, orders: { number: string, qty: number }[] }>} Zie `demandOf`.
   */
  function backorderDemand(tenantId) {
    const rows = prepare(backorderQuery().sql).all(tenantId, EXPORT_LIMIT + 1).slice(0, EXPORT_LIMIT).map(shapeFull);
    const plans = fulfilment.plan(tenantId, rows);
    return demandOf({ items: rows.map((order) => ({ ...order, fulfilment: plans.get(order.id) })) });
  }

  /**
   * Zoals `backorderDemand`, maar de queries lopen via de pool.
   * @param {string} tenantId Id van de omgeving.
   * @returns {Promise<Map<string, { qty: number, orders: { number: string, qty: number }[] }>>} Zie `demandOf`.
   */
  async function backorderDemandAsync(tenantId) {
    const rows = (await db.async.all(backorderQuery().sql, tenantId, EXPORT_LIMIT + 1)).slice(0, EXPORT_LIMIT).map(shapeFull);
    const plans = await fulfilment.planAsync(tenantId, rows);
    return demandOf({ items: rows.map((order) => ({ ...order, fulfilment: plans.get(order.id) })) });
  }

  /**
   * Zet de leverstatus bij de bestellingen, onthoudt de backorders en houdt alleen de bestellingen met een backorder over.
   * @param {string} tenantId Id van de omgeving.
   * @param {object[]} rows De gelezen rijen.
   * @param {object[]} shaped De bestellingen.
   * @param {Map<string, any>} plans De leverstatus per bestelling.
   * @returns {{ items: object[], truncated: boolean }} De uitkomst.
   */
  function backorderResult(tenantId, rows, shaped, plans) {
    const withPlan = shaped.map((order) => ({ ...order, fulfilment: plans.get(order.id) }));
    rememberBackorders(tenantId, withPlan);
    return { items: withPlan.filter((order) => order.fulfilment.backorder), truncated: rows.length > EXPORT_LIMIT };
  }

  /**
   * Na een voorraadontvangst: markeert open bestellingen met een backorder waarvan nu (een deel van) de achterstand leverbaar is
   * (`backorderReadyAt`), zodat ze in Te picken verschijnen met een nieuwe pakbon. Eén bestelling die al klaarstond wordt niet opnieuw gemarkeerd.
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} itemIds De artikelen waarvan de voorraad is gestegen.
   * @returns {object[]} De bestellingen die nu voor het eerst klaarstaan (met leverstatus).
   */
  function markBackorderReady(tenantId, itemIds) {
    const ids = [...new Set((itemIds || []).map(String).filter(Boolean))];
    if (!ids.length) return [];
    const orderIds = new Set();
    for (let start = 0; start < ids.length; start += 200) {
      const chunk = ids.slice(start, start + 200);
      for (const row of prepare(`SELECT DISTINCT web_order_id FROM stock_reservations WHERE tenant_id = ? AND item_id IN (${chunk.map(() => '?').join(', ')}) AND web_order_id IS NOT NULL`).all(tenantId, ...chunk)) orderIds.add(String(row.web_order_id));
    }
    if (!orderIds.size) return [];
    const candidates = getMany(tenantId, [...orderIds].slice(0, EXPORT_LIMIT)).filter((order) => order.status === 'nieuw' && order.backorderSince && !order.backorderReadyAt && pickable(order));
    if (!candidates.length) return [];
    const plans = fulfilment.plan(tenantId, candidates);
    const ready = candidates.filter((order) => plans.get(order.id).canShip);
    const timestamp = currentTimestamp();
    const marked = [];
    for (const order of ready) {
      transaction(db, () => {
        const row = readForUpdate(tenantId, order.id, 'status, data');
        if (!row || row.status !== 'nieuw') return;
        const data = JSON.parse(row.data);
        if (data.backorderReadyAt) return;
        data.backorderReadyAt = timestamp;
        prepare('UPDATE web_orders SET data = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(data), tenantId, order.id);
        marked.push({ ...order, backorderReadyAt: timestamp, fulfilment: plans.get(order.id) });
      });
    }
    return marked;
  }

  /**
   * Registreert een haak die na elke deellevering wordt aangeroepen (nadat de wijziging is vastgelegd).
   * @param {Function} hook Functie (tenantId, order, shipment, user); mag een belofte geven, fouten worden alleen gelogd.
   * @returns {void}
   */
  const onPartialShipped = (hook) => { partialHooks.push(hook); };

  /**
   * Registreert een haak die na elke bestelling die wordt geannuleerd wordt aangeroepen (nadat de wijziging is vastgelegd).
   * @param {Function} hook Functie (tenantId, order, user); mag een belofte geven, fouten worden alleen gelogd.
   * @returns {void}
   */
  const onCancelled = (hook) => { cancelledHooks.push(hook); };

  /**
   * Registreert een haak die na elke bestelling die op Verzonden gaat wordt aangeroepen (nadat de wijziging is vastgelegd).
   * @param {Function} hook Functie (tenantId, order, user); mag een belofte geven, fouten worden alleen gelogd.
   * @returns {void}
   */
  const onShipped = (hook) => { shippedHooks.push(hook); };

  /**
   * Registreert een haak die wordt aangeroepen als bij een verzonden bestelling een (nieuwe) volgcode is vastgelegd.
   * @param {Function} hook Functie (tenantId, order); mag een belofte geven, fouten worden alleen gelogd.
   * @returns {void}
   */
  const onTracking = (hook) => { trackingHooks.push(hook); };

  /**
   * Registreert een haak die na elke nieuwe bestelling draait (webshop of offerte), nadat die is vastgelegd.
   * @param {Function} hook Functie (tenantId, order); fouten worden alleen gelogd en maken de bestelling niet ongedaan.
   * @returns {void}
   */
  const onPlaced = (hook) => { placedHooks.push(hook); };

  /**
   * Roept de haken van een nieuwe bestelling aan. Aanroepen na de transactie waarin de bestelling is gemaakt.
   * @param {string} tenantId Id van de omgeving.
   * @param {object} order De nieuwe bestelling.
   * @returns {void}
   */
  function notifyPlaced(tenantId, order) {
    for (const hook of placedHooks) {
      try { hook(tenantId, order); } catch (error) { console.warn(`Na plaatsen bestelling: ${error.message}`); }
    }
  }

  /**
   * Plaatst een bestelling (zie place) en meldt hem daarna aan de haken.
   * @param {Parameters<typeof place>} args De argumenten van place.
   * @returns {object} Het resultaat van place.
   */
  function placeAndNotify(...args) {
    const out = place(args[0], args[1], args[2], args[3], args[4], args[5], args[6], args[7]);
    if (out && out.order) notifyPlaced(args[0], out.order);
    return out;
  }

  /**
   * Legt de nieuwe status vast in één transactie (zie setStatus).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {string} status De nieuwe status.
   * @param {object|null} user Wie de status wijzigt.
   * @param {{ trackingCode?: string }} options De volgcode bij Verzonden.
   * @returns {{ order?: object, error?: string, status?: number }} De bijgewerkte bestelling of een foutmelding.
   */
  function changeStatus(tenantId, id, status, user, { trackingCode }) {
    if (!STATUSES[status]) return { error: 'Onbekende status.', status: 400 };
    const tracking = String(trackingCode || '').trim() ? Shipping.trackingOf(trackingCode) : null;
    if (String(trackingCode || '').trim() && !tracking) return { error: 'Ongeldige volgcode (6 tot 40 letters, cijfers of streepjes).', status: 400 };
    return transaction(db, () => {
      const row = readForUpdate(tenantId, id, `${COLUMNS}, data`);
      if (!row) return { error: 'Bestelling niet gevonden.', status: 404 };
      if (!TRANSITIONS[row.status].includes(status)) return { error: `Een bestelling met status ${STATUSES[row.status]} kan niet naar ${STATUSES[status]}.`, status: 409 };
      const data = JSON.parse(row.data);
      if (status === 'verzonden' && data.payment === 'online' && !(data.pay && data.pay.status === 'betaald')) return { error: 'Deze bestelling is nog niet betaald: verzenden kan pas na de betaling.', status: 409 };
      // Een vrijgegeven reservering (8): de voorraad kan intussen voor een ander gereserveerd zijn; alleen verzenden wat vrij is.
      if (status === 'geannuleerd' && Array.isArray(data.shipments) && data.shipments.length) return { error: 'Er is al (een deel van) deze bestelling verzonden: annuleren kan niet meer. Maak voor het verzonden deel een retour.', status: 409 };
      // Wat nog niet geleverd is (bij een eerdere deellevering minder dan de hele bestelling).
      const remainingLines = data.lines.map((line) => ({ ...line, qty: remainingOf(line) })).filter((line) => line.qty > 0);
      if (status === 'verzonden' && data.reservationReleasedAt) {
        // Rijsloten op id (zoals bij het plaatsen, maar ongevoelig voor een gewijzigde code): tot het einde van de transactie kan niemand deze voorraad reserveren.
        lockItemIds(tenantId, data.lines);
        const short = stock.shortageFor(tenantId, stockLinesOf(remainingLines), `order:${row.id}`);
        if (short.length) return { error: `De reservering van deze bestelling was vervallen en er is niet genoeg vrije voorraad meer voor: ${short.map((item) => item.name).join(', ')}.`, status: 409 };
      }
      const timestamp = currentTimestamp();
      if (status === 'verzonden') {
        stock.issueOrder(tenantId, { id: row.id, number: row.number }, stockLinesOf(remainingLines), user);
        const shipment = { id: crypto.randomUUID(), at: timestamp, by: user ? user.display_name || user.displayName || '' : '', lines: data.lines.map((line, index) => ({ index, qty: remainingOf(line) })).filter((entry) => entry.qty > 0) };
        data.lines.forEach((line) => { line.shippedQty = line.qty; });
        data.shipments = [...(Array.isArray(data.shipments) ? data.shipments : []), shipment];
        delete data.backorderSince;
        delete data.backorderReadyAt;
      }
      if (status === 'geannuleerd') stock.releaseOrder(tenantId, row.id);
      // Een al online betaalde bestelling die wordt geannuleerd moet worden terugbetaald: zichtbaar in Beheer.
      if (status === 'geannuleerd' && data.payment === 'online' && data.pay && data.pay.status === 'betaald') data.pay.refundNeeded = true;
      data.history.push({ at: timestamp, status, by: user ? user.display_name || user.displayName || '' : '' });
      if (status === 'verzonden' && tracking && data.shipping && data.shipping.method === 'dpd') data.shipping.tracking = tracking;
      prepare('UPDATE web_orders SET status = ?, data = ?, updated_at = ? WHERE tenant_id = ? AND id = ?').run(status, JSON.stringify(data), timestamp, tenantId, row.id);
      return { order: get(tenantId, row.id) };
    });
  }

  /**
   * Legt de volgcode (track & trace) van een bezorgde bestelling vast, of wist hem (lege code).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {string} trackingCode De volgcode van DPD.
   * @param {{ onlyIfEmpty?: boolean }} [options] onlyIfEmpty: een bestaande volgcode blijft staan (gecontroleerd binnen de transactie).
   * @returns {{ order?: object, error?: string, status?: number }} De bijgewerkte bestelling of een foutmelding.
   */
  function setTracking(tenantId, id, trackingCode, options = {}) {
    const out = changeTracking(tenantId, id, trackingCode, options);
    if (out.order && out.changed && out.order.shipping && out.order.shipping.tracking) {
      for (const hook of trackingHooks) {
        try { Promise.resolve(hook(tenantId, out.order)).catch((error) => console.warn(`Na volgcode: ${error.message}`)); } catch (error) { console.warn(`Na volgcode: ${error.message}`); }
      }
    }
    return out.error ? out : { order: out.order };
  }

  /**
   * Legt de volgcode vast in één transactie (zie setTracking).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {string} trackingCode De volgcode van DPD (leeg wist hem).
   * @param {{ onlyIfEmpty?: boolean }} [options] onlyIfEmpty: een bestaande volgcode blijft staan.
   * @returns {{ order?: object, changed?: boolean, error?: string, status?: number }} De bijgewerkte bestelling en of de volgcode veranderde, of een foutmelding.
   */
  function changeTracking(tenantId, id, trackingCode, { onlyIfEmpty = false } = {}) {
    const wanted = String(trackingCode || '').trim();
    const tracking = wanted ? Shipping.trackingOf(wanted) : null;
    if (wanted && !tracking) return { error: 'Ongeldige volgcode (6 tot 40 letters, cijfers of streepjes).', status: 400 };
    return transaction(db, () => {
      const row = readForUpdate(tenantId, id, `${COLUMNS}, data`);
      if (!row) return { error: 'Bestelling niet gevonden.', status: 404 };
      const data = JSON.parse(row.data);
      if (!data.shipping || data.shipping.method !== 'dpd') return { error: 'Alleen bij bezorging door DPD hoort een volgcode.', status: 409 };
      if (!['verzonden', 'afgerond'].includes(row.status)) return { error: 'Een volgcode kan pas als de bestelling is verzonden.', status: 409 };
      if (onlyIfEmpty && data.shipping.tracking) return { order: get(tenantId, row.id), changed: false };
      const changed = (data.shipping.tracking ? data.shipping.tracking.code : '') !== (tracking ? tracking.code : '');
      data.shipping.tracking = tracking;
      prepare('UPDATE web_orders SET data = ?, updated_at = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(data), currentTimestamp(), tenantId, row.id);
      return { order: get(tenantId, row.id), changed };
    });
  }

  /**
   * Bewaart een uitkomst bij de bestelling (bijvoorbeeld of de bevestigingsmail is verstuurd).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {object} patch Velden die in de data worden bijgewerkt (nu: mail).
   * @returns {void}
   */
  function updateData(tenantId, id, patch) {
    transaction(db, () => {
      const row = readForUpdate(tenantId, id, 'data');
      if (!row) return;
      prepare('UPDATE web_orders SET data = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify({ ...JSON.parse(row.data), ...patch }), tenantId, String(id));
    });
  }

  /**
   * Legt de pakbon van de klant vast bij een dropshippingbestelling (`data.dropshipping.slip`). Draait mee in de transactie van de aanroeper.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {{ name: string, pages: number, size: number, uploadedAt: string }} slip De gegevens van de pakbon.
   * @param {{ onlyIfNew?: boolean }} [options] Met onlyIfNew gebeurt er niets als de bestelling niet meer nieuw is of de pakbon al is afgedrukt.
   * @returns {boolean} true als de pakbon is vastgelegd; false als de bestelling ontbreekt, geen dropshipping is of niet meer nieuw is.
   */
  function setDropshippingSlip(tenantId, id, slip, { onlyIfNew = false } = {}) {
    const row = readForUpdate(tenantId, id, `${COLUMNS}, data`);
    if (!row) return false;
    const data = JSON.parse(row.data);
    // Na het afdrukken ligt de pakbon al in de doos: dan niet meer vervangen.
    if (onlyIfNew && (row.status !== 'nieuw' || data.packingSlip)) return false;
    if (!data.dropshipping) return false;
    data.dropshipping = { ...data.dropshipping, slip };
    prepare('UPDATE web_orders SET data = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(data), tenantId, String(id));
    return true;
  }

  /**
   * Past de betaalgegevens (`data.pay`) van een online bestelling aan in één transactie.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {Function} mutate Functie (pay, order) die de nieuwe betaalgegevens geeft, of null als er niets verandert; order is de bestelling zoals hij nu is.
   * @returns {{ order?: object, changed?: boolean, error?: string, status?: number }} De bestelling en of er iets veranderde, of een foutmelding (geen online bestelling: 409).
   */
  function changePay(tenantId, id, mutate) {
    return transaction(db, () => {
      const row = readForUpdate(tenantId, id, `${COLUMNS}, data`);
      if (!row) return { error: 'Bestelling niet gevonden.', status: 404 };
      const data = JSON.parse(row.data);
      if (data.payment !== 'online' || !data.pay) return { error: 'Dit is geen online bestelling.', status: 409 };
      const next = mutate(data.pay, shapeFull(row));
      if (!next) return { order: shapeFull(row), changed: false };
      // Betaald nadat de voorraad was vrijgegeven (B-13): de bestelling reserveert opnieuw. Is er intussen te weinig, dan wacht hij
      // als backorder op voorraad (eerst-besteld-eerst-geleverd, zie fulfilment.js).
      if (next.status === 'betaald' && data.pay.status !== 'betaald' && row.status === 'nieuw' && data.reservationReleasedAt) {
        const lines = stockLinesOf(data.lines.map((line) => ({ ...line, qty: remainingOf(line) })).filter((line) => line.qty > 0));
        if (lines.length) stock.reserveOrder(tenantId, row.id, lines);
        delete data.reservationReleasedAt;
        delete data.stockHoldUntil;
        data.history = [...(Array.isArray(data.history) ? data.history : []), { at: currentTimestamp(), status: 'nieuw', by: 'Systeem', note: 'Betaald na het vrijgeven van de voorraad: opnieuw gereserveerd' }];
      }
      data.pay = next;
      prepare('UPDATE web_orders SET data = ?, updated_at = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(data), currentTimestamp(), tenantId, row.id);
      return { order: get(tenantId, row.id), changed: true };
    });
  }

  /**
   * Houdt de voorraad van een onbetaalde online bestelling (opnieuw) vast omdat de klant naar de betaalpagina gaat (B-13): de
   * tijd begint opnieuw, en was de voorraad al vrijgegeven, dan wordt hij opnieuw gereserveerd als er nog genoeg vrij is. Onder
   * het rijslot van de bestelling, dus een bestelling die intussen is geannuleerd of betaald wordt hier geweigerd.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de bestelling.
   * @param {string} [now] Het huidige moment (ISO); standaard nu.
   * @returns {{ ok?: boolean, paid?: boolean, error?: string, status?: number, short?: string[] }} ok als de voorraad vastligt; paid als hij al betaald is; anders de fout, met bij te weinig voorraad de namen van de artikelen in `short`.
   */
  function holdForPayment(tenantId, id, now = currentTimestamp()) {
    return transaction(db, () => {
      const row = readForUpdate(tenantId, id, `${COLUMNS}, data`);
      if (!row) return { error: 'Bestelling niet gevonden.', status: 404 };
      const data = JSON.parse(row.data);
      if (data.payment !== 'online' || !data.pay) return { error: 'Deze bestelling gaat op rekening.', status: 409 };
      if (data.pay.status === 'betaald') return { paid: true };
      if (row.status !== 'nieuw') return { error: 'Deze bestelling kan niet meer betaald worden.', status: 409 };
      // Een nog lopende reservering wordt verlengd, maar nooit verder dan MAX_HOLD_MINUTES na het plaatsen; alleen een opnieuw
      // vastgelegde (vrijgegeven) reservering telt als verlenging (BV-16).
      if (!data.reservationReleasedAt) {
        const limit = Date.parse(row.created_at) + MAX_HOLD_MINUTES * 60 * 1000;
        const extended = Math.min(Date.parse(now) + PAY_HOLD_MINUTES * 60 * 1000, limit);
        if (Number.isFinite(extended) && extended > Date.parse(data.stockHoldUntil || 0)) {
          data.stockHoldUntil = new Date(extended).toISOString();
          prepare('UPDATE web_orders SET data = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(data), tenantId, row.id);
        }
        return { ok: true };
      }
      const renewals = Number(data.holdRenewals) || 0;
      if (renewals >= MAX_HOLD_RENEWALS) return { error: 'De voorraad kan niet meer worden vastgehouden. Plaats een nieuwe bestelling.', status: 409 };
      const lines = stockLinesOf(data.lines.map((line) => ({ ...line, qty: remainingOf(line) })).filter((line) => line.qty > 0));
      lockItemIds(tenantId, data.lines);
      const short = stock.shortageFor(tenantId, lines, `order:${row.id}`);
      if (short.length) return { error: `Niet meer genoeg op voorraad: ${short.map((item) => item.name).join(', ')}.`, status: 409, short: short.map((item) => item.name) };
      if (lines.length) stock.reserveOrder(tenantId, row.id, lines);
      delete data.reservationReleasedAt;
      data.stockHoldUntil = new Date(Date.parse(now) + PAY_HOLD_MINUTES * 60 * 1000).toISOString();
      data.holdRenewals = renewals + 1;
      prepare('UPDATE web_orders SET data = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(data), tenantId, row.id);
      return { ok: true };
    });
  }

  /**
   * Geeft de voorraad vrij van online bestellingen die na de korte betaaltijd (`data.stockHoldUntil`) nog niet betaald zijn
   * (B-13). De bestelling blijft staan en kan tot de bewaartijd nog betaald worden; bij het betalen wordt opnieuw gereserveerd.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} [now] Het huidige moment (ISO); standaard nu.
   * @returns {{ released: number }} Het aantal bestellingen waarvan de voorraad is vrijgegeven.
   */
  function releaseUnpaidHolds(tenantId, now = currentTimestamp()) {
    const ids = prepare("SELECT id FROM web_orders WHERE tenant_id = ? AND status = 'nieuw' AND data->>'payment' = 'online' AND COALESCE(data->'pay'->>'status', '') <> 'betaald' AND jsonb_exists(data, 'stockHoldUntil') AND NOT jsonb_exists(data, 'reservationReleasedAt') AND data->>'stockHoldUntil' <= ? ORDER BY created_at, id LIMIT 500")
      .all(tenantId, String(now)).map((row) => row.id);
    let released = 0;
    for (const id of ids) {
      const done = transaction(db, () => {
        const row = readForUpdate(tenantId, id, 'status, data');
        if (!row || row.status !== 'nieuw') return false;
        const data = JSON.parse(row.data);
        if (data.reservationReleasedAt || !data.stockHoldUntil || data.stockHoldUntil > now || (data.pay && data.pay.status === 'betaald')) return false;
        stock.releaseOrder(tenantId, id);
        data.reservationReleasedAt = now;
        data.history = [...(Array.isArray(data.history) ? data.history : []), { at: now, status: 'nieuw', by: 'Systeem', note: 'Nog niet betaald: voorraad vrijgegeven' }];
        prepare('UPDATE web_orders SET data = ?, updated_at = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(data), now, tenantId, id);
        return true;
      });
      if (done) released += 1;
    }
    return { released };
  }

  /**
   * De betaalde online bestellingen waarvan nog een stap na de betaling openstaat (bevestigingsmail, factuur; T-16): betaald
   * vóór `before` en na `since`, niet geannuleerd, en met nog niet afgeronde stappen in `pay.hooks.pending`.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} before Tijdstip (ISO): alleen bestellingen die daarvoor zijn betaald (de eerste poging krijgt eerst de tijd).
   * @param {string} since Tijdstip (ISO): alleen bestellingen die daarna zijn betaald.
   * @param {number} [limit] Hoogstens zoveel bestellingen.
   * @returns {string[]} De id's van de bestellingen.
   */
  function paidWithOpenHooks(tenantId, before, since, limit = 50) {
    return prepare("SELECT id FROM web_orders WHERE tenant_id = ? AND status <> 'geannuleerd' AND updated_at > ? AND data->'pay'->>'status' = 'betaald' AND data->'pay'->>'paidAt' < ? AND jsonb_array_length(COALESCE(data->'pay'->'hooks'->'pending', '[]'::jsonb)) > 0 ORDER BY created_at, id LIMIT ?")
      .all(tenantId, String(since), String(before), Math.max(1, Math.floor(limit))).map((row) => row.id);
  }

  /**
   * De bestellingen waar na een late of dubbele betaling nog geld terug moet (het automatisch terugbetalen lukte niet), voor Bewaking.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} since Tijdstip (ISO): alleen bestellingen die daarna nog zijn gewijzigd.
   * @returns {string[]} De nummers van de bestellingen (hoogstens 20).
   */
  function lateRefundsNeeded(tenantId, since) {
    return prepare("SELECT number FROM web_orders WHERE tenant_id = ? AND updated_at > ? AND data->'pay'->>'refundNeeded' = 'true' AND (data->'pay'->>'paidAfterCancel' = 'true' OR jsonb_array_length(COALESCE(data->'pay'->'duplicates', '[]'::jsonb)) > 0) ORDER BY created_at, id LIMIT 20")
      .all(tenantId, String(since)).map((row) => row.number);
  }

  /**
   * De online bestellingen met een terugbetaling die bij Mollie is aangevraagd maar nog niet is afgerond (T-18).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} since Tijdstip (ISO): alleen bestellingen die daarna nog zijn gewijzigd.
   * @param {number} [limit] Hoogstens zoveel bestellingen.
   * @returns {string[]} De id's van de bestellingen.
   */
  function withPendingRefunds(tenantId, since, limit = 50) {
    return prepare(`SELECT id FROM web_orders WHERE tenant_id = ? AND updated_at > ? AND (data->'pay'->'refunds' @> '[{"status":"aangevraagd"}]'::jsonb OR data->'pay'->'refunds' @> '[{"status":"queued"}]'::jsonb OR data->'pay'->'refunds' @> '[{"status":"pending"}]'::jsonb OR data->'pay'->'refunds' @> '[{"status":"processing"}]'::jsonb OR data->'pay'->'duplicates' @> '[{"refund":{"status":"aangevraagd"}}]'::jsonb) ORDER BY created_at, id LIMIT ?`)
      .all(tenantId, String(since), Math.max(1, Math.floor(limit))).map((row) => row.id);
  }

  /**
   * De nieuwe online bestellingen die nog niet betaald zijn en ouder zijn dan een bepaald moment.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} before Tijdstip (ISO): alleen bestellingen die daarvoor zijn geplaatst.
   * @param {number} [limit] Hoogstens zoveel bestellingen (standaard 100).
   * @param {number} [skip] Zoveel oudste bestellingen overslaan (voor wie ze laat staan).
   * @param {{ withoutReminder?: boolean }} [options] `withoutReminder`: alleen bestellingen die nog geen betalingsherinnering kregen (ook gastbestellingen).
   * @returns {string[]} De id's van de bestellingen.
   */
  function unpaidOnline(tenantId, before, limit = 100, skip = 0, { withoutReminder = false } = {}) {
    const reminderFilter = withoutReminder ? " AND NOT COALESCE(jsonb_exists(data->'pay', 'reminderAt'), false)" : '';
    return prepare("SELECT id FROM web_orders WHERE tenant_id = ? AND status = 'nieuw' AND created_at < ? AND data->>'payment' = 'online' AND COALESCE(data->'pay'->>'status', '') <> 'betaald'" + reminderFilter + " ORDER BY created_at, id LIMIT ? OFFSET ?")
      .all(tenantId, String(before), Math.max(1, Math.floor(limit)), Math.max(0, Math.floor(skip))).map((row) => row.id);
  }

  /**
   * Mag er een betalingsherinnering naar het adres van deze bestelling? Een gast krijgt hem op het adres dat hij bij het afrekenen invulde (besluit
   * Daniël 2026-11-18, geen vinkje). Bij een account-bestelling alleen als het adres van het account bevestigd is en gelijk aan dat van de
   * bestelling (anders kan iemand een ander adres laten mailen). Nooit meer dan één herinnering per adres per 24 uur (ook niet over meerdere
   * bestellingen, van gasten of accounts).
   * @param {string} tenantId Id van de omgeving.
   * @param {{ userId: ?string, email: string }} order De bestelling.
   * @param {string} [now] Het huidige moment (ISO); standaard nu.
   * @returns {boolean} true als de herinnering mag.
   */
  function reminderAllowed(tenantId, order, now = currentTimestamp()) {
    const address = String(order.email || '').trim().toLowerCase();
    if (!address) return false;
    if (order.userId) {
      const user = prepare('SELECT email, email_verified_at FROM users WHERE tenant_id = ? AND id = ?').get(tenantId, String(order.userId));
      if (!user || !user.email_verified_at || String(user.email || '').trim().toLowerCase() !== address) return false;
    }
    const dayAgo = new Date(Date.parse(now) - 24 * 3600 * 1000).toISOString();
    const recent = new Date(Date.parse(now) - 14 * 24 * 3600 * 1000).toISOString();
    const rows = prepare("SELECT data FROM web_orders WHERE tenant_id = ? AND lower(email) = ? AND created_at > ? AND jsonb_exists(data->'pay', 'reminderAt')").all(tenantId, address, recent);
    return !rows.some((row) => {
      const reminderAt = (JSON.parse(row.data).pay || {}).reminderAt;
      return typeof reminderAt === 'string' && reminderAt > dayAgo;
    });
  }

  /**
   * Geeft de voorraad vrij van nieuwe bestellingen op rekening waarvan de reserveringstermijn (`data.reservedUntil`)
   * voorbij is (8). De bestelling blijft staan en kan nog steeds verzonden worden (dan wordt gewoon afgeboekt); alleen
   * de reservering vervalt, zodat de voorraad weer in de shop beschikbaar is. Online bestellingen lopen via
   * web-payments.expireUnpaid (die annuleert ze). Eén query voor de open bestellingen; een bestelling die al vrijgegeven
   * is telt niet opnieuw.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} [now] Het huidige moment (ISO); standaard nu.
   * @returns {{ released: number }} Het aantal vrijgegeven bestellingen.
   */
  function releaseExpired(tenantId, now = currentTimestamp()) {
    // Per pagina van 500 bladeren tot er 500 verlopen zijn: niet-verlopen bestellingen verdringen verlopen dan niet.
    const page = prepare(`SELECT id, data FROM web_orders WHERE tenant_id = ? AND status = 'nieuw' AND jsonb_exists(data, 'reservedUntil') AND NOT jsonb_exists(data, 'reservationReleasedAt') AND COALESCE(data->>'payment', '') <> 'online' ORDER BY created_at, id LIMIT 500 OFFSET ?`);
    const candidates = [];
    for (let offset = 0; candidates.length < 500; offset += 500) {
      const rows = page.all(tenantId, offset);
      for (const row of rows) {
        const until = JSON.parse(row.data).reservedUntil;
        if (typeof until === 'string' && until <= now && candidates.length < 500) candidates.push(row);
      }
      if (rows.length < 500) break;
    }
    let released = 0;
    for (const candidate of candidates) {
      const done = transaction(db, () => {
        const row = readForUpdate(tenantId, candidate.id, 'status, data');
        if (!row || row.status !== 'nieuw') return false;
        const data = JSON.parse(row.data);
        if (data.reservationReleasedAt || !data.reservedUntil || data.reservedUntil > now) return false;
        stock.releaseOrder(tenantId, candidate.id);
        data.reservationReleasedAt = now;
        data.history = [...(Array.isArray(data.history) ? data.history : []), { at: now, status: 'nieuw', by: 'Systeem', note: 'Reserveringstermijn voorbij: voorraad vrijgegeven' }];
        prepare('UPDATE web_orders SET data = ?, updated_at = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(data), now, tenantId, candidate.id);
        return true;
      });
      if (done) released += 1;
    }
    return { released };
  }

  return { deliveryRulesOf, priceCart, shippingQuote, orderTotals, place: placeAndNotify, notifyPlaced, onPlaced, createFromQuote, countSince, countGuestSince, countOpenUnpaidGuest, unpaidAmong, guestAccessOf, attachToUser, get, getForUser, listForUser, list, listAsync, getWordPress, setStatus, setTracking, updateData, changePay, holdForPayment, releaseUnpaidHolds, paidWithOpenHooks, withPendingRefunds, lateRefundsNeeded, unpaidOnline, reminderAllowed, releaseExpired, listToPick, listToPickAsync, listUnprocessed, getMany, pickable, markPackingSlipsPrinted, setDropshippingSlip, onShipped, onCancelled, onTracking, withFulfilment, getDetailed, ship, recordShipmentLabel, setAllowPartial, listBackorders, listBackordersAsync, backorderDemand, backorderDemandAsync, markBackorderReady, onPartialShipped };
}

/**
 * Registreert de API-routes van Beheer voor bestellingen (recht `beheer`,
 * door de poort van /api/admin; alles per omgeving van de beheerder).
 * @param {object} app De Express-app.
 * @param {{ orders: object, requireJson: Function, audit: Function, invoices?: object, payments?: object, returns?: object, vatChecks?: object }} ctx De opslag en hulpfuncties van de server; met invoices (web-order-invoices.js) toont Beheer de factuur en kan hij opnieuw gemaakt worden, met payments (web-payments.js) en returns kan Beheer via Mollie terugbetalen en met vatChecks (verkoop/vat-checks.js) een btw-nummer van de klant opnieuw controleren.
 * @returns {void}
 */
function registerWebOrderRoutes(app, { orders, requireJson, audit, invoices = null, payments = null, returns = null, vatChecks = null }) {
  /**
   * Geeft een afwijzing van een async handler door aan Express.
   * @param {Function} handler De async handler (req, res).
   * @returns {Function} De handler voor Express.
   */
  const wrap = (handler) => (req, res, next) => Promise.resolve(handler(req, res, next)).catch(next);

  app.get('/api/admin/web-orders', async (req, res) => {
    const out = await orders.listAsync(req.tenantId, {
      status: String(req.query.status || ''), query: String(req.query.q || ''), limit: req.query.limit, offset: req.query.offset, withLines: req.query.lines === '1', archive: archiveModeOf(req.query.archief),
      source: SOURCES.includes(req.query.bron) ? req.query.bron : 'systeem',
    });
    res.json({ ...out, statuses: STATUSES, wordpressStatuses: Object.fromEntries(Object.entries(WP_STATUSES).map(([key, label]) => [`wp-${key}`, label])) });
  });

  // Vóór /:id: het overzicht van backorders.
  app.get('/api/admin/web-orders/backorders', async (req, res) => {
    res.json(await orders.listBackordersAsync(req.tenantId));
  });

  // Een WordPress-bestelling (alleen lezen); vóór /:id.
  app.get('/api/admin/web-orders/wordpress/:id', (req, res) => {
    const order = orders.getWordPress(req.tenantId, req.params.id);
    if (!order) return res.status(404).json({ error: 'not_found', message: 'Bestelling niet gevonden.' });
    res.json({ order });
  });

  app.get('/api/admin/web-orders/:id', (req, res) => {
    const order = orders.getDetailed(req.tenantId, req.params.id);
    if (!order) return res.status(404).json({ error: 'not_found', message: 'Bestelling niet gevonden.' });
    res.json({ order, invoice: invoices ? invoices.invoiceFor(req.tenantId, order.id) : null });
  });

  app.post('/api/admin/web-orders/:id/invoice', wrap(async (req, res) => {
    if (!invoices) return res.status(404).json({ error: 'not_found', message: 'Facturen staan niet aan.' });
    const out = invoices.ensureInvoice(req.tenantId, req.params.id, req.user);
    if (out.error) return withCause(res, out.cause).status(out.status || 400).json({ error: 'invoice_failed', message: out.error });
    if (out.created || out.finalizedNow) audit(req, 'webshop_bestelling_factuur', { number: out.invoice.number });
    await invoices.mailIfFinalized(req.tenantId, out);
    res.json({ invoice: out.invoice, created: out.created });
  }));

  // Een deel of alles verzenden; wat niet wordt meegestuurd blijft op backorder.
  app.post('/api/admin/web-orders/:id/ship', requireJson, (req, res) => {
    const body = req.body || {};
    const out = orders.ship(req.tenantId, req.params.id, body.lines === undefined ? null : body.lines, req.user, { trackingCode: String(body.trackingCode || ''), ignoreStock: body.ignoreStock === true, reasons: body.reasons === undefined ? null : body.reasons });
    if (out.error) return res.status(out.status || 400).json({ error: out.code || 'ship_failed', message: out.error });
    audit(req, 'webshop_bestelling_verzonden', { number: out.order.number, complete: out.complete, lines: out.shipment.lines.length, ...(body.ignoreStock === true ? { ignoreStock: true } : {}) });
    res.json({ order: out.order, shipment: out.shipment, complete: out.complete });
  });

  app.post('/api/admin/web-orders/:id/allow-partial', requireJson, (req, res) => {
    const out = orders.setAllowPartial(req.tenantId, req.params.id, req.body && req.body.allow === true);
    if (out.error) return res.status(out.status || 400).json({ error: 'invalid_state', message: out.error });
    audit(req, 'webshop_bestelling_deellevering', { number: out.order.number, allow: out.order.allowPartial });
    res.json({ order: out.order });
  });

  const vatCheckLimiter = createRateLimiter({ windowMs: 60 * 1000, max: 20, keyFn: (req) => `vies-bestelling:${req.user.tenant_id}|${req.user.id}` });
  // Het btw-nummer dat de klant bij het afrekenen invulde opnieuw bij VIES controleren (bijvoorbeeld na een storing); de btw van de bestelling verandert nooit.
  app.post('/api/admin/web-orders/:id/vat-check', vatCheckLimiter, async (req, res) => {
    const order = orders.get(req.tenantId, req.params.id);
    if (!order || !vatChecks) return res.status(404).json({ error: 'not_found', message: 'Bestelling niet gevonden.' });
    if (!order.vatCheck || !order.vatCheck.number) return res.status(409).json({ error: 'invalid_state', message: 'De klant vulde geen btw-nummer in.' });
    const found = await vatChecks.lookup(req.tenantId, order.vatCheck.number);
    const vatCheck = { number: order.vatCheck.number, status: found.error ? 'ongeldig' : found.status, checkedAt: found.checkedAt || new Date().toISOString(), ...(found.name ? { name: found.name } : {}) };
    orders.updateData(req.tenantId, order.id, { vatCheck });
    audit(req, 'webshop_btw_gecontroleerd', { number: order.number, status: vatCheck.status });
    res.json({ order: orders.getDetailed(req.tenantId, order.id) });
  });

  app.post('/api/admin/web-orders/:id/status', requireJson, (req, res) => {
    const out = orders.setStatus(req.tenantId, req.params.id, String(req.body?.status || ''), req.user, { trackingCode: String(req.body?.trackingCode || '') });
    if (out.error) return res.status(out.status || 400).json({ error: 'invalid_status', message: out.error });
    audit(req, 'webshop_bestelling_status', { number: out.order.number, status: out.order.status });
    res.json({ order: out.order, invoice: invoices ? invoices.invoiceFor(req.tenantId, out.order.id) : null });
  });

  // Terugbetalen via Mollie (W-05): bij een retour het bedrag van de definitieve creditnota, bij een geannuleerde bestelling wat er nog over is.
  app.post('/api/admin/web-orders/:id/refund', requireJson, wrap(async (req, res) => {
    if (!payments) return res.status(404).json({ error: 'not_found', message: 'Online betalen staat niet aan.' });
    const order = orders.get(req.tenantId, req.params.id);
    if (!order) return res.status(404).json({ error: 'not_found', message: 'Bestelling niet gevonden.' });
    const returnId = req.body && req.body.returnId ? String(req.body.returnId) : '';
    let request;
    if (returnId) {
      const record = returns ? returns.get(req.tenantId, returnId) : null;
      if (!record || record.orderId !== order.id) return res.status(404).json({ error: 'not_found', message: 'Retour niet gevonden.' });
      const amount = invoices ? invoices.refundAmountOf(req.tenantId, record) : null;
      if (amount === null) return res.status(409).json({ error: 'no_credit', message: 'Maak eerst de creditnota (definitief); dat bedrag wordt terugbetaald.' });
      request = { amount, description: `Terugbetaling retour ${record.number}`, key: `retour:${record.id}` };
    } else {
      if (order.status !== 'geannuleerd') return res.status(409).json({ error: 'not_cancelled', message: 'Zonder retour kan alleen een geannuleerde bestelling worden terugbetaald.' });
      request = { amount: order.totals.total, description: `Terugbetaling bestelling ${order.number}`, key: 'annulering' };
    }
    const out = await payments.refund(req.tenantId, order.id, request);
    if (out.error) return withCause(res, out.cause).status(out.status || 400).json({ error: 'refund_failed', message: out.error });
    audit(req, 'webshop_bestelling_terugbetaald', { number: order.number, amount: out.refund.amount, ...(returnId ? { returnId } : {}) });
    res.json({ order: out.order, refund: out.refund });
  }));

  app.post('/api/admin/web-orders/:id/tracking', requireJson, (req, res) => {
    const out = orders.setTracking(req.tenantId, req.params.id, String(req.body?.trackingCode || ''));
    if (out.error) return res.status(out.status || 400).json({ error: 'invalid_tracking', message: out.error });
    audit(req, 'webshop_bestelling_volgcode', { number: out.order.number });
    res.json({ order: out.order });
  });
}

module.exports = { createWebOrderStore, registerWebOrderRoutes, sanitizeCheckout, deliverySameOf, dropshippingOf, totalsOf, STATUSES, BACKORDER_REASONS, TRANSITIONS, WP_STATUSES, MAX_QTY, MAX_LINES, PAY_HOLD_MINUTES, stockQtyOf, stockLinesOf, splitCartCode };
