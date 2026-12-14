// Leveranciers en welke leverancier welk artikel levert (tabellen suppliers en item_suppliers, migratie 59).
//
// - Een leverancier heeft een naam (uniek per omgeving, zonder hoofdletters) en contactgegevens.
//   Een leverancier die aan artikelen hangt wordt bij verwijderen gearchiveerd (hij blijft in de
//   koppelingen en later in inkooporders staan); zonder koppelingen gaat hij echt weg.
// - Per artikel kunnen een of meer leveranciers staan, met het artikelnummer van de leverancier,
//   een eigen inkoopprijs (leeg = de prijs van het artikel), de bestelhoeveelheid (bestellen in
//   veelvouden, bijvoorbeeld een doos van 25) en welke leverancier de voorkeur heeft. Er is
//   hoogstens één voorkeur per artikel; de eerste leverancier is de voorkeur zolang er geen is gekozen.
// - De volgorde van de leveranciers is hun prioriteit (`rank`: 0 = voorkeur, 1 = backup 1, enzovoort) en elke
//   leverancier heeft een voorraadstatus (`stock_status`: leeg = onbekend, `in_stock`, `out`). Is de voorkeur
//   niet leverbaar, dan kiest het bestelvoorstel de eerste backup die dat wel is (met diens artikelnummer en prijs).
//   De verkoopprijs blijft bij de voorkeursleverancier horen.
// - Een artikelgroep (met subartikelen) heeft zelf geen leverancier: die hoort bij de subartikelen.
// @ts-check
const crypto = require('crypto');
const { transaction } = require('../database/db');
const { createRateLimiter } = require('../beveiliging/rate-limit');

const MAX_SUPPLIERS_PER_ITEM = 20;
const MAX_PACKS_PER_LINK = 10;
const MAX_COST_PRICE = 1000000;
const MAX_ORDER_QTY = 1000000;
const MAX_DISCOUNT_RULES = 500;
const UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const STOCK_STATUSES = ['', 'in_stock', 'out'];
const EMAIL_PATTERN = /^[^\s@<>]+@[^\s@<>]+\.[^\s@<>]+$/;
const MAX_CONTACTS = 25;
const LANGUAGES = ['nl', 'en', 'de'];
const INCOTERMS = ['', 'EXW', 'FCA', 'FOB', 'CIF', 'DAP', 'DDP'];
const CONTACT_ROLES = ['verkoop', 'administratie', 'logistiek', 'overig'];
const CURRENCY_PATTERN = /^[A-Z]{3}$/;
const MAX_AMOUNT = 1000000000;
// Tekstvelden van een leverancier: API-naam, kolom, maximale lengte.
/** @type {Array<[string, string, number]>} */
const TEXT_FIELDS = [
  ['code', 'code', 30], ['website', 'website', 200], ['street', 'address', 300], ['postalCode', 'postal_code', 20], ['city', 'city', 100],
  ['pickupAddress', 'pickup_address', 300], ['phone', 'phone', 40], ['chamberNo', 'chamber_no', 30], ['vatNo', 'vat_no', 30], ['bank', 'bank', 100],
  ['iban', 'iban', 40], ['bic', 'bic', 20], ['creditorNo', 'creditor_no', 40], ['customerNo', 'customer_no', 60], ['notes', 'notes', 2000], ['contactName', 'contact_name', 120], ['discountNote', 'discount_note', 500],
];
// Getalvelden: API-naam, kolom, bovengrens, heel getal of bedrag.
/** @type {Array<[string, string, number, boolean, string]>} */
const NUMBER_FIELDS = [
  ['paymentDays', 'payment_days', 365, true, 'De betaaltermijn is een heel aantal dagen van 0 tot en met 365.'],
  ['productionDays', 'production_days', 365, true, 'De productietijd is een heel aantal dagen van 0 tot en met 365.'],
  ['transportDays', 'transport_days', 365, true, 'De transporttijd is een heel aantal dagen van 0 tot en met 365.'],
  ['depositPct', 'deposit_pct', 100, false, 'De aanbetaling is een percentage van 0 tot en met 100.'],
  ['minOrderAmount', 'min_order_amount', MAX_AMOUNT, false, 'Het minimale bestelbedrag is niet geldig.'],
  ['francoAmount', 'franco_amount', MAX_AMOUNT, false, 'De franco-grens is niet geldig.'],
  ['defaultDiscountPct', 'default_discount_pct', 99.99, false, 'De standaard inkoopkorting is een percentage van 0 tot en met 99,99.'],
];

/**
 * Het huidige moment.
 * @returns {string} Tijdstip als ISO-tekst.
 */
const currentTimestamp = () => new Date().toISOString();

/**
 * Maakt tekst schoon: stuurtekens weg, spaties aan de randen af, ingekort.
 * @param {*} value De invoer.
 * @param {number} maxLength Maximale lengte.
 * @returns {string} De schone tekst.
 */
const cleanText = (value, maxLength) => String(value ?? '').replace(/[\u0000-\u001f\u007f]/g, ' ').trim().slice(0, maxLength);

/**
 * Tekst met regeleinden (de notitie voor de fabrikant): stuurtekens weg, behalve een nieuwe regel.
 * @param {*} value De invoer.
 * @param {number} maxLength Maximale lengte.
 * @returns {string} De schone tekst.
 */
const cleanMultiline = (value, maxLength) => String(value ?? '').replace(/\r\n?/g, '\n').replace(/[\u0000-\u0009\u000b-\u001f\u007f]/g, ' ').trim().slice(0, maxLength);

/**
 * Rondt een bedrag af op vier decimalen (prijs per eenheid).
 * @param {number} value Het bedrag.
 * @returns {number} Het afgeronde bedrag.
 */
const round4 = (value) => Math.round(value * 10000) / 10000;

/**
 * Rondt een aantal af op drie decimalen.
 * @param {number} value Het aantal.
 * @returns {number} Het afgeronde aantal.
 */
const round3 = (value) => Math.round(value * 1000) / 1000;

/**
 * Controleert en schoont een e-mailadres (leeg mag).
 * @param {*} value De invoer.
 * @returns {string|null} Het schone adres, of null als het niet geldig is.
 */
function cleanEmail(value) {
  const email = cleanText(value, 200);
  return !email || EMAIL_PATTERN.test(email) ? email : null;
}

/**
 * Controleert en schoont de contactpersonen van een leverancier.
 * @param {*} contacts De invoer: [{ name, role, email, phone, mobile }].
 * @returns {{ value?: object[], error?: string, field?: string }} De schone contactpersonen, of een fout.
 */
function sanitizeContacts(contacts) {
  if (!Array.isArray(contacts)) return { error: 'Geef de contactpersonen als lijst.', field: 'contacts' };
  if (contacts.length > MAX_CONTACTS) return { error: `Een leverancier kan hoogstens ${MAX_CONTACTS} contactpersonen hebben.`, field: 'contacts' };
  const value = [];
  for (const entry of contacts) {
    const source = entry && typeof entry === 'object' ? entry : {};
    const name = cleanText(source.name, 120);
    if (!name) return { error: 'Vul bij elke contactpersoon een naam in.', field: 'contacts' };
    const role = cleanText(source.role, 20) || 'overig';
    if (!CONTACT_ROLES.includes(role)) return { error: 'De rol van de contactpersoon is onbekend (verkoop, administratie, logistiek of overig).', field: 'contacts' };
    const email = cleanEmail(source.email);
    if (email === null) return { error: `Het e-mailadres van ${name} is niet geldig.`, field: 'contacts' };
    value.push({ name, role, email, phone: cleanText(source.phone, 40), mobile: cleanText(source.mobile, 40) });
  }
  return { value };
}

/**
 * Controleert en schoont de gegevens van een leverancier.
 * @param {object} input De invoer (algemeen, adres, communicatie, financieel, leveringscondities, contacts en notes).
 * @param {{ partial?: boolean }} [options] Bij een wijziging mogen velden ontbreken.
 * @returns {{ value?: object, error?: string, field?: string }} De schone velden, of een fout.
 */
function sanitizeSupplier(input, { partial = false } = {}) {
  const source = input && typeof input === 'object' ? { ...input } : {};
  // Het oude veld address is nu street.
  if (source.street === undefined && source.address !== undefined) source.street = source.address;
  const value = {};
  /**
   * Moet dit veld gecontroleerd worden? Bij een wijziging alleen als het is meegestuurd.
   * @param {string} key De naam van het veld.
   * @returns {boolean} true als het veld meetelt.
   */
  const has = (key) => !partial || source[key] !== undefined;
  if (has('name')) {
    value.name = cleanText(source.name, 120);
    if (!value.name) return { error: 'Vul de naam van de leverancier in.', field: 'name' };
  }
  for (const [key, , maxLength] of TEXT_FIELDS) if (has(key)) value[key] = cleanText(source[key], maxLength);
  for (const key of ['email', 'orderEmail']) {
    if (!has(key)) continue;
    const email = cleanEmail(source[key]);
    if (email === null) return { error: 'Dit e-mailadres is niet geldig.', field: key };
    value[key] = email;
  }
  // Een veld dat niet is meegestuurd (een aanroep zonder scherm) krijgt een standaard; een veld dat leeg is meegestuurd (het scherm) wordt geweigerd.
  if (has('orderEmail')) {
    if (source.orderEmail === undefined) value.orderEmail = value.email || '';
    else if (!value.orderEmail) return { error: 'Vul het e-mailadres voor bestellingen in.', field: 'orderEmail' };
  }
  if (has('country')) {
    value.country = source.country === undefined ? 'Nederland' : cleanText(source.country, 80);
    if (!value.country) return { error: 'Kies het land van de leverancier.', field: 'country' };
  }
  if (has('currency')) {
    value.currency = source.currency === undefined ? 'EUR' : cleanText(source.currency, 3).toUpperCase();
    if (!CURRENCY_PATTERN.test(value.currency)) return { error: 'Kies de valuta van de leverancier.', field: 'currency' };
  }
  if (has('language')) {
    value.language = cleanText(source.language, 2) || 'nl';
    if (!LANGUAGES.includes(value.language)) return { error: 'De taal is Nederlands, Engels of Duits.', field: 'language' };
  }
  if (has('incoterm')) {
    value.incoterm = cleanText(source.incoterm, 3).toUpperCase();
    if (!INCOTERMS.includes(value.incoterm)) return { error: 'Deze leveringsvoorwaarde (Incoterm) is onbekend.', field: 'incoterm' };
  }
  if (has('prepayment')) value.prepayment = source.prepayment === true || source.prepayment === 1 || source.prepayment === 'true';
  for (const [key, , max, whole, message] of NUMBER_FIELDS) {
    if (!has(key)) continue;
    if (source[key] === undefined || source[key] === null || source[key] === '') { value[key] = null; continue; }
    const number = Number(source[key]);
    if (!Number.isFinite(number) || number < 0 || number > max || (whole && !Number.isInteger(number))) return { error: message, field: key };
    value[key] = whole ? number : Math.round(number * 100) / 100;
  }
  // Een aanroep zonder contactpersonen maar met een contactnaam (het oude veld) maakt één contactpersoon.
  if (!partial && source.contacts === undefined && value.contactName) source.contacts = [{ name: value.contactName, role: 'overig', email: value.email, phone: value.phone }];
  if (has('contacts')) {
    const checked = sanitizeContacts(source.contacts ?? []);
    if (checked.error) return checked;
    value.contacts = checked.value;
  }
  if (partial && source.archived !== undefined) {
    if (typeof source.archived !== 'boolean') return { error: 'Archiveren is ja of nee.', field: 'archived' };
    value.archived = source.archived;
  }
  return { value };
}

/**
 * Leest de levertijd van een leverancier: een heel aantal dagen ("50"), een bereik ("50-60", ook "50 - 60" en "50–60") of leeg.
 * @param {*} value Het getal of de tekst; leeg = onbekend.
 * @param {*} [minimum] Alleen bij een getal: het eerder opgeslagen minimum (geldt alleen als het niet boven het getal ligt).
 * @returns {{ min: ?number, max: ?number, error?: string }} Minimum en maximum (een enkel getal geeft beide gelijk), of een fout.
 */
function parseLeadRange(value, minimum) {
  const message = 'Vul een aantal dagen in, of een bereik zoals 50-60 (hele dagen van 0 tot en met 365, van niet hoger dan tot).';
  if (value === undefined || value === null || String(value).trim() === '') return { min: null, max: null };
  let low;
  let high;
  if (typeof value === 'number') {
    high = value;
    low = Number.isInteger(minimum) && minimum <= high ? minimum : high;
  } else {
    const match = /^(\d{1,4})(?:\s*[-\u2013\u2014]\s*(\d{1,4}))?$/.exec(String(value).trim());
    if (!match) return { min: null, max: null, error: message };
    low = Number(match[1]);
    high = match[2] === undefined ? low : Number(match[2]);
  }
  if (!Number.isInteger(low) || !Number.isInteger(high) || low < 0 || high > 365 || low > high) return { min: null, max: null, error: message };
  return { min: low, max: high };
}

/**
 * Controleert en schoont de inkoopverpakkingen van één leverancier bij één artikel.
 * @param {*} packs De invoer: [{ name, qty, supplierSku, costPrice }]; qty is het aantal stuks in de verpakking.
 * @returns {{ value?: object[], error?: string, field?: string }} De schone verpakkingen, of een fout.
 */
function sanitizePacks(packs) {
  if (!Array.isArray(packs)) return { error: 'Geef de inkoopverpakkingen als lijst.', field: 'packs' };
  if (packs.length > MAX_PACKS_PER_LINK) return { error: `Een leverancier heeft hoogstens ${MAX_PACKS_PER_LINK} inkoopverpakkingen bij een artikel.`, field: 'packs' };
  const value = [];
  const names = new Set();
  for (const pack of packs) {
    const name = cleanText(pack && pack.name, 40);
    if (!name) return { error: 'Geef elke inkoopverpakking een naam, bijvoorbeeld zak of doos.', field: 'packName' };
    if (names.has(name.toLowerCase())) return { error: 'Een inkoopverpakking met deze naam staat er al.', field: 'packName' };
    names.add(name.toLowerCase());
    const qty = Number(pack.qty);
    if (!Number.isInteger(qty) || qty < 2 || qty > MAX_ORDER_QTY) return { error: 'De inhoud van een inkoopverpakking is een heel aantal stuks van minstens 2.', field: 'packQty' };
    let costPrice = null;
    if (pack.costPrice !== undefined && pack.costPrice !== null && pack.costPrice !== '') {
      costPrice = Number(pack.costPrice);
      if (!Number.isFinite(costPrice) || costPrice < 0 || costPrice > MAX_COST_PRICE) return { error: 'De prijs van de inkoopverpakking is niet geldig.', field: 'packCostPrice' };
      costPrice = round4(costPrice);
    }
    value.push({ name, qty, supplierSku: cleanText(pack.supplierSku, 80), costPrice });
  }
  return { value };
}

/**
 * Controleert en schoont de leveranciersregels van één artikel.
 * @param {*} entries De invoer in volgorde van prioriteit: [{ supplierId, supplierSku, costPrice, orderQty, leadDays, stockStatus, preferred }].
 * @returns {{ value?: object[], error?: string, field?: string }} De schone regels, of een fout.
 */
function sanitizeItemSuppliers(entries) {
  if (!Array.isArray(entries)) return { error: 'Geef de leveranciers als lijst.', field: 'suppliers' };
  if (entries.length > MAX_SUPPLIERS_PER_ITEM) return { error: `Een artikel kan hoogstens ${MAX_SUPPLIERS_PER_ITEM} leveranciers hebben.`, field: 'suppliers' };
  const seen = new Set();
  const value = [];
  for (const entry of entries) {
    const supplierId = cleanText(entry && entry.supplierId, 60);
    if (!supplierId) return { error: 'Kies een leverancier.', field: 'supplierId' };
    if (seen.has(supplierId)) return { error: 'Een leverancier staat al bij dit artikel.', field: 'supplierId' };
    seen.add(supplierId);
    let costPrice = null;
    if (entry.costPrice !== undefined && entry.costPrice !== null && entry.costPrice !== '') {
      costPrice = Number(entry.costPrice);
      if (!Number.isFinite(costPrice) || costPrice < 0 || costPrice > MAX_COST_PRICE) return { error: 'De inkoopprijs is niet geldig.', field: 'costPrice' };
      costPrice = round4(costPrice);
    }
    let orderQty = 1;
    if (entry.orderQty !== undefined && entry.orderQty !== null && entry.orderQty !== '') {
      orderQty = Number(entry.orderQty);
      if (!Number.isFinite(orderQty) || orderQty <= 0 || orderQty > MAX_ORDER_QTY) return { error: 'De bestelhoeveelheid moet groter zijn dan 0.', field: 'orderQty' };
      orderQty = round3(orderQty);
    }
    // Levertijd van de leverancier in kalenderdagen (leeg = onbekend), een getal of een bereik zoals "50-60"; dient voor de levertijd in de webshop als het artikel niet op voorraad is.
    const lead = parseLeadRange(entry.leadDays, entry.leadDaysMin);
    if (lead.error) return { error: lead.error, field: 'leadDays' };
    const leadDays = lead.max;
    const leadDaysMin = lead.min;
    const stockStatus = entry.stockStatus === undefined || entry.stockStatus === null ? '' : String(entry.stockStatus);
    if (!STOCK_STATUSES.includes(stockStatus)) return { error: 'De voorraadstatus van de leverancier is onbekend, leverbaar of niet leverbaar.', field: 'stockStatus' };
    const pricing = {};
    // De gegevens van de prijslijst (brutoprijs, korting, moment) komen alleen van de import; het scherm van het artikel stuurt ze niet mee en ze blijven dan staan.
    if (entry.grossPrice !== undefined) pricing.grossPrice = entry.grossPrice === null ? null : round4(Number(entry.grossPrice));
    if (entry.discountPct !== undefined) pricing.discountPct = entry.discountPct === null ? null : round4(Number(entry.discountPct));
    if (entry.priceListAt !== undefined) pricing.priceListAt = entry.priceListAt;
    // De tekst voor de fabrikant en de inkoopverpakkingen blijven staan als de aanroeper ze niet meestuurt (prijslijst, bulkbewerking).
    const maker = {};
    if (entry.supplierProductName !== undefined) maker.supplierProductName = cleanText(entry.supplierProductName, 200);
    if (entry.supplierNote !== undefined) maker.supplierNote = cleanMultiline(entry.supplierNote, 1000);
    if (entry.packs !== undefined) {
      const packs = sanitizePacks(entry.packs);
      if (packs.error) return packs;
      maker.packs = packs.value;
    }
    value.push({ supplierId, supplierSku: cleanText(entry.supplierSku, 80), costPrice, orderQty, leadDays, leadDaysMin, stockStatus, preferred: Boolean(entry.preferred), ...pricing, ...maker });
  }
  // Hoogstens één voorkeur: de eerste die is aangevinkt; zonder voorkeur is de eerste leverancier het.
  const firstPreferred = value.findIndex((entry) => entry.preferred);
  value.forEach((entry, index) => { entry.preferred = index === (firstPreferred >= 0 ? firstPreferred : 0); });
  return { value };
}

// Kolommen die create en update schrijven: API-naam en kolom.
const WRITABLE_COLUMNS = [
  ['name', 'name'], ['email', 'email'], ['orderEmail', 'order_email'], ['country', 'country'], ['language', 'language'],
  ['currency', 'currency'], ['incoterm', 'incoterm'], ['prepayment', 'prepayment'],
  ...TEXT_FIELDS.map(([key, column]) => [key, column]), ...NUMBER_FIELDS.map(([key, column]) => [key, column]),
];

/**
 * De waarde van een veld zoals de database haar wil hebben (ja/nee als 1 of 0, ontbrekend als leeg).
 * @param {object} fields De schone velden.
 * @param {string} key De naam van het veld.
 * @returns {*} De waarde voor de query.
 */
function valueForColumn(fields, key) {
  if (key === 'prepayment') return fields.prepayment ? 1 : 0;
  if (fields[key] === undefined) return NUMBER_FIELDS.some(([numberKey]) => numberKey === key) ? null : '';
  return fields[key];
}

// Kolommen van suppliers die de API teruggeeft.
const SUPPLIER_COLUMNS = `id, code, name, contact_name, email, order_email, phone, website, address, postal_code, city, country, pickup_address, language, chamber_no, vat_no, bank, iban, bic,
  creditor_no, currency, payment_days, prepayment, deposit_pct, min_order_amount, production_days, transport_days, incoterm, franco_amount, customer_no, notes, archived, default_discount_pct, discount_note, vat_status, vat_checked_at`;

/**
 * Zet een getal uit de database om naar een getal, of null als het leeg is.
 * @param {*} value De waarde.
 * @returns {number|null} Het getal.
 */
const numberOrNull = (value) => (value === null || value === undefined ? null : Number(value));

/**
 * Zet een rij uit suppliers om naar het formaat van de API.
 * @param {object} row De rij.
 * @param {number} [itemCount] Aantal artikelen dat de leverancier levert.
 * @param {object[]} [contacts] De contactpersonen (alleen bij één leverancier).
 * @returns {object} De leverancier.
 */
function supplierOf(row, itemCount, contacts) {
  const out = {
    id: row.id, code: row.code, name: row.name, contactName: row.contact_name, email: row.email, orderEmail: row.order_email, phone: row.phone, website: row.website,
    street: row.address, postalCode: row.postal_code, city: row.city, country: row.country, pickupAddress: row.pickup_address, language: row.language,
    chamberNo: row.chamber_no, vatNo: row.vat_no, bank: row.bank, iban: row.iban, bic: row.bic, creditorNo: row.creditor_no, currency: row.currency,
    paymentDays: numberOrNull(row.payment_days), prepayment: Boolean(Number(row.prepayment)), depositPct: numberOrNull(row.deposit_pct), minOrderAmount: numberOrNull(row.min_order_amount),
    productionDays: numberOrNull(row.production_days), transportDays: numberOrNull(row.transport_days), incoterm: row.incoterm, francoAmount: numberOrNull(row.franco_amount),
    customerNo: row.customer_no, notes: row.notes, archived: Boolean(Number(row.archived)),
    defaultDiscountPct: numberOrNull(row.default_discount_pct), discountNote: row.discount_note || '',
    vatStatus: row.vat_status || '', vatCheckedAt: row.vat_checked_at ? String(row.vat_checked_at) : null,
  };
  // Het oude veld address blijft onder dezelfde naam beschikbaar voor schermen die het nog lezen.
  out.address = out.street;
  if (itemCount !== undefined) out.itemCount = itemCount;
  if (contacts) out.contacts = contacts;
  return out;
}

/**
 * Maakt de opslag voor leveranciers.
 * @param {object} db De database.
 * @returns {object} list, get, create, update, remove, forItem, setForItem, preferredByItem.
 */
function createSupplierStore(db) {
  /**
   * Maakt een query klaar.
   * @param {string} sql De query.
   * @returns {object} De voorbereide query.
   */
  const prepare = (sql) => db.prepare(sql);

  /**
   * Zoekt één leverancier van een omgeving.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de leverancier.
   * @returns {object|undefined} De rij.
   */
  function findRow(tenantId, id) {
    return prepare(`SELECT ${SUPPLIER_COLUMNS} FROM suppliers WHERE tenant_id = ? AND id = ?`).get(tenantId, String(id || ''));
  }

  /**
   * Is deze naam al in gebruik (zonder hoofdletters)?
   * @param {string} tenantId Id van de omgeving.
   * @param {string} name De naam.
   * @param {string} [exceptId] Deze leverancier telt niet mee.
   * @returns {boolean} true als de naam bezet is.
   */
  function nameTaken(tenantId, name, exceptId = '') {
    return Boolean(prepare('SELECT id FROM suppliers WHERE tenant_id = ? AND LOWER(name) = LOWER(?) AND id::text <> ?').get(tenantId, name, exceptId));
  }

  /**
   * De contactpersonen van een leverancier, in de volgorde van het scherm.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} supplierId Id van de leverancier.
   * @returns {object[]} De contactpersonen.
   */
  function contactsOf(tenantId, supplierId) {
    return prepare('SELECT name, role, email, phone, mobile FROM supplier_contacts WHERE tenant_id = ? AND supplier_id = ? ORDER BY sort, id')
      .all(tenantId, supplierId).map((row) => ({ name: row.name, role: row.role, email: row.email, phone: row.phone, mobile: row.mobile }));
  }

  /**
   * Vervangt de contactpersonen van een leverancier (binnen de transactie van de aanroeper).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} supplierId Id van de leverancier.
   * @param {object[]} contacts De schone contactpersonen.
   */
  function saveContacts(tenantId, supplierId, contacts) {
    prepare('DELETE FROM supplier_contacts WHERE tenant_id = ? AND supplier_id = ?').run(tenantId, supplierId);
    contacts.forEach((contact, sort) => {
      prepare('INSERT INTO supplier_contacts (id, tenant_id, supplier_id, sort, name, role, email, phone, mobile, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        .run(crypto.randomUUID(), tenantId, supplierId, sort, contact.name, contact.role, contact.email, contact.phone, contact.mobile, currentTimestamp());
    });
  }

  /**
   * Is deze leverancierscode al in gebruik (zonder hoofdletters)?
   * @param {string} tenantId Id van de omgeving.
   * @param {string} code De code.
   * @param {string} [exceptId] Deze leverancier telt niet mee.
   * @returns {boolean} true als de code bezet is.
   */
  function codeTaken(tenantId, code, exceptId = '') {
    return Boolean(prepare('SELECT id FROM suppliers WHERE tenant_id = ? AND LOWER(code) = LOWER(?) AND id::text <> ?').get(tenantId, code, exceptId));
  }

  /**
   * De eerstvolgende vrije leverancierscode (L0001, L0002, ...).
   * @param {string} tenantId Id van de omgeving.
   * @returns {string} De code.
   */
  function nextCode(tenantId) {
    let number = Number(prepare('SELECT COUNT(*) AS n FROM suppliers WHERE tenant_id = ?').get(tenantId).n) + 1;
    while (codeTaken(tenantId, `L${String(number).padStart(4, '0')}`)) number += 1;
    return `L${String(number).padStart(4, '0')}`;
  }

  /**
   * De leveranciers van de omgeving, op naam, met het aantal artikelen per leverancier.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ archived?: boolean }} [options] Ook de gearchiveerde.
   * @returns {object[]} De leveranciers.
   */
  function list(tenantId, { archived = false } = {}) {
    const counts = new Map(prepare('SELECT supplier_id, COUNT(*) AS n FROM item_suppliers WHERE tenant_id = ? GROUP BY supplier_id').all(tenantId).map((row) => [row.supplier_id, Number(row.n)]));
    const rows = prepare(`SELECT ${SUPPLIER_COLUMNS} FROM suppliers WHERE tenant_id = ?${archived ? '' : ' AND archived = 0'}`).all(tenantId);
    const contacts = new Map();
    for (const row of prepare('SELECT supplier_id, name, role, email, phone, mobile FROM supplier_contacts WHERE tenant_id = ? ORDER BY sort, id').all(tenantId)) {
      if (!contacts.has(row.supplier_id)) contacts.set(row.supplier_id, []);
      contacts.get(row.supplier_id).push({ name: row.name, role: row.role, email: row.email, phone: row.phone, mobile: row.mobile });
    }
    return rows.map((row) => supplierOf(row, counts.get(row.id) || 0, contacts.get(row.id) || [])).sort((left, right) => left.name.localeCompare(right.name, 'nl'));
  }

  /**
   * Eén leverancier.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de leverancier.
   * @returns {object|null} De leverancier, of null.
   */
  function get(tenantId, id) {
    const row = findRow(tenantId, id);
    if (!row) return null;
    const count = prepare('SELECT COUNT(*) AS n FROM item_suppliers WHERE tenant_id = ? AND supplier_id = ?').get(tenantId, row.id).n;
    return supplierOf(row, Number(count), contactsOf(tenantId, row.id));
  }

  /**
   * Maakt een leverancier aan.
   * @param {string} tenantId Id van de omgeving.
   * @param {object} input De gegevens.
   * @returns {{ supplier?: object, error?: string, field?: string, status?: number }} De leverancier, of een fout.
   */
  function create(tenantId, input) {
    const checked = sanitizeSupplier(input);
    if (checked.error) return checked;
    const fields = checked.value;
    return transaction(db, () => {
      if (nameTaken(tenantId, fields.name)) return { error: 'Er is al een leverancier met deze naam.', field: 'name', status: 409 };
      if (!fields.code) fields.code = nextCode(tenantId);
      else if (codeTaken(tenantId, fields.code)) return { error: 'Deze leverancierscode is al in gebruik.', field: 'code', status: 409 };
      const id = crypto.randomUUID();
      const timestamp = currentTimestamp();
      const contacts = fields.contacts || [];
      fields.contactName = contacts.length ? contacts[0].name : '';
      const columns = [...WRITABLE_COLUMNS.map(([, column]) => column)];
      prepare(`INSERT INTO suppliers (id, tenant_id, ${columns.join(', ')}, archived, created_at, updated_at) VALUES (?, ?, ${columns.map(() => '?').join(', ')}, 0, ?, ?)`)
        .run(id, tenantId, ...WRITABLE_COLUMNS.map(([key]) => valueForColumn(fields, key)), timestamp, timestamp);
      saveContacts(tenantId, id, contacts);
      return { supplier: get(tenantId, id) };
    });
  }

  /**
   * Wijzigt een leverancier (alleen de meegegeven velden; archived haalt hem uit of terug in de lijst).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de leverancier.
   * @param {object} input De te wijzigen velden.
   * @returns {{ supplier?: object, error?: string, field?: string, status?: number }} De leverancier, of een fout.
   */
  function update(tenantId, id, input) {
    const checked = sanitizeSupplier(input, { partial: true });
    if (checked.error) return checked;
    const fields = checked.value;
    return transaction(db, () => {
      const row = findRow(tenantId, id);
      if (!row) return { error: 'not_found', status: 404 };
      if (fields.name !== undefined && nameTaken(tenantId, fields.name, row.id)) return { error: 'Er is al een leverancier met deze naam.', field: 'name', status: 409 };
      if (fields.code !== undefined) {
        if (!fields.code) return { error: 'Vul de leverancierscode in.', field: 'code', status: 400 };
        if (codeTaken(tenantId, fields.code, row.id)) return { error: 'Deze leverancierscode is al in gebruik.', field: 'code', status: 409 };
      }
      if (fields.contacts) fields.contactName = fields.contacts.length ? fields.contacts[0].name : '';
      const changed = WRITABLE_COLUMNS.filter(([key]) => fields[key] !== undefined);
      const sets = changed.map(([, column]) => `${column} = ?`);
      const params = changed.map(([key]) => valueForColumn(fields, key));
      if (fields.archived !== undefined) { sets.push('archived = ?'); params.push(fields.archived ? 1 : 0); }
      prepare(`UPDATE suppliers SET ${[...sets, 'updated_at = ?'].join(', ')} WHERE tenant_id = ? AND id = ?`).run(...params, currentTimestamp(), tenantId, row.id);
      if (fields.contacts) saveContacts(tenantId, row.id, fields.contacts);
      return { supplier: get(tenantId, row.id) };
    });
  }

  /**
   * Verwijdert een leverancier; hangt hij aan artikelen, dan wordt hij gearchiveerd.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de leverancier.
   * @returns {{ deleted?: boolean, archived?: boolean, name?: string }|null} De uitkomst, of null als hij niet bestaat.
   */
  function remove(tenantId, id) {
    return transaction(db, () => {
      const row = findRow(tenantId, id);
      if (!row) return null;
      const linked = prepare(`SELECT (EXISTS (SELECT 1 FROM item_suppliers WHERE tenant_id = ? AND supplier_id = ?)
        OR EXISTS (SELECT 1 FROM purchase_orders WHERE tenant_id = ? AND supplier_id = ?)) AS n`).get(tenantId, row.id, tenantId, row.id).n;
      if (linked) {
        prepare('UPDATE suppliers SET archived = 1, updated_at = ? WHERE tenant_id = ? AND id = ?').run(currentTimestamp(), tenantId, row.id);
        return { archived: true, name: row.name };
      }
      prepare('DELETE FROM supplier_contacts WHERE tenant_id = ? AND supplier_id = ?').run(tenantId, row.id);
      prepare('DELETE FROM supplier_discount_rules WHERE tenant_id = ? AND supplier_id = ?').run(tenantId, row.id);
      prepare('DELETE FROM supplier_price_changes WHERE tenant_id = ? AND supplier_id = ?').run(tenantId, row.id);
      prepare('DELETE FROM supplier_price_lists WHERE tenant_id = ? AND supplier_id = ?').run(tenantId, row.id);
      prepare('DELETE FROM suppliers WHERE tenant_id = ? AND id = ?').run(tenantId, row.id);
      return { deleted: true, name: row.name };
    });
  }

  /**
   * De inkoopverpakkingen van een artikel, per leverancier.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} itemId Id van het artikel.
   * @returns {Map<string, object[]>} Leverancier-id naar zijn verpakkingen [{ name, qty, supplierSku, costPrice }], in de volgorde van het scherm.
   */
  function packsOf(tenantId, itemId) {
    const map = new Map();
    for (const row of prepare('SELECT supplier_id, name, qty, supplier_sku, cost_price FROM item_supplier_packs WHERE tenant_id = ? AND item_id = ? ORDER BY position, created_at, id').all(tenantId, itemId)) {
      if (!map.has(row.supplier_id)) map.set(row.supplier_id, []);
      map.get(row.supplier_id).push({ name: row.name, qty: Number(row.qty), supplierSku: row.supplier_sku, costPrice: numberOrNull(row.cost_price) });
    }
    return map;
  }

  /**
   * De leveranciers van één artikel (op prioriteit: voorkeur eerst, dan de backups).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} itemId Id van het artikel.
   * @returns {object[]|null} De regels, of null als het artikel niet bestaat.
   */
  function forItem(tenantId, itemId) {
    const item = prepare('SELECT id FROM stock_items WHERE tenant_id = ? AND id = ?').get(tenantId, String(itemId || ''));
    if (!item) return null;
    const rows = prepare(`SELECT l.supplier_id, l.supplier_sku, l.supplier_product_name, l.supplier_note, l.cost_price, l.gross_price, l.discount_pct, l.price_list_at, l.order_qty, l.lead_days, l.lead_days_min, l.preferred, l.rank, l.stock_status, s.name AS supplier_name, s.archived AS supplier_archived
      FROM item_suppliers l JOIN suppliers s ON s.tenant_id = l.tenant_id AND s.id = l.supplier_id
      WHERE l.tenant_id = ? AND l.item_id = ?
      ORDER BY l.rank, l.created_at, l.id`).all(tenantId, item.id);
    const packsBySupplier = packsOf(tenantId, item.id);
    return rows.map((row) => ({
      supplierProductName: row.supplier_product_name, supplierNote: row.supplier_note, packs: packsBySupplier.get(row.supplier_id) || [],
      supplierId: row.supplier_id, supplierName: row.supplier_name, supplierArchived: Boolean(Number(row.supplier_archived)), supplierSku: row.supplier_sku,
      costPrice: row.cost_price == null ? null : Number(row.cost_price), orderQty: Number(row.order_qty), leadDays: row.lead_days == null ? null : Number(row.lead_days), leadDaysMin: row.lead_days == null ? null : Number(row.lead_days_min ?? row.lead_days), preferred: Boolean(Number(row.preferred)),
      rank: Number(row.rank), stockStatus: row.stock_status, grossPrice: numberOrNull(row.gross_price), discountPct: numberOrNull(row.discount_pct), priceListAt: row.price_list_at || null,
    }));
  }

  /**
   * Vervangt de leveranciers van een artikel door de opgegeven lijst.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} itemId Id van het artikel.
   * @param {*} entries De regels: [{ supplierId, supplierSku, costPrice, orderQty, preferred }].
   * @param {{ nested?: boolean }} [options] Binnen de transactie van de aanroeper.
   * @returns {{ suppliers?: object[], error?: string, field?: string, status?: number }} De nieuwe lijst, of een fout.
   */
  function setForItem(tenantId, itemId, entries, { nested = false } = {}) {
    const checked = sanitizeItemSuppliers(entries);
    if (checked.error) return checked;
    /**
     * Voert het werk uit in een eigen transactie, of binnen die van de aanroeper.
     * @param {Function} work Het werk.
     * @returns {*} De uitkomst van het werk.
     */
    const run = (work) => (nested ? work() : transaction(db, work));
    return run(() => {
      const item = prepare('SELECT id, is_group FROM stock_items WHERE tenant_id = ? AND id = ?').get(tenantId, String(itemId || ''));
      if (!item) return { error: 'not_found', status: 404 };
      if (Number(item.is_group) && checked.value.length) return { error: 'Een artikelgroep heeft geen eigen leverancier; stel die in bij de subartikelen.', field: 'suppliers', status: 409 };
      if (checked.value.length) {
        const ids = checked.value.map((entry) => entry.supplierId);
        const known = prepare(`SELECT id, archived FROM suppliers WHERE tenant_id = ? AND id IN (${ids.map(() => '?').join(', ')})`).all(tenantId, ...ids);
        const unknown = ids.find((id) => !known.some((row) => row.id === id));
        if (unknown) return { error: 'Deze leverancier bestaat niet.', field: 'supplierId', status: 404 };
        // Een gearchiveerde leverancier mag niet nieuw bij een artikel; bestaande koppelingen blijven staan.
        const already = new Set(prepare('SELECT supplier_id FROM item_suppliers WHERE tenant_id = ? AND item_id = ?').all(tenantId, item.id).map((row) => row.supplier_id));
        if (known.some((row) => Number(row.archived) && !already.has(row.id))) return { error: 'Deze leverancier is gearchiveerd; zet hem eerst terug uit het archief.', field: 'supplierId', status: 409 };
      }
      const oldPacks = packsOf(tenantId, item.id);
      const oldPricing = new Map(prepare('SELECT supplier_id, gross_price, discount_pct, price_list_at, supplier_product_name, supplier_note FROM item_suppliers WHERE tenant_id = ? AND item_id = ?').all(tenantId, item.id).map((row) => [row.supplier_id, row]));
      prepare('DELETE FROM item_suppliers WHERE tenant_id = ? AND item_id = ?').run(tenantId, item.id);
      prepare('DELETE FROM item_supplier_packs WHERE tenant_id = ? AND item_id = ?').run(tenantId, item.id);
      const timestamp = currentTimestamp();
      // De aangevinkte voorkeur gaat vooraan; de rest houdt de volgorde van de lijst (backup 1, backup 2, ...).
      const ordered = [...checked.value.filter((entry) => entry.preferred), ...checked.value.filter((entry) => !entry.preferred)];
      ordered.forEach((entry, rank) => {
        const before = oldPricing.get(entry.supplierId);
        const grossPrice = entry.grossPrice !== undefined ? entry.grossPrice : (before ? before.gross_price : null);
        const discountPct = entry.discountPct !== undefined ? entry.discountPct : (before ? before.discount_pct : null);
        const priceListAt = entry.priceListAt !== undefined ? entry.priceListAt : (before ? before.price_list_at : null);
        const productName = entry.supplierProductName !== undefined ? entry.supplierProductName : (before ? before.supplier_product_name : '');
        const note = entry.supplierNote !== undefined ? entry.supplierNote : (before ? before.supplier_note : '');
        prepare('INSERT INTO item_suppliers (id, tenant_id, item_id, supplier_id, supplier_sku, supplier_product_name, supplier_note, cost_price, gross_price, discount_pct, price_list_at, order_qty, lead_days, lead_days_min, stock_status, rank, preferred, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
          .run(crypto.randomUUID(), tenantId, item.id, entry.supplierId, entry.supplierSku, productName, note, entry.costPrice, grossPrice, discountPct, priceListAt, entry.orderQty, entry.leadDays, entry.leadDaysMin, entry.stockStatus, rank, rank === 0 ? 1 : 0, timestamp);
        (entry.packs !== undefined ? entry.packs : oldPacks.get(entry.supplierId) || []).forEach((pack, position) => {
          prepare('INSERT INTO item_supplier_packs (id, tenant_id, item_id, supplier_id, name, qty, supplier_sku, cost_price, position, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            .run(crypto.randomUUID(), tenantId, item.id, entry.supplierId, pack.name, pack.qty, pack.supplierSku, pack.costPrice, position, timestamp);
        });
      });
      return { suppliers: forItem(tenantId, item.id) };
    });
  }

  /**
   * Onthoudt de artikelnummers van een leverancier bij hun artikelen, binnen de transactie van de aanroeper.
   * Bestaat een koppeling al, dan blijft wat er staat (alleen een leeg nummer wordt gevuld); anders komt er een
   * koppeling bij (de voorkeur als het artikel nog geen leverancier had). Een artikelgroep krijgt niets.
   * Twee leesquery's voor alle regels samen, daarna alleen schrijven wat nieuw is.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} supplierId Id van de leverancier.
   * @param {Array<{ itemId: string, supplierSku: string }>} entries Artikel en artikelnummer van de leverancier.
   * @returns {void}
   */
  function rememberSkus(tenantId, supplierId, entries) {
    const wanted = new Map();
    for (const entry of entries) {
      const cleanSku = cleanText(entry.supplierSku, 80);
      if (cleanSku && entry.itemId && !wanted.has(entry.itemId)) wanted.set(entry.itemId, cleanSku);
    }
    if (!wanted.size) return;
    const ids = [...wanted.keys()];
    const marks = ids.map(() => '?').join(', ');
    const subItemParents = new Set(prepare(`SELECT id FROM stock_items WHERE tenant_id = ? AND is_group = 1 AND id IN (${marks})`).all(tenantId, ...ids).map((row) => row.id));
    const known = new Set(prepare(`SELECT id FROM stock_items WHERE tenant_id = ? AND id IN (${marks})`).all(tenantId, ...ids).map((row) => row.id));
    const links = prepare(`SELECT id, item_id, supplier_id, supplier_sku FROM item_suppliers WHERE tenant_id = ? AND item_id IN (${marks})`).all(tenantId, ...ids);
    const linksOf = new Map();
    for (const link of links) {
      if (!linksOf.has(link.item_id)) linksOf.set(link.item_id, []);
      linksOf.get(link.item_id).push(link);
    }
    for (const [itemId, cleanSku] of wanted) {
      if (!known.has(itemId) || subItemParents.has(itemId)) continue;
      const existing = linksOf.get(itemId) || [];
      const own = existing.find((link) => link.supplier_id === supplierId);
      if (own) {
        if (!own.supplier_sku) prepare('UPDATE item_suppliers SET supplier_sku = ? WHERE tenant_id = ? AND id = ?').run(cleanSku, tenantId, own.id);
        continue;
      }
      if (existing.length >= MAX_SUPPLIERS_PER_ITEM) continue;
      prepare(`INSERT INTO item_suppliers (id, tenant_id, item_id, supplier_id, supplier_sku, cost_price, order_qty, rank, preferred, created_at)
        VALUES (?, ?, ?, ?, ?, NULL, 1, ?, ?, ?)`).run(crypto.randomUUID(), tenantId, itemId, supplierId, cleanSku, existing.length, existing.length ? 0 : 1, currentTimestamp());
    }
  }

  /**
   * De artikelnummers van een leverancier, om gelezen documentregels te herkennen.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} supplierId Id van de leverancier.
   * @returns {Array<{ itemId: string, supplierSku: string }>} Artikel-id en artikelnummer van de leverancier (alleen gevulde nummers).
   */
  function skusOf(tenantId, supplierId) {
    return prepare("SELECT item_id, supplier_sku FROM item_suppliers WHERE tenant_id = ? AND supplier_id = ? AND supplier_sku <> ''").all(tenantId, supplierId)
      .map((row) => ({ itemId: row.item_id, supplierSku: row.supplier_sku }));
  }

  // Het bestelvoorstel gebruikt de backup alleen als de voorkeur niet leverbaar is; de voorkeur zelf (en daarmee de verkoopprijs)
  // verandert daar nooit door. Zie ook backupItemIds in purchase-orders.js.
  /**
   * De leverancier waarbij het bestelvoorstel per artikel bestelt: de voorkeur, of de eerste backup die niet op
   * "niet leverbaar" staat als de voorkeur dat wel is. Zijn alle leveranciers niet leverbaar, dan blijft het de voorkeur
   * (met `allUnavailable`). Gearchiveerde leveranciers tellen niet mee.
   * @param {string} tenantId Id van de omgeving.
   * @returns {Map<string, object>} Artikel-id naar { supplierId, supplierName, supplierSku, costPrice, orderQty, backup, allUnavailable, preferredSupplier }.
   * Bij een backup staat in `preferredSupplier` de voorkeur ({ supplierId, supplierName, costPrice, orderQty }).
   */
  function preferredByItem(tenantId) {
    const rows = prepare(`SELECT l.item_id, l.supplier_id, l.supplier_sku, l.cost_price, l.order_qty, l.stock_status, s.name AS supplier_name
      FROM item_suppliers l JOIN suppliers s ON s.tenant_id = l.tenant_id AND s.id = l.supplier_id
      WHERE l.tenant_id = ? AND s.archived = 0 ORDER BY l.item_id, l.rank, l.created_at, l.id`).all(tenantId);
    const byItem = new Map();
    for (const row of rows) {
      if (!byItem.has(row.item_id)) byItem.set(row.item_id, []);
      byItem.get(row.item_id).push({
        supplierId: row.supplier_id, supplierName: row.supplier_name, supplierSku: row.supplier_sku, unavailable: row.stock_status === 'out',
        costPrice: row.cost_price == null ? null : Number(row.cost_price), orderQty: Number(row.order_qty),
      });
    }
    const out = new Map();
    for (const [itemId, candidates] of byItem) {
      const main = candidates[0];
      const chosen = candidates.find((candidate) => !candidate.unavailable);
      const pick = chosen || main;
      const { unavailable, ...fields } = pick;
      const backup = pick !== main;
      out.set(itemId, {
        ...fields, backup, allUnavailable: !chosen,
        preferredSupplier: backup ? { supplierId: main.supplierId, supplierName: main.supplierName, costPrice: main.costPrice, orderQty: main.orderQty } : null,
      });
    }
    return out;
  }

  /**
   * De koppelingen van één leverancier en van alle andere leveranciers per artikel, om een prijslijst te controleren en te verwerken (één query).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} supplierId Id van de leverancier.
   * @returns {{ links: Map<string, object>, linked: Set<string>, entriesByItem: Map<string, object[]> }} De koppelingen van deze leverancier per artikel-id (artikelnummer, prijs, bestelhoeveelheid, levertijd, voorkeur), alle artikelen met minstens één leverancier en per artikel alle koppelingen op volgorde van prioriteit (zoals `setForItem` ze verwacht).
   */
  function priceListContext(tenantId, supplierId) {
    const wanted = String(supplierId);
    const rows = prepare('SELECT item_id, supplier_id, supplier_sku, cost_price, gross_price, discount_pct, price_list_at, order_qty, lead_days, lead_days_min, stock_status, preferred FROM item_suppliers WHERE tenant_id = ? ORDER BY item_id, rank, created_at, id').all(tenantId);
    const links = new Map();
    const entriesByItem = new Map();
    for (const row of rows) {
      const entry = { supplierId: row.supplier_id, supplierSku: row.supplier_sku, costPrice: row.cost_price == null ? null : Number(row.cost_price), grossPrice: numberOrNull(row.gross_price), discountPct: numberOrNull(row.discount_pct), priceListAt: row.price_list_at || null, orderQty: Number(row.order_qty), leadDays: row.lead_days == null ? null : Number(row.lead_days), leadDaysMin: row.lead_days == null ? null : Number(row.lead_days_min ?? row.lead_days), stockStatus: row.stock_status, preferred: Boolean(Number(row.preferred)) };
      if (!entriesByItem.has(row.item_id)) entriesByItem.set(row.item_id, []);
      entriesByItem.get(row.item_id).push(entry);
      if (row.supplier_id === wanted) links.set(row.item_id, entry);
    }
    return { links, linked: new Set(entriesByItem.keys()), entriesByItem };
  }

  /**
   * Voert werk uit in één transactie: een gegooide fout draait alles terug.
   * @param {Function} work Het werk (mag `setForItem`/`addCostPrice` met `{ nested: true }` aanroepen).
   * @returns {*} De uitkomst van het werk.
   */
  function atomically(work) {
    return transaction(db, work);
  }

  /**
   * De kortingsuitzonderingen van een leverancier (per categorie of per artikel) met de namen om te tonen.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} supplierId Id van de leverancier.
   * @returns {Array<{ categoryId: ?string, categoryName: string, itemId: ?string, itemCode: string, itemName: string, discountPct: number }>} De uitzonderingen.
   */
  function discountRulesOf(tenantId, supplierId) {
    return prepare(`SELECT r.category_id, r.item_id, r.discount_pct, c.name AS category_name, i.code AS item_code, i.name AS item_name
      FROM supplier_discount_rules r
      LEFT JOIN item_categories c ON c.tenant_id = r.tenant_id AND c.id = r.category_id
      LEFT JOIN stock_items i ON i.tenant_id = r.tenant_id AND i.id = r.item_id
      WHERE r.tenant_id = ? AND r.supplier_id = ? ORDER BY r.item_id IS NULL DESC, i.code, c.name`).all(tenantId, supplierId)
      .map((row) => ({ categoryId: row.category_id || null, categoryName: row.category_name || '', itemId: row.item_id || null, itemCode: row.item_code || '', itemName: row.item_name || '', discountPct: Number(row.discount_pct) }));
  }

  /**
   * Vervangt de kortingsuitzonderingen van een leverancier (alles of niets).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} supplierId Id van de leverancier.
   * @param {*} rules De uitzonderingen: [{ categoryId | itemId, discountPct }].
   * @returns {{ rules?: object[], error?: string, status?: number }} De nieuwe lijst, of een fout.
   */
  function setDiscountRules(tenantId, supplierId, rules) {
    if (!Array.isArray(rules)) return { error: 'Geef de uitzonderingen als lijst.', status: 400 };
    if (rules.length > MAX_DISCOUNT_RULES) return { error: `Hoogstens ${MAX_DISCOUNT_RULES} uitzonderingen per leverancier.`, status: 400 };
    const clean = [];
    const seen = new Set();
    for (const rule of rules) {
      const categoryId = rule && rule.categoryId ? String(rule.categoryId) : null;
      // Het scherm geeft de artikelcode op; die wordt hier opgezocht.
      const itemByCode = rule && rule.itemCode ? prepare('SELECT id FROM stock_items WHERE tenant_id = ? AND code = ?').get(tenantId, cleanText(rule.itemCode, 40).toUpperCase()) : null;
      if (rule && rule.itemCode && !itemByCode) return { error: `Artikel ${cleanText(rule.itemCode, 40)} bestaat niet.`, status: 400 };
      const itemId = itemByCode ? itemByCode.id : (rule && rule.itemId ? String(rule.itemId) : null);
      if (Boolean(categoryId) === Boolean(itemId)) return { error: 'Kies per uitzondering een categorie of een artikel.', status: 400 };
      if (!UUID_PATTERN.test(categoryId || itemId || '')) return { error: 'Een categorie of artikel is onbekend.', status: 400 };
      const pct = Number(rule.discountPct);
      if (rule.discountPct === '' || rule.discountPct === null || !Number.isFinite(pct) || pct < 0 || pct >= 100) return { error: 'De korting van een uitzondering is een percentage van 0 tot 100.', status: 400 };
      const key = categoryId ? `c:${categoryId}` : `i:${itemId}`;
      if (seen.has(key)) return { error: 'Een categorie of artikel staat er twee keer in.', status: 400 };
      seen.add(key);
      clean.push({ categoryId, itemId, discountPct: Math.round(pct * 100) / 100 });
    }
    return transaction(db, () => {
      if (!findRow(tenantId, supplierId)) return { error: 'not_found', status: 404 };
      for (const rule of clean) {
        const table = rule.categoryId ? 'item_categories' : 'stock_items';
        if (!prepare(`SELECT id FROM ${table} WHERE tenant_id = ? AND id = ?`).get(tenantId, rule.categoryId || rule.itemId)) return { error: 'Een categorie of artikel is onbekend.', status: 400 };
      }
      prepare('DELETE FROM supplier_discount_rules WHERE tenant_id = ? AND supplier_id = ?').run(tenantId, supplierId);
      for (const rule of clean) {
        prepare('INSERT INTO supplier_discount_rules (id, tenant_id, supplier_id, category_id, item_id, discount_pct, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
          .run(crypto.randomUUID(), tenantId, supplierId, rule.categoryId, rule.itemId, rule.discountPct, currentTimestamp());
      }
      return { rules: discountRulesOf(tenantId, supplierId) };
    });
  }

  /**
   * De onthouden kolomkeuze van de prijslijst van een leverancier.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} supplierId Id van de leverancier.
   * @returns {Object<string, string>} Veld naar kolomkop (leeg als er niets is onthouden).
   */
  function priceListMapping(tenantId, supplierId) {
    const row = prepare('SELECT price_list_mapping FROM suppliers WHERE tenant_id = ? AND id = ?').get(tenantId, supplierId);
    try {
      const parsed = JSON.parse((row && row.price_list_mapping) || '{}');
      return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
    } catch {
      return {};
    }
  }

  /**
   * Onthoudt de kolomkeuze van de prijslijst van een leverancier.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} supplierId Id van de leverancier.
   * @param {Object<string, string>} mapping Veld naar kolomkop.
   * @returns {void}
   */
  function savePriceListMapping(tenantId, supplierId, mapping) {
    prepare('UPDATE suppliers SET price_list_mapping = ? WHERE tenant_id = ? AND id = ?').run(JSON.stringify(mapping), tenantId, supplierId);
  }

  /**
   * Zet een prijs klaar die op een latere dag ingaat (vervangt een eerder klaargezette prijs van dezelfde koppeling).
   * @param {string} tenantId Id van de omgeving.
   * @param {{ supplierId: string, itemId: string, listId: string, effectiveOn: string, supplierSku: string, grossPrice: ?number, discountPct: ?number, costPrice: number }} change De prijs.
   * @returns {void}
   */
  function planChange(tenantId, change) {
    prepare('DELETE FROM supplier_price_changes WHERE tenant_id = ? AND supplier_id = ? AND item_id = ?').run(tenantId, change.supplierId, change.itemId);
    prepare(`INSERT INTO supplier_price_changes (id, tenant_id, supplier_id, item_id, list_id, effective_on, supplier_sku, gross_price, discount_pct, cost_price, created_at)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`).run(crypto.randomUUID(), tenantId, change.supplierId, change.itemId, change.listId, change.effectiveOn, change.supplierSku, change.grossPrice, change.discountPct, change.costPrice, currentTimestamp());
  }

  /**
   * De klaargezette prijzen van een leverancier, of alle die vandaag of eerder ingaan.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ supplierId?: string, dueOn?: string }} [filter] Alleen deze leverancier, en/of alleen wat op of voor deze dag ingaat.
   * @returns {object[]} De prijzen: id, supplierId, itemId, effectiveOn, supplierSku, grossPrice, discountPct, costPrice.
   */
  function plannedChanges(tenantId, { supplierId = '', dueOn = '' } = {}) {
    const params = [tenantId, ...(supplierId ? [supplierId] : []), ...(dueOn ? [dueOn] : [])];
    return prepare(`SELECT c.id, c.supplier_id, c.item_id, c.effective_on, c.supplier_sku, c.gross_price, c.discount_pct, c.cost_price, i.code AS item_code, i.name AS item_name
      FROM supplier_price_changes c JOIN stock_items i ON i.tenant_id = c.tenant_id AND i.id = c.item_id
      WHERE c.tenant_id = ?${supplierId ? ' AND c.supplier_id = ?' : ''}${dueOn ? ' AND c.effective_on <= ?' : ''} ORDER BY c.effective_on, i.code`).all(...params).map((row) => ({
      id: row.id, supplierId: row.supplier_id, itemId: row.item_id, effectiveOn: row.effective_on, supplierSku: row.supplier_sku, grossPrice: numberOrNull(row.gross_price),
      discountPct: numberOrNull(row.discount_pct), costPrice: Number(row.cost_price), itemCode: row.item_code, itemName: row.item_name,
    }));
  }

  /**
   * Haalt een klaargezette prijs weg (na het doorvoeren, of omdat de koppeling weg is).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de klaargezette prijs.
   * @returns {void}
   */
  function dropChange(tenantId, id) {
    prepare('DELETE FROM supplier_price_changes WHERE tenant_id = ? AND id = ?').run(tenantId, id);
  }

  /**
   * Haalt de klaargezette prijs van één koppeling weg (een nieuwere lijst die direct is doorgevoerd gaat voor).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} supplierId Id van de leverancier.
   * @param {string} itemId Id van het artikel.
   * @returns {void}
   */
  function dropPlannedFor(tenantId, supplierId, itemId) {
    prepare('DELETE FROM supplier_price_changes WHERE tenant_id = ? AND supplier_id = ? AND item_id = ?').run(tenantId, supplierId, itemId);
  }

  /**
   * Legt een ingelezen prijslijst vast in de historie.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ supplierId: string, effectiveOn: string, fileName: string, changed: number, added: number, archived: number, skipped: number, createdBy: string }} entry De samenvatting.
   * @returns {string} Id van de nieuwe regel.
   */
  function recordList(tenantId, entry) {
    const id = crypto.randomUUID();
    prepare(`INSERT INTO supplier_price_lists (id, tenant_id, supplier_id, effective_on, file_name, changed, added, archived, skipped, created_by, created_at)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`).run(id, tenantId, entry.supplierId, entry.effectiveOn, cleanText(entry.fileName, 200), entry.changed, entry.added, entry.archived, entry.skipped, cleanText(entry.createdBy, 120), currentTimestamp());
    return id;
  }

  /**
   * Vult de aantallen van een prijslijst in nadat hij is doorgevoerd.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} listId Id van de prijslijst.
   * @param {{ changed: number, added: number, archived: number, skipped: number }} counts De aantallen.
   * @returns {void}
   */
  function finishList(tenantId, listId, counts) {
    prepare('UPDATE supplier_price_lists SET changed = ?, added = ?, archived = ?, skipped = ? WHERE tenant_id = ? AND id = ?').run(counts.changed, counts.added, counts.archived, counts.skipped, tenantId, listId);
  }

  /**
   * De laatst ingelezen prijslijsten van een leverancier (nieuwste eerst).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} supplierId Id van de leverancier.
   * @returns {object[]} De lijsten: id, effectiveOn, fileName, changed, added, archived, skipped, createdBy, createdAt.
   */
  function listHistory(tenantId, supplierId) {
    return prepare(`SELECT id, effective_on, file_name, changed, added, archived, skipped, created_by, created_at FROM supplier_price_lists
      WHERE tenant_id = ? AND supplier_id = ? ORDER BY created_at DESC LIMIT 20`).all(tenantId, supplierId).map((row) => ({
      id: row.id, effectiveOn: row.effective_on, fileName: row.file_name, changed: Number(row.changed), added: Number(row.added), archived: Number(row.archived), skipped: Number(row.skipped), createdBy: row.created_by, createdAt: row.created_at,
    }));
  }

  return { list, get, create, update, remove, forItem, setForItem, preferredByItem, rememberSkus, skusOf, priceListContext, atomically, discountRulesOf, setDiscountRules, priceListMapping, savePriceListMapping, planChange, plannedChanges, dropChange, dropPlannedFor, recordList, finishList, listHistory };
}

/**
 * Hangt de routes voor leveranciers aan de app (recht voorraad).
 * @param {object} app De Express-app.
 * @param {{ suppliers: object, requireRight: Function, requireJson: Function, audit: Function, vatChecks?: object }} ctx De opslag en hulpfuncties van de server; vatChecks = de btw-controle bij VIES (verkoop/vat-checks.js; zonder geen controle).
 * @returns {void}
 */
function registerSupplierRoutes(app, ctx) {
  const { suppliers, requireRight, requireJson, audit, vatChecks } = ctx;
  const viesPerUser = createRateLimiter({ windowMs: 60 * 1000, max: 20, keyFn: (req) => `vies-leverancier:${req.user.tenant_id}|${req.user.id}` });
  const requireStock = requireRight('voorraad');
  /**
   * De actieve omgeving van het verzoek.
   * @param {object} req Het verzoek.
   * @returns {string} Id van de omgeving.
   */
  const tenantOf = (req) => req.tenantId || req.user.tenant_id;
  /**
   * Stuurt 404 terug.
   * @param {object} res Het antwoord.
   * @param {string} what Wat niet gevonden is.
   * @returns {void}
   */
  const notFound = (res, what) => res.status(404).json({ error: 'not_found', message: `${what} niet gevonden.` });
  /**
   * Stuurt een fout uit de opslag terug (404, 409 of 400 met het veld).
   * @param {object} res Het antwoord.
   * @param {{ error: string, status?: number, field?: string }} out De fout.
   * @param {string} what Wat bij een 404 niet gevonden is.
   * @returns {void}
   */
  const fail = (res, out, what) => (out.status === 404 && out.error === 'not_found' ? notFound(res, what)
    : res.status(out.status || 400).json({ error: out.status === 409 ? 'conflict' : 'invalid', message: out.error, field: out.field }));

  /**
   * Controleert na het opslaan het btw-nummer bij VIES (alleen als het nummer is opgegeven of gewijzigd) en geeft de leverancier met de uitslag terug.
   * @param {string} tenantId De omgeving.
   * @param {object} supplier De opgeslagen leverancier.
   * @param {boolean} changed Of het btw-nummer bij deze aanroep is opgegeven of gewijzigd.
   * @returns {Promise<object>} De leverancier met vatStatus en vatCheckedAt.
   */
  async function withVatCheck(tenantId, supplier, changed) {
    if (!vatChecks || !changed) return supplier;
    const result = await vatChecks.record('suppliers', tenantId, supplier.id, supplier.vatNo);
    return { ...supplier, vatStatus: result.status, vatCheckedAt: result.checkedAt };
  }

  app.get('/api/suppliers', requireStock, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.json({ items: suppliers.list(tenantOf(req), { archived: req.query.archived === '1' }) });
  });

  /**
   * Zoekt een btw-nummer op bij VIES voor het leveranciersformulier: geeft de uitslag, de naam en het adres die VIES kent. Schrijft niets; max. 20 vragen per minuut per gebruiker.
   */
  app.get('/api/suppliers/vat-lookup', requireStock, (req, res, next) => {
    if (!vatChecks) return notFound(res, 'Btw-controle');
    return viesPerUser(req, res, async () => {
      try {
        const found = await vatChecks.lookup(tenantOf(req), String(req.query.vatNumber || ''));
        if (found.error) return res.status(400).json({ error: 'invalid', message: found.error, field: 'vatNo' });
        return res.set('Cache-Control', 'no-store').json(found);
      } catch (error) {
        return next(error);
      }
    });
  });

  /** Controleert het opgeslagen btw-nummer van een leverancier opnieuw bij VIES en bewaart de uitslag. */
  app.post('/api/suppliers/:id/vat-check', requireStock, (req, res, next) => {
    const supplier = suppliers.get(tenantOf(req), req.params.id);
    if (!supplier || !vatChecks) return notFound(res, 'Leverancier');
    return viesPerUser(req, res, async () => {
      try {
        res.set('Cache-Control', 'no-store').json(await withVatCheck(tenantOf(req), supplier, true));
      } catch (error) {
        next(error);
      }
    });
  });

  app.post('/api/suppliers', requireJson, requireStock, async (req, res) => {
    const out = suppliers.create(tenantOf(req), req.body);
    if (out.error) return fail(res, out, 'Leverancier');
    audit(req, 'leverancier_aangemaakt', { name: out.supplier.name });
    res.status(201).json(await withVatCheck(tenantOf(req), out.supplier, Boolean(out.supplier.vatNo)));
  });

  app.patch('/api/suppliers/:id', requireJson, requireStock, async (req, res) => {
    const before = suppliers.get(tenantOf(req), req.params.id);
    const out = suppliers.update(tenantOf(req), req.params.id, req.body);
    if (out.error) return fail(res, out, 'Leverancier');
    audit(req, 'leverancier_gewijzigd', { name: out.supplier.name });
    const vatChanged = !before || String(before.vatNo || '') !== String(out.supplier.vatNo || '');
    res.json(await withVatCheck(tenantOf(req), out.supplier, vatChanged));
  });

  app.delete('/api/suppliers/:id', requireStock, (req, res) => {
    const out = suppliers.remove(tenantOf(req), req.params.id);
    if (!out) return notFound(res, 'Leverancier');
    audit(req, out.archived ? 'leverancier_gearchiveerd' : 'leverancier_verwijderd', { name: out.name });
    res.json(out.archived ? { archived: true } : { deleted: true });
  });

  app.get('/api/suppliers/:id/discount-rules', requireStock, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    if (!suppliers.get(tenantOf(req), req.params.id)) return notFound(res, 'Leverancier');
    res.json({ items: suppliers.discountRulesOf(tenantOf(req), req.params.id) });
  });

  app.put('/api/suppliers/:id/discount-rules', requireJson, requireStock, (req, res) => {
    const out = suppliers.setDiscountRules(tenantOf(req), req.params.id, req.body && req.body.rules);
    if (out.error) return out.status === 404 ? notFound(res, 'Leverancier') : res.status(out.status || 400).json({ error: 'invalid', message: out.error });
    audit(req, 'leverancier_kortingen_gewijzigd', { supplierId: req.params.id, count: out.rules.length });
    return res.json({ items: out.rules });
  });

  app.get('/api/suppliers/:id/price-lists', requireStock, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    if (!suppliers.get(tenantOf(req), req.params.id)) return notFound(res, 'Leverancier');
    res.json({ history: suppliers.listHistory(tenantOf(req), req.params.id), planned: suppliers.plannedChanges(tenantOf(req), { supplierId: req.params.id }) });
  });

  app.get('/api/stock/items/:id/suppliers', requireStock, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const rows = suppliers.forItem(tenantOf(req), req.params.id);
    if (!rows) return notFound(res, 'Artikel');
    res.json({ items: rows });
  });

  app.put('/api/stock/items/:id/suppliers', requireJson, requireStock, (req, res) => {
    const out = suppliers.setForItem(tenantOf(req), req.params.id, req.body && req.body.suppliers);
    if (out.error) return fail(res, out, out.field === 'supplierId' ? 'Leverancier' : 'Artikel');
    audit(req, 'artikel_leveranciers_gewijzigd', { itemId: req.params.id, count: out.suppliers.length });
    res.json({ items: out.suppliers });
  });
}

module.exports = { createSupplierStore, registerSupplierRoutes, sanitizeSupplier, sanitizeItemSuppliers };
