// Prijslijst van de leverancier inlezen (V-30, TAK-0015): een Excel-bestand met bruto- of nettoprijzen wordt gekoppeld aan de artikelen op de
// fabrikantcode (artikelnummer van de leverancier), de EAN of de eigen artikelcode, met eerst een controle (nieuw, wijzigt, ongewijzigd,
// handmatig aangepast, onbekend, vervallen, fout). Inkoop = bruto x (1 - korting); de korting komt uit een uitzondering per artikel of categorie,
// anders de standaardkorting van de leverancier. De prijs komt bij de koppeling te staan; bij de voorkeursleverancier (of een artikel zonder
// leverancier) wordt het ook de inkoopprijs van het artikel, waarna de verkoopprijs via de prijsfactor vanzelf volgt. Een backup-leverancier
// verandert nooit de prijs van het artikel. Een ingangsdatum in de toekomst zet de prijzen klaar (supplier_price_changes); de uurlijkse
// onderhoudstaak voert ze op die dag door. Een onbekende code wordt nooit automatisch gekoppeld: de gebruiker kiest overslaan, koppelen
// (met voorstel op omschrijving) of toevoegen als nieuw artikel (niet in de webshop).
const { normalizeCode } = require('./stock-helpers');
const { cellText, parseNumber, cleanTable, mapColumns, tableRows, normalizeHeader, countStatuses, BATCH_SIZE, yieldToEventLoop } = require('../platform/excel-import');
const { createRateLimiter } = require('../beveiliging/rate-limit');
const { clientKey } = require('../beveiliging/auth');

/** Hoeveel regels een prijslijst per keer hoogstens bevat. */
const MAX_LINES = 5000;

/** Hoeveel voorstellen (bestaande artikelen) een onbekende regel hoogstens krijgt. */
const MAX_SUGGESTIONS = 3;

/** Zoveel onbekende regels krijgen een voorstel (daarboven blijft het bij overslaan of nieuw). */
const MAX_SUGGESTED_LINES = 300;

/** De velden van het prijslijstbestand. */
const FIELDS = [
  { key: 'supplierSku', label: 'Artikelnummer leverancier', aliases: ['artikelnummer', 'leveranciersnummer', 'bestelnummer', 'sku', 'artikelnr', 'fabrikantcode', 'codice', 'type nummer'], example: 'RB-4000', hint: 'De fabrikantcode; hiermee wordt het artikel herkend (eerste keuze).' },
  { key: 'ean', label: 'EAN', aliases: ['barcode', 'ean code'], example: '', hint: 'Tweede keuze om het artikel te herkennen.' },
  { key: 'code', label: 'Artikelcode', aliases: ['eigen artikelcode', 'eigen code'], example: '', hint: 'Derde keuze: de code in je eigen artikelbestand.' },
  { key: 'grossPrice', label: 'Brutoprijs', aliases: ['bruto', 'bruto prijs', 'bruto inkoopprijs', 'adviesprijs', 'catalogusprijs', 'listprijs', 'prezzo', 'prezzo listino'], example: '102,00', hint: 'De lijstprijs; de inkoopprijs is bruto min de inkoopkorting. Gebruik Brutoprijs of Inkoopprijs.' },
  { key: 'costPrice', label: 'Inkoopprijs', aliases: ['prijs', 'netto', 'nettoprijs', 'netto prijs', 'netto inkoopprijs', 'prijs excl btw'], example: '4,50', hint: 'De nettoprijs, excl. btw, per eenheid. Staat hier een prijs, dan geldt die zonder korting.' },
  { key: 'orderQty', label: 'Bestelhoeveelheid', aliases: ['verpakkingseenheid', 'minimale afname', 'bestelmultiple'], example: '', hint: 'Bestellen in veelvouden van dit aantal; leeg = ongewijzigd.' },
  { key: 'leadDays', label: 'Levertijd (dagen)', aliases: ['levertijd'], example: '', hint: 'Heel aantal kalenderdagen; leeg = ongewijzigd.' },
  { key: 'name', label: 'Omschrijving', aliases: ['naam', 'artikelomschrijving', 'tipo', 'type', 'omschrijving'], example: 'Rain Bird 4000', hint: 'Ter herkenning in de controle; ook voor het voorstel bij een onbekende code en de naam van een nieuw artikel.' },
];

/**
 * Maakt de zoeklijsten van de artikelen: op EAN, op eigen code en op het artikelnummer van de leverancier.
 * @param {object[]} items Alle artikelen van de omgeving.
 * @param {Map<string, object>} links De koppelingen van deze leverancier, per artikel-id.
 * @returns {{ byCode: Map<string, object>, byEan: Map<string, object>, bySku: Map<string, object[]> }} De lijsten.
 */
function indexItems(items, links) {
  const byCode = new Map(items.map((item) => [item.code, item]));
  const byEan = new Map(items.filter((item) => item.ean).map((item) => [item.ean, item]));
  const byId = new Map(items.map((item) => [item.id, item]));
  const bySku = new Map();
  for (const [itemId, link] of links) {
    const item = byId.get(itemId);
    if (!item || !link.supplierSku) continue;
    const key = link.supplierSku.toLowerCase();
    bySku.set(key, [...(bySku.get(key) || []), item]);
  }
  return { byCode, byEan, bySku };
}

/**
 * Zoekt het artikel bij een regel: eerst het artikelnummer van de leverancier, dan de EAN, dan de eigen code.
 * @param {object} values De cellen van de regel.
 * @param {{ byCode: Map, byEan: Map, bySku: Map }} index De zoeklijsten.
 * @returns {{ item?: object, problem?: string }} Het artikel, of een probleem (leeg = niet gevonden).
 */
function findItem(values, index) {
  const found = [];
  const sku = cellText(values.supplierSku).toLowerCase();
  if (sku) {
    const matches = index.bySku.get(sku) || [];
    if (matches.length > 1) return { problem: 'Dit artikelnummer van de leverancier staat bij meerdere artikelen.' };
    if (matches[0]) found.push(matches[0]);
  }
  const ean = cellText(values.ean).replace(/\s/g, '').replace(/\.0$/, '');
  if (ean && index.byEan.get(ean)) found.push(index.byEan.get(ean));
  const code = normalizeCode(cellText(values.code));
  if (code && index.byCode.get(code)) found.push(index.byCode.get(code));
  if (new Set(found.map((item) => item.id)).size > 1) return { problem: 'Het artikelnummer, de EAN en de artikelcode wijzen naar verschillende artikelen.' };
  return { item: found[0] };
}

/**
 * Rondt af op vier decimalen (zoals de inkoopprijs wordt bewaard).
 * @param {number} value Het getal.
 * @returns {number} Het afgeronde getal.
 */
const round4 = (value) => Math.round(value * 10000) / 10000;

/**
 * Rondt af op twee decimalen.
 * @param {number} value Het getal.
 * @returns {number} Het afgeronde getal.
 */
const round2 = (value) => Math.round(value * 100) / 100;

/**
 * Vandaag in Nederland als YYYY-MM-DD.
 * @returns {string} De datum.
 */
function todayInAmsterdam() {
  return new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Amsterdam' }).format(new Date());
}

/**
 * Is dit een geldige datum in de vorm YYYY-MM-DD?
 * @param {*} value De waarde.
 * @returns {boolean} true als het een echte datum is.
 */
function isIsoDate(value) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value))) return false;
  const date = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

/**
 * Saneert de getallen van een regel en rekent de inkoopprijs uit: een nettoprijs geldt zoals hij is, anders is de inkoopprijs
 * bruto x (1 - korting) (geen extra afronding; de prijs wordt op vier decimalen bewaard).
 * @param {object} values De cellen.
 * @param {number} discountPct De korting in procenten die voor dit artikel geldt.
 * @returns {{ price?: number, grossPrice?: number|null, discountPct?: number|null, orderQty?: number|null, leadDays?: number|null, problems: string[] }} De waarden en problemen.
 */
function numbersOf(values, discountPct) {
  const problems = [];
  const gross = parseNumber(values.grossPrice);
  const net = parseNumber(values.costPrice);
  if (gross === undefined || (gross !== null && (gross < 0 || gross > 1000000))) problems.push('Brutoprijs is geen geldig bedrag.');
  if (net === undefined || (net !== null && (net < 0 || net > 1000000))) problems.push('Inkoopprijs is geen geldig bedrag.');
  if (gross === null && net === null) problems.push('Prijs ontbreekt: vul de brutoprijs of de inkoopprijs in.');
  const orderQty = parseNumber(values.orderQty);
  if (orderQty === undefined || (orderQty !== null && !(orderQty > 0 && orderQty <= 1000000))) problems.push('Bestelhoeveelheid moet groter zijn dan 0.');
  const leadDays = parseNumber(values.leadDays);
  if (leadDays === undefined || (leadDays !== null && (!Number.isInteger(leadDays) || leadDays < 0 || leadDays > 365))) problems.push('Levertijd is een heel aantal dagen van 0 tot en met 365.');
  if (problems.length) return { orderQty, leadDays, problems };
  if (net !== null) return { price: round4(net), grossPrice: gross === null ? null : round4(gross), discountPct: gross ? round2(100 * (1 - net / gross)) : null, orderQty, leadDays, problems };
  return { price: round4(gross * (1 - discountPct / 100)), grossPrice: round4(gross), discountPct, orderQty, leadDays, problems };
}

/**
 * Zet de kolomkeuze om naar kolomnummers: eerst wat de gebruiker koos, anders wat bij deze leverancier onthouden is (als dat nog past), anders de herkenning op de koppen.
 * @param {string[]} headers De koppen uit het bestand.
 * @param {Object<string, string>|undefined} chosen De keuze uit het verzoek (veld naar kolomkop).
 * @param {Object<string, string>} remembered De onthouden keuze van de leverancier.
 * @returns {Object<string, number>} Veld naar kolomnummer.
 */
function columnsOf(headers, chosen, remembered) {
  const keys = new Set(FIELDS.map((field) => field.key));
  /**
   * Zoekt de kolomnummers bij een keuze (veld naar kolomkop); een kop die niet meer bestaat valt weg.
   * @param {Object<string, string>} mapping De keuze.
   * @returns {Object<string, number>} Veld naar kolomnummer.
   */
  const lookup = (mapping) => {
    const columns = {};
    for (const [key, header] of Object.entries(mapping || {})) {
      if (!keys.has(key) || !cellText(header)) continue;
      const index = headers.findIndex((candidate) => normalizeHeader(candidate) === normalizeHeader(header));
      if (index >= 0) columns[key] = index;
    }
    return columns;
  };
  if (chosen && typeof chosen === 'object') return lookup(chosen);
  const known = lookup(remembered);
  const usable = ['supplierSku', 'ean', 'code'].some((key) => known[key] !== undefined) && ['grossPrice', 'costPrice'].some((key) => known[key] !== undefined);
  return usable ? known : mapColumns(headers, FIELDS).columns;
}

/**
 * De kolomkeuze als veld naar kolomkop (om te tonen en te onthouden).
 * @param {string[]} headers De koppen.
 * @param {Object<string, number>} columns Veld naar kolomnummer.
 * @returns {Object<string, string>} Veld naar kolomkop.
 */
function mappingOf(headers, columns) {
  return Object.fromEntries(Object.entries(columns).map(([key, index]) => [key, headers[index]]));
}

/**
 * Welke korting geldt voor een artikel: een uitzondering voor het artikel, dan voor zijn categorie (of de hoofdcategorie), dan de korting voor deze lijst of de standaard van de leverancier.
 * @param {{ rules: object[], parentOf: Map<string, string|null>, fallback: number }} options De uitzonderingen, de hoofdcategorie per categorie en de korting zonder uitzondering.
 * @returns {Function} (item) => { pct, source } met source artikel, categorie of leverancier.
 */
function discountResolver({ rules, parentOf, fallback }) {
  const byItem = new Map(rules.filter((rule) => rule.itemId).map((rule) => [rule.itemId, rule.discountPct]));
  const byCategory = new Map(rules.filter((rule) => rule.categoryId).map((rule) => [rule.categoryId, rule.discountPct]));
  return (item) => {
    if (byItem.has(item.id)) return { pct: byItem.get(item.id), source: 'artikel' };
    for (const categoryId of [item.categoryId, parentOf.get(item.categoryId)]) {
      if (categoryId && byCategory.has(categoryId)) return { pct: byCategory.get(categoryId), source: 'categorie' };
    }
    return { pct: fallback, source: 'leverancier' };
  };
}

/**
 * Splitst een omschrijving in woorden om op te vergelijken.
 * @param {string} text De omschrijving.
 * @returns {Set<string>} De woorden (kleine letters, minstens twee tekens).
 */
function wordsOf(text) {
  return new Set(String(text || '').toLowerCase().split(/[^a-z0-9]+/).filter((word) => word.length >= 2));
}

/**
 * Stelt per onbekende regel bestaande artikelen voor op de omschrijving (alleen een voorstel, nooit een automatische koppeling).
 * Artikelen die al bij deze leverancier hangen of in de lijst voorkomen worden niet voorgesteld.
 * @param {object[]} unknownRows De onbekende regels (met `name`).
 * @param {object[]} items Alle artikelen.
 * @param {Set<string>} excluded Artikel-id's die niet voorgesteld worden.
 * @returns {void} Zet `suggestions` op elke regel.
 */
function addSuggestions(unknownRows, items, excluded) {
  const candidates = items.filter((item) => !item.archived && !item.isGroup && !excluded.has(item.id));
  const wordIndex = new Map();
  const wordsOfItem = candidates.map((item) => wordsOf(`${item.name}`));
  wordsOfItem.forEach((words, position) => {
    for (const word of words) {
      if (!wordIndex.has(word)) wordIndex.set(word, []);
      wordIndex.get(word).push(position);
    }
  });
  unknownRows.slice(0, MAX_SUGGESTED_LINES).forEach((row) => {
    const words = wordsOf(row.name);
    const hits = new Map();
    for (const word of words) for (const position of wordIndex.get(word) || []) hits.set(position, (hits.get(position) || 0) + 1);
    row.suggestions = [...hits.entries()]
      .map(([position, shared]) => ({ position, score: shared / (words.size + wordsOfItem[position].size - shared) }))
      .filter((hit) => hit.score >= 0.4)
      .sort((left, right) => right.score - left.score).slice(0, MAX_SUGGESTIONS)
      .map((hit) => ({ itemId: candidates[hit.position].id, code: candidates[hit.position].code, name: candidates[hit.position].name }));
  });
}

/**
 * Controleert een prijslijst tegen de artikelen: per regel nieuw, wijzigt, ongewijzigd, onbekend of fout (plus handmatig aangepast), en welke gekoppelde artikelen niet meer in de lijst staan. Schrijft niets.
 * @param {{ stock: object, suppliers: object, tenantId: string, supplier: object, body: object, priceFor?: Function, parentOf?: Map }} options De opslagen, omgeving, leverancier, het verzoek ({ headers, rows, mapping, effectiveOn, discountPct }), de prijsberekening van de prijsfactor en de hoofdcategorie per categorie.
 * @returns {object} De controle ({ headers, mapping, unknown, results, vanished, entriesByItem, counts, effectiveOn, deferred }) of { error }.
 */
function planPriceList({ stock, suppliers, tenantId, supplier, body, priceFor = null, parentOf = new Map() }) {
  const table = cleanTable(body, MAX_LINES);
  if (table.error) return table;
  const columns = columnsOf(table.headers, body.mapping, suppliers.priceListMapping(tenantId, supplier.id));
  const mapping = mappingOf(table.headers, columns);
  const base = { headers: table.headers, mapping };
  if (!['supplierSku', 'ean', 'code'].some((key) => columns[key] !== undefined)) return { ...base, error: 'Kies de kolom met de fabrikantcode (of de EAN of je eigen artikelcode).' };
  if (!['grossPrice', 'costPrice'].some((key) => columns[key] !== undefined)) return { ...base, error: 'Kies de kolom met de brutoprijs of de inkoopprijs.' };
  const effectiveOn = body.effectiveOn === undefined || body.effectiveOn === '' ? todayInAmsterdam() : String(body.effectiveOn);
  if (!isIsoDate(effectiveOn)) return { ...base, error: 'Vul een geldige ingangsdatum in.' };
  if (effectiveOn > `${Number(todayInAmsterdam().slice(0, 4)) + 2}-12-31`) return { ...base, error: 'De ingangsdatum ligt te ver in de toekomst.' };
  const fallbackDiscount = body.discountPct === undefined || body.discountPct === null || body.discountPct === '' ? (supplier.defaultDiscountPct || 0) : Number(body.discountPct);
  if (!Number.isFinite(fallbackDiscount) || fallbackDiscount < 0 || fallbackDiscount >= 100) return { ...base, error: 'De inkoopkorting is een percentage van 0 tot 100.' };
  const rows = tableRows(table, columns);
  if (!rows.length) return { ...base, error: 'Het bestand bevat geen regels met gegevens.' };
  const deferred = effectiveOn > todayInAmsterdam();
  const context = suppliers.priceListContext(tenantId, supplier.id);
  const items = stock.list(tenantId, { archived: true });
  const index = indexItems(items, context.links);
  
  const discountOf = discountResolver({ rules: suppliers.discountRulesOf(tenantId, supplier.id), parentOf, fallback: fallbackDiscount });
  const seenItems = new Set();
  const results = rows.map(({ line, values }) => {
    const name = cellText(values.name);
    const label = cellText(values.supplierSku) || cellText(values.ean) || cellText(values.code);
    const rowBase = { line, code: label, name, problems: [], warnings: [], changes: [], plan: null };
    const match = findItem(values, index);
    if (match.problem) return { ...rowBase, status: 'fout', problems: [match.problem] };
    const item = match.item;
    const discount = item ? discountOf(item) : { pct: fallbackDiscount, source: 'leverancier' };
    const numbers = numbersOf(values, discount.pct);
    if (numbers.problems.length) return { ...rowBase, status: 'fout', problems: numbers.problems };
    if (!item) return { ...rowBase, status: 'onbekend', warnings: ['Geen artikel gevonden: kies overslaan, koppelen of toevoegen als nieuw artikel.'], suggestions: [], plan: { sku: cellText(values.supplierSku), price: numbers.price, grossPrice: numbers.grossPrice, discountPct: numbers.discountPct, orderQty: numbers.orderQty, leadDays: numbers.leadDays } };
    const itemLabel = { code: `${item.code}`, name: name || item.name };
    if (item.archived) return { ...rowBase, ...itemLabel, status: 'fout', problems: ['Dit artikel is gearchiveerd.'] };
    if (item.isGroup) return { ...rowBase, ...itemLabel, status: 'fout', problems: ['Een artikelgroep heeft geen eigen prijs; gebruik het nummer of de EAN van het subartikel.'] };
    if (seenItems.has(item.id)) return { ...rowBase, ...itemLabel, status: 'fout', problems: ['Dit artikel staat al eerder in de prijslijst.'] };
    seenItems.add(item.id);
    const link = context.links.get(item.id) || null;
    const changes = [];
    /**
     * Voegt een verschil toe.
     * @param {string} label Naam van het onderdeel.
     * @param {*} from Huidige waarde.
     * @param {*} to Nieuwe waarde.
     * @returns {void}
     */
    const change = (label, from, to) => changes.push({ label, from: from == null ? '' : String(from), to: to == null ? '' : String(to) });
    const warnings = [];
    if (!link) change('Koppeling met leverancier', '', context.linked.has(item.id) ? 'nieuw (backup)' : 'nieuw (voorkeur)');
    if (numbers.grossPrice !== null && (!link || link.grossPrice !== numbers.grossPrice)) change('Brutoprijs', link ? link.grossPrice : '', numbers.grossPrice);
    if (numbers.discountPct !== null && (!link || link.discountPct !== numbers.discountPct)) change(`Inkoopkorting % (${discount.source})`, link ? link.discountPct : '', numbers.discountPct);
    if (!link || link.costPrice !== numbers.price) change('Inkoopprijs leverancier', link ? link.costPrice : '', numbers.price);
    if (!deferred && numbers.orderQty !== null && (!link || link.orderQty !== numbers.orderQty)) change('Bestelhoeveelheid', link ? link.orderQty : '', numbers.orderQty);
    if (!deferred && numbers.leadDays !== null && (!link || link.leadDays !== numbers.leadDays)) change('Levertijd (dagen)', link ? link.leadDays : '', numbers.leadDays);
    if (deferred && (numbers.orderQty !== null || numbers.leadDays !== null)) warnings.push('Bestelhoeveelheid en levertijd worden bij een latere ingangsdatum niet overgenomen.');
    const sku = cellText(values.supplierSku);
    if (sku && (!link || link.supplierSku !== sku)) change('Fabrikantcode', link ? link.supplierSku : '', sku);
    const followsPrice = link ? link.preferred : !context.linked.has(item.id);
    let salePrice = null;
    if (followsPrice && (item.costPrice === null || Math.abs(item.costPrice - numbers.price) > 0.00005)) {
      change('Inkoopprijs artikel', item.costPrice, numbers.price);
      if (item.priceMode === 'factor') {
        salePrice = priceFor ? priceFor(tenantId, { id: item.id, costPrice: numbers.price, priceFactor: item.priceFactor ?? null }) : null;
        if (salePrice !== null && salePrice !== item.salePrice) change('Verkoopprijs', item.salePrice, salePrice);
      } else warnings.push('De verkoopprijs van dit artikel staat op vast en verandert niet.');
    } else if (!followsPrice) warnings.push('Backup-leverancier: de inkoopprijs van het artikel verandert niet.');
    // Handmatig aangepast: de inkoopprijs van het artikel wijkt af van de prijs uit de vorige prijslijst.
    const manual = Boolean(link && link.priceListAt && followsPrice && item.costPrice !== null && link.costPrice !== null && Math.abs(item.costPrice - link.costPrice) > 0.00005);
    if (manual) warnings.push(`De inkoopprijs van het artikel is sinds de vorige prijslijst handmatig aangepast (${item.costPrice}, in de lijst stond ${link.costPrice}). Kies of je hem overschrijft.`);
    const status = !link ? 'nieuw' : (changes.length ? 'wijzigt' : 'ongewijzigd');
    const numbersOut = { oldCostPrice: item.costPrice, newCostPrice: followsPrice ? numbers.price : item.costPrice, oldSalePrice: item.salePrice ?? null, newSalePrice: salePrice };
    return { ...rowBase, ...itemLabel, status, manual, warnings, changes, ...numbersOut, plan: { item, link, followsPrice, price: numbers.price, grossPrice: numbers.grossPrice, discountPct: numbers.discountPct, orderQty: numbers.orderQty, leadDays: numbers.leadDays, sku } };
  });
  addSuggestions(results.filter((result) => result.status === 'onbekend'), items, new Set([...context.links.keys(), ...seenItems]));
  // Vervallen: eerder via een prijslijst bijgewerkt bij deze leverancier, maar niet meer in deze lijst.
  const itemsById = new Map(items.map((item) => [item.id, item]));
  const vanished = [];
  for (const [itemId, link] of context.links) {
    const item = itemsById.get(itemId);
    if (!link.priceListAt || seenItems.has(itemId) || !item || item.archived || item.isGroup) continue;
    const others = (context.entriesByItem.get(itemId) || []).length - 1;
    vanished.push({ itemId, code: item.code, name: item.name, supplierSku: link.supplierSku, otherSuppliers: others, canArchive: others === 0 });
  }
  vanished.sort((left, right) => left.code.localeCompare(right.code));
  return { ...base, unknown: [], results, vanished, entriesByItem: context.entriesByItem, itemsByCode: index.byCode, counts: { onbekend: 0, ...countStatuses(results) }, effectiveOn, deferred, discountPct: fallbackDiscount };
}

/** Een fout bij het verwerken van één regel: draait de transactie van die regel terug. */
class LineError extends Error {}

/**
 * Schrijft de prijs van één regel weg (koppeling met brutoprijs, korting en inkoopprijs, en bij de voorkeursleverancier ook de inkoopprijs van
 * het artikel, waarna de verkoopprijs via de prijsfactor volgt) in één transactie.
 * @param {{ stock: object, suppliers: object, tenantId: string, supplier: object, user: ?object, item: object, entries: object[], line: object }} options De opslagen, omgeving, leverancier, gebruiker, het artikel, zijn koppelingen en de nieuwe waarden ({ sku, price, grossPrice, discountPct, orderQty, leadDays }).
 * @returns {{ itemChanged: boolean, created: boolean }} Of de inkoopprijs van het artikel wijzigde en of de koppeling nieuw was.
 */
function commitLine({ stock, suppliers, tenantId, supplier, user, item, entries, line }) {
  const copies = entries.map((entry) => ({ ...entry }));
  const existing = copies.find((candidate) => candidate.supplierId === supplier.id);
  const priceListAt = new Date().toISOString();
  const followsPrice = existing ? existing.preferred : !copies.length;
  if (existing) {
    Object.assign(existing, { costPrice: line.price, grossPrice: line.grossPrice, discountPct: line.discountPct, priceListAt });
    if (line.orderQty != null) existing.orderQty = line.orderQty;
    if (line.leadDays != null) { existing.leadDays = line.leadDays; existing.leadDaysMin = line.leadDays; }
    if (line.sku) existing.supplierSku = line.sku;
  } else {
    copies.push({ supplierId: supplier.id, supplierSku: line.sku || '', costPrice: line.price, grossPrice: line.grossPrice, discountPct: line.discountPct, priceListAt, orderQty: line.orderQty == null ? 1 : line.orderQty, leadDays: line.leadDays ?? null, stockStatus: '', preferred: !copies.length });
  }
  const itemChanged = followsPrice && (item.costPrice === null || item.costPrice === undefined || Math.abs(item.costPrice - line.price) > 0.00005);
  suppliers.atomically(() => {
    const saved = suppliers.setForItem(tenantId, item.id, copies, { nested: true });
    if (saved.error) throw new LineError(saved.error);
    if (!itemChanged) return;
    const out = stock.addCostPrice(tenantId, user, item.id, { price: line.price, note: `Prijslijst ${supplier.name}` }, { nested: true });
    if (out.error) throw new LineError(`De inkoopprijs van het artikel kon niet worden bijgewerkt: ${out.error}`);
  });
  return { itemChanged, created: !existing };
}

/**
 * Welke regels de gebruiker wil doorvoeren: alles wat nieuw of gewijzigd is, behalve uitgevinkte regels en handmatig aangepaste artikelen
 * (die alleen als de regel bij `overwrite` staat).
 * @param {object} result Een regel uit de controle.
 * @param {{ exclude: Set<number>, overwrite: Set<number> }} choices De keuzes van de gebruiker per regelnummer.
 * @returns {boolean} true als de regel doorgevoerd wordt.
 */
function isSelected(result, choices) {
  if (!['nieuw', 'wijzigt'].includes(result.status) || choices.exclude.has(result.line)) return false;
  return !result.manual || choices.overwrite.has(result.line);
}

/**
 * Leest de keuzes uit het verzoek als verzamelingen van regelnummers (of id's).
 * @param {*} body Het verzoek.
 * @returns {{ exclude: Set<number>, overwrite: Set<number>, links: Map<number, { itemId: string, itemCode: string }>, creates: Set<number>, archive: Set<string> }} De keuzes.
 */
function choicesOf(body) {
  /**
   * Maakt van een lijst uit het verzoek een verzameling hele getallen.
   * @param {*} list De lijst.
   * @returns {Set<number>} De getallen.
   */
  const numbers = (list) => new Set((Array.isArray(list) ? list : []).map(Number).filter(Number.isInteger));
  const links = new Map();
  for (const entry of Array.isArray(body.links) ? body.links : []) if (entry && Number.isInteger(Number(entry.line)) && (entry.itemId || entry.itemCode)) links.set(Number(entry.line), { itemId: entry.itemId ? String(entry.itemId) : '', itemCode: entry.itemCode ? String(entry.itemCode) : '' });
  return { exclude: numbers(body.exclude), overwrite: numbers(body.overwrite), links, creates: numbers(body.creates), archive: new Set((Array.isArray(body.archive) ? body.archive : []).map(String)) };
}

/**
 * Verwerkt een gecontroleerde prijslijst. Elke regel is één transactie (koppeling en inkoopprijs samen of niet); een mislukte regel komt in
 * `failed` en de rest gaat door. Is de ingangsdatum vandaag of eerder, dan gaat de prijs meteen door; anders wordt hij klaargezet voor die dag.
 * Een onbekende regel wordt alleen gekoppeld of als nieuw artikel toegevoegd als de gebruiker dat koos; vervallen artikelen worden alleen gearchiveerd als de gebruiker dat koos.
 * @param {{ stock: object, suppliers: object, tenantId: string, supplier: object, user: object, plan: object, body: object }} options De opslagen, omgeving, leverancier, gebruiker, de uitkomst van planPriceList en het verzoek.
 * @returns {Promise<object>} De aantallen: created, updated, itemPrices, scheduled, linked, createdItems, archived, failed.
 */
async function applyPriceList({ stock, suppliers, tenantId, supplier, user, plan, body }) {
  const choices = choicesOf(body);
  const result = { created: 0, updated: 0, itemPrices: 0, scheduled: 0, linked: 0, createdItems: 0, archived: 0, failed: [] };
  const listId = suppliers.recordList(tenantId, { supplierId: supplier.id, effectiveOn: plan.effectiveOn, fileName: cellText(body.fileName), changed: 0, added: 0, archived: 0, skipped: 0, createdBy: user ? user.display_name || user.displayName || '' : '' });
  let handled = 0;
  /**
   * Geeft ruimte aan andere verzoeken tussen de porties (TE-06).
   * @returns {Promise<void>}
   */
  const breathe = async () => {
    if (handled > 0 && handled % BATCH_SIZE === 0) await yieldToEventLoop();
    handled += 1;
  };
  /**
   * Voert de prijs van één artikel door of zet hem klaar voor de ingangsdatum.
   * @param {object} item Het artikel.
   * @param {object|null} link De bestaande koppeling met deze leverancier.
   * @param {object} line De nieuwe waarden.
   * @param {number} lineNumber Het regelnummer in het bestand.
   * @param {string} [kind] 'row' (een herkende regel), 'linked' (onbekende regel gekoppeld) of 'new' (nieuw artikel).
   * @returns {void}
   */
  const book = (item, link, line, lineNumber, kind = 'row') => {
    try {
      if (plan.deferred) {
        suppliers.planChange(tenantId, { supplierId: supplier.id, itemId: item.id, listId, effectiveOn: plan.effectiveOn, supplierSku: line.sku || '', grossPrice: line.grossPrice, discountPct: line.discountPct, costPrice: line.price });
        result.scheduled += 1;
        if (kind === 'new') result.createdItems += 1;
        return;
      }
      const entries = plan.entriesByItem.get(item.id) || suppliers.forItem(tenantId, item.id) || [];
      const done = commitLine({ stock, suppliers, tenantId, supplier, user, item, entries, line });
      suppliers.dropPlannedFor(tenantId, supplier.id, item.id);
      if (kind === 'linked') result.linked += 1;
      else if (kind === 'new') result.createdItems += 1;
      else if (link) result.updated += 1;
      else result.created += 1;
      if (done.itemChanged) result.itemPrices += 1;
    } catch (error) {
      if (!(error instanceof LineError)) throw error;
      result.failed.push({ line: lineNumber, message: error.message });
    }
  };
  for (const row of plan.results) {
    if (isSelected(row, choices)) {
      await breathe();
      book(row.plan.item, row.plan.link, row.plan, row.line);
    } else if (row.status === 'onbekend' && (choices.links.has(row.line) || choices.creates.has(row.line))) {
      await breathe();
      handleUnknown({ stock, suppliers, tenantId, supplier, user, plan, row, choices, result, book });
    }
  }
  for (const entry of plan.vanished) {
    if (!choices.archive.has(entry.itemId)) continue;
    if (!entry.canArchive) { result.failed.push({ line: 0, message: `${entry.code}: dit artikel heeft nog een andere leverancier en blijft staan.` }); continue; }
    const out = stock.update(tenantId, entry.itemId, { archived: true }, user);
    if (out.error) result.failed.push({ line: 0, message: `${entry.code}: ${out.error}` }); else result.archived += 1;
  }
  suppliers.finishList(tenantId, listId, { changed: result.created + result.updated + result.scheduled, added: result.linked + result.createdItems, archived: result.archived, skipped: Math.max(0, plan.results.length - (result.created + result.updated + result.scheduled + result.linked + result.createdItems)) });
  return { ...result, listId };
}

/**
 * Verwerkt een onbekende regel waarvoor de gebruiker koos: koppelen aan een bestaand artikel of toevoegen als nieuw artikel (nooit in de webshop).
 * @param {{ stock: object, suppliers: object, tenantId: string, supplier: object, user: object, plan: object, row: object, choices: object, result: object, book: Function }} options De opslagen, de regel, de keuzes en de uitkomst waaraan het resultaat wordt toegevoegd.
 * @returns {void}
 */
function handleUnknown({ stock, suppliers, tenantId, supplier, user, plan, row, choices, result, book }) {
  const { sku, price } = row.plan;
  if (!sku) { result.failed.push({ line: row.line, message: 'Zonder fabrikantcode kan deze regel niet gekoppeld of toegevoegd worden.' }); return; }
  if (choices.links.has(row.line)) {
    const wanted = choices.links.get(row.line);
    const item = wanted.itemId ? stock.get(tenantId, wanted.itemId) : plan.itemsByCode.get(normalizeCode(wanted.itemCode));
    const links = item ? suppliers.forItem(tenantId, item.id) : null;
    if (!item || item.archived || item.isGroup) { result.failed.push({ line: row.line, message: 'Het gekozen artikel bestaat niet (meer), is gearchiveerd of is een artikelgroep.' }); return; }
    if ((links || []).some((link) => link.supplierId === supplier.id)) { result.failed.push({ line: row.line, message: `${item.code} is al aan deze leverancier gekoppeld; kies dat artikel niet nog een keer.` }); return; }
    book(item, null, row.plan, row.line, 'linked');
    return;
  }
  const code = normalizeCode(sku);
  const created = stock.create(tenantId, user, { code, name: row.name || sku, unit: 'st', costPrice: plan.deferred ? null : price, priceMode: 'factor', shopSync: false, notes: `Aangemaakt uit de prijslijst van ${supplier.name}` });
  if (created.error) { result.failed.push({ line: row.line, message: `Nieuw artikel ${code}: ${created.error}` }); return; }
  book(created.item, null, row.plan, row.line, 'new');
}

/**
 * Voert de klaargezette prijzen door die vandaag of eerder ingaan (uurlijks vanuit het onderhoud). Een koppeling of artikel dat er niet meer is of gearchiveerd is, vervalt; bij een fout blijft de prijs klaarstaan.
 * @param {{ stock: object, suppliers: object, tenantId: string, today?: string }} options De opslagen, omgeving en de dag.
 * @returns {number} Het aantal doorgevoerde prijzen.
 */
function applyDueChanges({ stock, suppliers, tenantId, today = todayInAmsterdam() }) {
  let applied = 0;
  const supplierCache = new Map();
  for (const change of suppliers.plannedChanges(tenantId, { dueOn: today })) {
    if (!supplierCache.has(change.supplierId)) supplierCache.set(change.supplierId, suppliers.get(tenantId, change.supplierId));
    const supplier = supplierCache.get(change.supplierId);
    const item = stock.get(tenantId, change.itemId);
    if (supplier && item && !item.archived && !item.isGroup) {
      try {
        commitLine({ stock, suppliers, tenantId, supplier, user: null, item, entries: suppliers.forItem(tenantId, item.id) || [], line: { sku: change.supplierSku, price: change.costPrice, grossPrice: change.grossPrice, discountPct: change.discountPct, orderQty: null, leadDays: null } });
        applied += 1;
      } catch (error) {
        if (!(error instanceof LineError)) throw error;
        // De prijs blijft klaarstaan en wordt bij het volgende onderhoud opnieuw geprobeerd; de fout staat in het log.
        console.error(`[prijslijst] ${supplier.name} ${item.code}: ${error.message}`);
        continue;
      }
    }
    suppliers.dropChange(tenantId, change.id);
  }
  return applied;
}

/**
 * Maakt van de uitkomst van de controle het antwoord voor de browser (zonder de interne plannen).
 * @param {object} plan De controle.
 * @returns {object} De koppen, de kolomkeuze, de aantallen, de regels en de vervallen artikelen.
 */
function previewOf(plan) {
  return {
    headers: plan.headers, mapping: plan.mapping, unknown: plan.unknown, counts: plan.counts, effectiveOn: plan.effectiveOn, deferred: plan.deferred, discountPct: plan.discountPct,
    rows: plan.results.map(({ line, status, code, name, problems, warnings, changes, manual, suggestions, oldCostPrice, newCostPrice, oldSalePrice, newSalePrice, plan: planned }) => ({
      line, status, code, name, problems, warnings, changes, manual: Boolean(manual), suggestions: suggestions || [], oldCostPrice, newCostPrice, oldSalePrice, newSalePrice,
      price: planned ? planned.price : null, grossPrice: planned ? planned.grossPrice : null, discountPct: planned ? planned.discountPct : null,
    })),
    vanished: plan.vanished,
  };
}

/**
 * Registreert de routes van de prijslijstimport: de velden (voor het voorbeeldbestand) en de controle/verwerking per leverancier.
 * @param {object} app De Express-app.
 * @param {{ stock: object, suppliers: object, itemCategories?: object, priceFor?: Function, requireRight: Function, requireJson: Function, audit: Function }} ctx De afhankelijkheden van registerStockRoutes.
 * @returns {void}
 */
function registerPriceListRoutes(app, ctx) {
  const { stock, suppliers, requireRight, requireJson, audit } = ctx;
  const requireStock = requireRight('voorraad');
  const perUser = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 60, keyFn: (req) => `prijslijst:${req.user?.id || clientKey(req)}` });

  app.get('/api/stock/price-lists/fields', requireStock, (req, res) => {
    res.json({ max: MAX_LINES, fields: FIELDS.map(({ key, label, required, example, hint }) => ({ key, label, required: Boolean(required), example, hint })) });
  });

  app.post('/api/stock/price-lists/:supplierId', requireJson, requireStock, perUser, async (req, res, next) => {
    try {
      const body = req.body || {};
      const tenantId = req.tenantId || req.user.tenant_id;
      const supplier = suppliers.get(tenantId, req.params.supplierId);
      if (!supplier) return res.status(404).json({ error: 'not_found', message: 'Leverancier niet gevonden.' });
      if (supplier.archived) return res.status(409).json({ error: 'supplier_archived', message: 'Deze leverancier is gearchiveerd; zet hem eerst terug uit het archief.' });
      const parentOf = new Map(ctx.itemCategories ? ctx.itemCategories.list(tenantId).categories.map((category) => [category.id, category.parentId]) : []);
      const plan = planPriceList({ stock, suppliers, tenantId, supplier, body, priceFor: ctx.priceFor || null, parentOf });
      if (plan.error) {
        // Bij een kolomkeuze die nog niet af is krijgt het scherm de koppen en de voorgestelde keuze, zodat de gebruiker kan kiezen.
        if (body.mode === 'columns' && plan.headers) return res.json({ headers: plan.headers, mapping: plan.mapping, ready: false, message: plan.error });
        return res.status(400).json({ error: 'invalid_import', message: plan.error });
      }
      if (body.mode === 'columns') return res.json({ headers: plan.headers, mapping: plan.mapping, ready: true });
      if (body.apply !== true) return res.json(previewOf(plan));
      if (plan.counts.fout && body.skipErrors !== true) return res.status(409).json({ error: 'has_errors', message: 'De prijslijst bevat regels met fouten. Herstel ze, of verwerk alleen de goede regels.', ...previewOf(plan) });
      const done = await applyPriceList({ stock, suppliers, tenantId, supplier, user: req.user, plan, body });
      suppliers.savePriceListMapping(tenantId, supplier.id, plan.mapping);
      audit(req, 'leverancier_prijslijst_ingelezen', { leverancier: supplier.name, ingangsdatum: plan.effectiveOn, nieuw: done.created, gewijzigd: done.updated, artikelprijzen: done.itemPrices, klaargezet: done.scheduled, gekoppeld: done.linked, toegevoegd: done.createdItems, gearchiveerd: done.archived, onbekend: plan.counts.onbekend, overgeslagen: plan.counts.fout, mislukt: done.failed.length });
      return res.json({ ...done, skipped: plan.counts.fout + plan.counts.onbekend, unchanged: plan.counts.ongewijzigd });
    } catch (error) {
      return next(error);
    }
  });
}

module.exports = { FIELDS, MAX_LINES, planPriceList, applyPriceList, applyDueChanges, commitLine, registerPriceListRoutes };
