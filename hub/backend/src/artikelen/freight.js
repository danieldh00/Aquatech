// @ts-check
// Vracht van inkomende zendingen in de kostprijs (TAK-0018): een vrachtfactuur wordt verdeeld over de ontvangsten (voorraadlagen) die erbij horen en
// komt als vracht per eenheid bij de FIFO-laag van precies die ontvangst. Bij uitgifte telt dan inkoopprijs plus vracht, en de voorraadwaarde
// is de som van wat er nog in de lagen zit, vracht inbegrepen. Zonder factuur (nog) krijgt een ontvangst de vracht van de vorige levering, gemarkeerd als geschat.
//
// Verdeling binnen één zending (`allocate`, zuivere functie):
// - Regels met een percentage krijgen aantal × inkoopprijs × percentage.
// - Het restant van de factuur gaat naar regels per eenheid, naar laadmeters: aantal ÷ (stuks per vrachteenheid) × laadmeters van die eenheid.
// - Zijn er geen regels per eenheid, of is het percentagedeel groter dan de factuur, dan wordt de hele factuur naar inkoopwaarde verdeeld.
// - Het totaal is altijd precies het factuurbedrag (een afrondingsverschil gaat naar de grootste regel).
// Welke regel een artikel volgt: eigen instelling van het artikel, dan zijn artikelgroep, dan de tweede categorie, dan de hoofdcategorie, dan het
// standaardpercentage uit de instelling `freightSettings` (Artikelen > Vracht).
const crypto = require('crypto');
const { transaction } = require('../database/db');
const { createRateLimiter } = require('../beveiliging/rate-limit');

const MODES = ['', 'percentage', 'per_eenheid'];
const MAX_LAYERS = 200;
const MAX_AMOUNT = 10000000;
const MAX_UNITS = 30;
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;
/** Standaardpercentage als er nog niets is ingesteld. */
const DEFAULT_PCT = 3;
/** De vrachteenheden met laadmeters (LDM) waarmee een nieuwe omgeving begint; aan te passen in Artikelen > Vracht. */
const DEFAULT_UNITS = [
  { key: 'trailer', label: 'Trailer', ldm: 13.6 },
  { key: 'container-40ft', label: '40ft container', ldm: 12 },
  { key: 'container-20ft', label: '20ft container', ldm: 5.9 },
  { key: 'europallet', label: 'Europallet', ldm: 0.4 },
  { key: 'blokpallet', label: 'Blokpallet', ldm: 0.5 },
];

/**
 * Maakt tekst schoon: stuurtekens weg, spaties aan de randen af, ingekort.
 * @param {*} value De invoer.
 * @param {number} maxLength Maximale lengte.
 * @returns {string} De schone tekst.
 */
const cleanText = (value, maxLength) => String(value ?? '').replace(/[\u0000-\u001f\u007f]/g, ' ').trim().slice(0, maxLength);

/**
 * Rondt een bedrag af op centen.
 * @param {number} value Het bedrag.
 * @returns {number} Het afgeronde bedrag.
 */
const round2 = (value) => Math.round((Number(value) + Number.EPSILON) * 100) / 100;

/**
 * Maakt van een naam een sleutel (kleine letters, cijfers en streepjes).
 * @param {string} label De naam.
 * @returns {string} De sleutel.
 */
const slugOf = (label) => label.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);

/**
 * Controleert en schoont de instelling: standaardpercentage en lijst vrachteenheden met laadmeters.
 * @param {*} raw De invoer { defaultPct, units: [{ key?, label, ldm }] }. Zonder lijst gelden de standaardeenheden.
 * @returns {{ defaultPct: number, units: { key: string, label: string, ldm: number }[] }} De schone instelling.
 */
function sanitizeFreightSettings(raw) {
  const source = raw && typeof raw === 'object' ? raw : {};
  const pct = Number(source.defaultPct);
  const defaultPct = source.defaultPct === undefined || source.defaultPct === null || source.defaultPct === '' || !Number.isFinite(pct) || pct < 0 || pct > 100 ? DEFAULT_PCT : Math.round(pct * 100) / 100;
  if (!Array.isArray(source.units)) return { defaultPct, units: DEFAULT_UNITS.map((unit) => ({ ...unit })) };
  const seen = new Set();
  /** @type {{ key: string, label: string, ldm: number }[]} */
  const units = [];
  for (const entry of source.units.slice(0, MAX_UNITS)) {
    const label = cleanText(entry && entry.label, 40);
    const ldm = Number(entry && entry.ldm);
    if (!label || !Number.isFinite(ldm) || ldm <= 0 || ldm > 100) continue;
    const key = slugOf(cleanText(entry.key, 40) || label);
    if (!key || seen.has(key)) continue;
    seen.add(key);
    units.push({ key, label, ldm: Math.round(ldm * 1000) / 1000 });
  }
  return { defaultPct, units };
}

/**
 * Controleert de verdeelregel van een artikel of categorie.
 * @param {*} raw De invoer { mode, pct, perQty, unit }.
 * @param {string[]} unitKeys De bekende vrachteenheden.
 * @returns {{ value?: { mode: string, pct: number|null, perQty: number|null, unit: string }, error?: string, field?: string }} De schone regel, of een fout.
 */
function sanitizeRule(raw, unitKeys) {
  const source = raw && typeof raw === 'object' ? raw : {};
  const mode = cleanText(source.mode, 20);
  if (!MODES.includes(mode)) return { error: 'Kies Volgens categorie, Percentage of Per eenheid.', field: 'mode' };
  let pct = null;
  if (source.pct !== undefined && source.pct !== null && source.pct !== '') {
    pct = Number(source.pct);
    if (!Number.isFinite(pct) || pct < 0 || pct > 100) return { error: 'Het percentage ligt tussen 0 en 100.', field: 'pct' };
    pct = Math.round(pct * 100) / 100;
  }
  let perQty = null;
  if (source.perQty !== undefined && source.perQty !== null && source.perQty !== '') {
    perQty = Number(source.perQty);
    if (!Number.isFinite(perQty) || perQty <= 0 || perQty > 1000000) return { error: 'Het aantal per vrachteenheid is groter dan 0.', field: 'perQty' };
    perQty = Math.round(perQty * 10000) / 10000;
  }
  const unit = cleanText(source.unit, 40);
  if (unit && !unitKeys.includes(unit)) return { error: 'Deze vrachteenheid staat niet in de lijst.', field: 'unit' };
  if (mode === '') return { value: { mode: '', pct: null, perQty: null, unit: '' } };
  if (mode === 'percentage') return { value: { mode, pct, perQty: null, unit: '' } };
  return { value: { mode, pct: null, perQty, unit } };
}

/**
 * Bepaalt welke verdeelregel voor een artikel geldt (artikel > artikelgroep > tweede categorie > hoofdcategorie > standaard).
 * @param {{ item?: object|null, group?: object|null, category?: object|null, middle?: object|null, parent?: object|null }} levels De regels per niveau (middle = de tweede categorie boven een derde categorie) ({ mode, pct, perQty, unit }; mode leeg = niet ingesteld).
 * @param {{ defaultPct: number, units: { key: string, label: string, ldm: number }[] }} settings De instelling.
 * @returns {{ mode: string, pct: number, perQty: number|null, unit: string, ldm: number|null, source: string, warning?: string }} De regel die geldt; bij Per eenheid zonder aantal of bekende eenheid valt hij terug op het percentage met een waarschuwing.
 */
function resolveRule(levels, settings) {
  const names = [['artikel', levels.item], ['artikelgroep', levels.group], ['categorie', levels.category], ['categorie', levels.middle], ['hoofdcategorie', levels.parent]];
  for (const [source, rule] of names) {
    if (!rule || !rule.mode) continue;
    if (rule.mode === 'per_eenheid') {
      const unit = settings.units.find((entry) => entry.key === rule.unit);
      if (rule.perQty > 0 && unit) return { mode: 'per_eenheid', pct: settings.defaultPct, perQty: Number(rule.perQty), unit: unit.key, ldm: unit.ldm, source: String(source) };
      return { mode: 'percentage', pct: settings.defaultPct, perQty: null, unit: '', ldm: null, source: String(source), warning: 'Per eenheid is ingesteld zonder aantal of vrachteenheid: het standaardpercentage is gebruikt.' };
    }
    return { mode: 'percentage', pct: rule.pct == null ? settings.defaultPct : Number(rule.pct), perQty: null, unit: '', ldm: null, source: String(source) };
  }
  return { mode: 'percentage', pct: settings.defaultPct, perQty: null, unit: '', ldm: null, source: 'standaard' };
}

/**
 * Verdeelt een vrachtbedrag over de regels van één zending (zie het kopcommentaar voor de regels).
 * @param {number} amount Het factuurbedrag excl. btw.
 * @param {{ id: string, qty: number, unitCost: number|null, rule: { mode: string, pct: number, perQty: number|null, ldm: number|null } }[]} lines De regels: aantal, inkoopprijs per eenheid (null = onbekend, telt als 0) en hun verdeelregel.
 * @returns {{ amounts: Map<string, number>, basis: string }} Het bedrag per regel (samen precies het factuurbedrag) en de gebruikte verdeling: `regels` (percentage + laadmeters) of `inkoopwaarde`.
 */
function allocate(amount, lines) {
  const cents = Math.round(amount * 100);
  const values = lines.map((line) => line.qty * (line.unitCost == null ? 0 : line.unitCost));
  const percentageIndexes = lines.map((line, index) => index).filter((index) => lines[index].rule.mode === 'percentage');
  const unitIndexes = lines.map((line, index) => index).filter((index) => lines[index].rule.mode === 'per_eenheid');
  /** @type {number[]} */
  const parts = lines.map(() => 0);
  let basis = 'regels';
  const percentageTotal = percentageIndexes.reduce((sum, index) => sum + Math.round(values[index] * lines[index].rule.pct), 0);
  if (!unitIndexes.length || percentageTotal > cents) {
    basis = 'inkoopwaarde';
    const weights = values.some((value) => value > 0) ? values : lines.map((line) => line.qty);
    const weightTotal = weights.reduce((sum, weight) => sum + weight, 0);
    weights.forEach((weight, index) => { parts[index] = Math.round((cents * weight) / weightTotal); });
  } else {
    for (const index of percentageIndexes) parts[index] = Math.round(values[index] * lines[index].rule.pct);
    const rest = cents - percentageTotal;
    const shares = unitIndexes.map((index) => (lines[index].qty / Number(lines[index].rule.perQty)) * Number(lines[index].rule.ldm));
    const shareTotal = shares.reduce((sum, share) => sum + share, 0);
    unitIndexes.forEach((index, position) => { parts[index] = Math.round((rest * shares[position]) / shareTotal); });
  }
  const difference = cents - parts.reduce((sum, part) => sum + part, 0);
  if (difference) {
    let largest = 0;
    parts.forEach((part, index) => { if (part > parts[largest]) largest = index; });
    parts[largest] += difference;
  }
  return { amounts: new Map(lines.map((line, index) => [line.id, parts[index] / 100])), basis };
}

/**
 * Maakt de opslag voor vrachtfacturen en verdeelregels.
 * @param {object} db De database.
 * @param {{ stock: object, settingsOf: Function }} deps De voorraad (`setLayerFreight`) en `settingsOf(tenantId)` (instellingen van de omgeving).
 * @returns {object} settingsOf, ruleLevels, plan, preview, book, invoices, invoice, candidates, setRule.
 */
function createFreightStore(db, { stock, settingsOf }) {
  /**
   * Maakt een query klaar.
   * @param {string} sql De query.
   * @returns {object} De voorbereide query.
   */
  const prepare = (sql) => db.prepare(sql);
  /**
   * De instelling van de omgeving.
   * @param {string} tenantId Id van de omgeving.
   * @returns {{ defaultPct: number, units: { key: string, label: string, ldm: number }[] }} De schone instelling.
   */
  const settingsFor = (tenantId) => sanitizeFreightSettings(settingsOf(tenantId).get('freightSettings'));

  /**
   * Zet de vrachtkolommen van een rij om naar een regel.
   * @param {object|null|undefined} row Rij met freight_mode, freight_pct, freight_per_qty, freight_unit.
   * @returns {{ mode: string, pct: number|null, perQty: number|null, unit: string }|null} De regel, of null zonder rij.
   */
  const ruleOf = (row) => (row ? {
    mode: String(row.freight_mode || ''), pct: row.freight_pct == null ? null : Number(row.freight_pct),
    perQty: row.freight_per_qty == null ? null : Number(row.freight_per_qty), unit: String(row.freight_unit || ''),
  } : null);

  /**
   * De regels per niveau van een lijst artikelen: artikel, artikelgroep, tweede categorie en hoofdcategorie (één query).
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} itemIds De artikel-id's.
   * @returns {Map<string, { item: object|null, group: object|null, category: object|null, middle: object|null, parent: object|null }>} Per artikel de regels per niveau.
   */
  function ruleLevels(tenantId, itemIds) {
    const rows = prepare(`SELECT i.id,
        i.freight_mode AS i_mode, i.freight_pct AS i_pct, i.freight_per_qty AS i_qty, i.freight_unit AS i_unit,
        g.freight_mode AS g_mode, g.freight_pct AS g_pct, g.freight_per_qty AS g_qty, g.freight_unit AS g_unit,
        c.freight_mode AS c_mode, c.freight_pct AS c_pct, c.freight_per_qty AS c_qty, c.freight_unit AS c_unit,
        p.freight_mode AS p_mode, p.freight_pct AS p_pct, p.freight_per_qty AS p_qty, p.freight_unit AS p_unit,
        r.freight_mode AS r_mode, r.freight_pct AS r_pct, r.freight_per_qty AS r_qty, r.freight_unit AS r_unit
      FROM stock_items i
      LEFT JOIN stock_items g ON g.tenant_id = i.tenant_id AND g.id = i.group_id
      LEFT JOIN item_categories c ON c.tenant_id = i.tenant_id AND c.id = COALESCE(i.category_id, g.category_id)
      LEFT JOIN item_categories p ON p.tenant_id = c.tenant_id AND p.id = c.parent_id
      LEFT JOIN item_categories r ON r.tenant_id = p.tenant_id AND r.id = p.parent_id
      WHERE i.tenant_id = ? AND i.id = ANY(?::uuid[])`).all(tenantId, [...new Set(itemIds)]);
    /**
     * Haalt de regel van één niveau uit een rij.
     * @param {object} row De rij.
     * @param {string} prefix Het voorvoegsel van het niveau (i, g, c of p).
     * @returns {object|null} De regel, of null als dat niveau niet bestaat.
     */
    const level = (row, prefix) => (row[`${prefix}_mode`] == null ? null
      : ruleOf({ freight_mode: row[`${prefix}_mode`], freight_pct: row[`${prefix}_pct`], freight_per_qty: row[`${prefix}_qty`], freight_unit: row[`${prefix}_unit`] }));
    // Bij een derde categorie (r gevuld) is p de tweede en r de hoofdcategorie; anders is p de hoofdcategorie.
    return new Map(rows.map((row) => [String(row.id), row.r_mode == null
      ? { item: level(row, 'i'), group: level(row, 'g'), category: level(row, 'c'), middle: null, parent: level(row, 'p') }
      : { item: level(row, 'i'), group: level(row, 'g'), category: level(row, 'c'), middle: level(row, 'p'), parent: level(row, 'r') }]));
  }

  /**
   * Rekent uit hoe een vrachtbedrag over een aantal ontvangsten (voorraadlagen) wordt verdeeld, zonder iets te schrijven.
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} layerIds De lagen van de zending.
   * @param {number} amount Het factuurbedrag excl. btw.
   * @returns {{ lines?: object[], basis?: string, warnings?: string[], error?: string, code?: string, status?: number }} Per laag artikel, aantal, inkoopprijs, regel en bedrag; of een fout.
   */
  function plan(tenantId, layerIds, amount) {
    const layers = prepare(`SELECT l.id, l.item_id, l.qty, l.unit_cost, l.received_at, l.source, i.code, i.name
      FROM stock_layers l JOIN stock_items i ON i.tenant_id = l.tenant_id AND i.id = l.item_id
      WHERE l.tenant_id = ? AND l.id = ANY(?::uuid[])`).all(tenantId, layerIds);
    if (layers.length !== layerIds.length) return { error: 'Een gekozen ontvangst bestaat niet (meer).', code: 'not_found', status: 404 };
    if (layers.some((layer) => layer.source !== 'ontvangst')) return { error: 'Vracht hoort bij een ontvangst; een retour, telling of beginstand heeft geen vrachtfactuur.', code: 'invalid', status: 400 };
    const settings = settingsFor(tenantId);
    const levels = ruleLevels(tenantId, layers.map((layer) => String(layer.item_id)));
    const warnings = [];
    const lines = layers.map((layer) => {
      const rule = resolveRule(levels.get(String(layer.item_id)) || {}, settings);
      if (rule.warning) warnings.push(`${layer.code}: ${rule.warning}`);
      return { layer, rule, unitCost: layer.unit_cost == null ? null : Number(layer.unit_cost) };
    });
    const unknown = lines.filter((line) => line.unitCost == null).map((line) => line.layer.code);
    if (unknown.length) warnings.push(`Zonder inkoopprijs telt de ontvangst niet mee in de verdeling naar inkoopwaarde: ${[...new Set(unknown)].join(', ')}.`);
    const { amounts, basis } = allocate(amount, lines.map((line) => ({ id: String(line.layer.id), qty: Number(line.layer.qty), unitCost: line.unitCost, rule: line.rule })));
    return {
      basis, warnings,
      lines: lines.map((line) => {
        const share = amounts.get(String(line.layer.id)) || 0;
        return {
          layerId: String(line.layer.id), itemId: String(line.layer.item_id), code: line.layer.code, name: line.layer.name, qty: Number(line.layer.qty),
          unitCost: line.unitCost, rule: { mode: line.rule.mode, pct: line.rule.mode === 'percentage' ? line.rule.pct : null, perQty: line.rule.perQty, unit: line.rule.unit, source: line.rule.source },
          amount: share, perUnit: Number(line.layer.qty) > 0 ? Math.round((share / Number(line.layer.qty)) * 10000) / 10000 : 0,
        };
      }),
    };
  }

  /**
   * Controleert de invoer van een vrachtfactuur.
   * @param {*} input { amount, carrier, invoiceNumber, invoiceDate, note, layerIds }.
   * @param {{ numberRequired: boolean }} options Voor het boeken is het factuurnummer verplicht, voor een voorbeeld niet.
   * @returns {{ value?: { amount: number, carrier: string, invoiceNumber: string, invoiceDate: string, note: string, layerIds: string[] }, error?: string, field?: string }} De schone invoer, of een fout.
   */
  function sanitizeInvoice(input, { numberRequired }) {
    const source = input && typeof input === 'object' ? input : {};
    const amount = Number(source.amount);
    if (!Number.isFinite(amount) || amount <= 0 || amount > MAX_AMOUNT) return { error: 'Vul het bedrag van de vrachtfactuur in (excl. btw, groter dan 0).', field: 'amount' };
    const invoiceNumber = cleanText(source.invoiceNumber, 60);
    if (numberRequired && !invoiceNumber) return { error: 'Vul het factuurnummer in.', field: 'invoiceNumber' };
    const invoiceDate = cleanText(source.invoiceDate, 10) || new Date().toISOString().slice(0, 10);
    if (!DATE_PATTERN.test(invoiceDate) || Number.isNaN(Date.parse(`${invoiceDate}T00:00:00Z`)) || new Date(`${invoiceDate}T00:00:00Z`).toISOString().slice(0, 10) !== invoiceDate) return { error: 'Vul een geldige factuurdatum in.', field: 'invoiceDate' };
    if (!Array.isArray(source.layerIds) || !source.layerIds.length || source.layerIds.length > MAX_LAYERS) return { error: `Kies minstens 1 en hoogstens ${MAX_LAYERS} ontvangsten.`, field: 'layerIds' };
    const layerIds = [...new Set(source.layerIds.map((value) => String(value || '')))];
    if (!layerIds.every((value) => UUID.test(value))) return { error: 'Een gekozen ontvangst is niet geldig.', field: 'layerIds' };
    return { value: { amount: round2(amount), carrier: cleanText(source.carrier, 80), invoiceNumber, invoiceDate, note: cleanText(source.note, 200), layerIds } };
  }

  /**
   * Een voorbeeld van de verdeling van een vrachtfactuur (schrijft niets).
   * @param {string} tenantId Id van de omgeving.
   * @param {*} input De invoer van een vrachtfactuur.
   * @returns {{ result?: object, error?: string, field?: string, code?: string, status?: number }} De verdeling of een fout.
   */
  function preview(tenantId, input) {
    const checked = sanitizeInvoice(input, { numberRequired: false });
    if (checked.error || !checked.value) return { error: checked.error, field: checked.field, status: 400 };
    const planned = plan(tenantId, checked.value.layerIds, checked.value.amount);
    if (planned.error) return planned;
    return { result: { amount: checked.value.amount, basis: planned.basis, warnings: planned.warnings, lines: planned.lines } };
  }

  /**
   * Boekt een vrachtfactuur: legt hem vast, verdeelt het bedrag over de gekozen ontvangsten en zet de vracht per eenheid bij elke laag. De vracht
   * vervangt een eerder geschat of handmatig bedrag van die laag; wat al verkocht is behoudt zijn kostprijs. Alles of niets.
   * @param {string} tenantId Id van de omgeving.
   * @param {*} input De invoer van een vrachtfactuur.
   * @param {{ id?: string, display_name?: string, displayName?: string }|null} user Wie boekt.
   * @returns {{ invoice?: object, error?: string, field?: string, code?: string, status?: number }} De factuur met verdeling, of een fout.
   */
  function book(tenantId, input, user) {
    const checked = sanitizeInvoice(input, { numberRequired: true });
    if (checked.error || !checked.value) return { error: checked.error, field: checked.field, status: 400 };
    const value = checked.value;
    return transaction(db, () => {
      const same = prepare('SELECT id FROM freight_invoices WHERE tenant_id = ? AND LOWER(carrier) = LOWER(?) AND LOWER(invoice_number) = LOWER(?)').get(tenantId, value.carrier, value.invoiceNumber);
      if (same) return { error: `Vrachtfactuur ${value.invoiceNumber} van deze vervoerder is al geboekt.`, code: 'duplicate_invoice', field: 'invoiceNumber', status: 409 };
      const planned = plan(tenantId, value.layerIds, value.amount);
      if (planned.error || !planned.lines) return planned;
      const at = new Date().toISOString();
      const invoiceId = crypto.randomUUID();
      prepare(`INSERT INTO freight_invoices (id, tenant_id, invoice_number, carrier, invoice_date, amount, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`)
        .run(invoiceId, tenantId, value.invoiceNumber, value.carrier, value.invoiceDate, value.amount, value.note, user ? cleanText(user.display_name || user.displayName, 120) : '', at);
      for (const line of planned.lines) {
        prepare('INSERT INTO freight_invoice_layers (id, tenant_id, invoice_id, layer_id, item_id, amount, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
          .run(crypto.randomUUID(), tenantId, invoiceId, line.layerId, line.itemId, line.amount, at);
        const total = Number(prepare('SELECT SUM(amount) AS total FROM freight_invoice_layers WHERE tenant_id = ? AND layer_id = ?').get(tenantId, line.layerId).total);
        stock.setLayerFreight(tenantId, line.layerId, { amount: total, source: 'factuur' });
      }
      return { invoice: { id: invoiceId, invoiceNumber: value.invoiceNumber, carrier: value.carrier, invoiceDate: value.invoiceDate, amount: value.amount, note: value.note, basis: planned.basis, warnings: planned.warnings, lines: planned.lines } };
    });
  }

  /**
   * De geboekte vrachtfacturen, nieuwste eerst.
   * @param {string} tenantId Id van de omgeving.
   * @returns {object[]} De facturen met het aantal ontvangsten.
   */
  function invoices(tenantId) {
    return prepare(`SELECT f.id, f.invoice_number, f.carrier, f.invoice_date, f.amount, f.note, f.created_by, f.created_at,
        (SELECT COUNT(*) FROM freight_invoice_layers fl WHERE fl.tenant_id = f.tenant_id AND fl.invoice_id = f.id) AS layers
      FROM freight_invoices f WHERE f.tenant_id = ? ORDER BY f.invoice_date DESC, f.created_at DESC LIMIT 500`).all(tenantId).map((row) => ({
      id: row.id, invoiceNumber: row.invoice_number, carrier: row.carrier, invoiceDate: row.invoice_date, amount: Number(row.amount), note: row.note,
      createdBy: row.created_by, createdAt: row.created_at, layers: Number(row.layers),
    }));
  }

  /**
   * Eén vrachtfactuur met de verdeling over de ontvangsten.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} id Id van de factuur.
   * @returns {object|null} De factuur met regels, of null als hij niet bestaat.
   */
  function invoice(tenantId, id) {
    if (!UUID.test(String(id || ''))) return null;
    const row = prepare('SELECT id, invoice_number, carrier, invoice_date, amount, note, created_by, created_at FROM freight_invoices WHERE tenant_id = ? AND id = ?').get(tenantId, id);
    if (!row) return null;
    const lines = prepare(`SELECT fl.layer_id, fl.amount, l.qty, l.unit_cost, l.received_at, i.id AS item_id, i.code, i.name
      FROM freight_invoice_layers fl JOIN stock_layers l ON l.tenant_id = fl.tenant_id AND l.id = fl.layer_id
      JOIN stock_items i ON i.tenant_id = fl.tenant_id AND i.id = fl.item_id
      WHERE fl.tenant_id = ? AND fl.invoice_id = ? ORDER BY i.code`).all(tenantId, row.id).map((line) => ({
      layerId: line.layer_id, itemId: line.item_id, code: line.code, name: line.name, receivedAt: line.received_at, qty: Number(line.qty),
      unitCost: line.unit_cost == null ? null : Number(line.unit_cost), amount: Number(line.amount), perUnit: Number(line.qty) > 0 ? Math.round((Number(line.amount) / Number(line.qty)) * 10000) / 10000 : 0,
    }));
    return { id: row.id, invoiceNumber: row.invoice_number, carrier: row.carrier, invoiceDate: row.invoice_date, amount: Number(row.amount), note: row.note, createdBy: row.created_by, createdAt: row.created_at, lines };
  }

  /**
   * De ontvangsten (voorraadlagen) waar een vrachtfactuur bij kan horen, nieuwste eerst.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ query?: string, all?: boolean }} filters query zoekt in artikelcode, naam en opmerking (pakbon, leverancier); standaard alleen ontvangsten zonder vrachtfactuur, met `all` ook de rest.
   * @returns {object[]} De ontvangsten (hoogstens 200).
   */
  function candidates(tenantId, { query = '', all = false } = {}) {
    const text = cleanText(query, 80).toLowerCase();
    const like = `%${text.replace(/[\\%_]/g, (char) => `\\${char}`)}%`;
    const rows = prepare(`SELECT l.id, l.item_id, l.qty, l.unit_cost, l.freight_unit_cost, l.freight_amount, l.freight_source,
        to_char(l.received_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.MS"Z"') AS received_at, i.code, i.name, COALESCE(m.note, '') AS note,
        (SELECT string_agg(f.invoice_number, ', ' ORDER BY f.invoice_date) FROM freight_invoice_layers fl JOIN freight_invoices f ON f.tenant_id = fl.tenant_id AND f.id = fl.invoice_id
          WHERE fl.tenant_id = l.tenant_id AND fl.layer_id = l.id) AS invoices
      FROM stock_layers l JOIN stock_items i ON i.tenant_id = l.tenant_id AND i.id = l.item_id LEFT JOIN stock_movements m ON m.tenant_id = l.tenant_id AND m.id = l.movement_id
      WHERE l.tenant_id = ? AND l.source = 'ontvangst' AND (? OR l.freight_source <> 'factuur')
        AND (? = '' OR LOWER(i.code) LIKE ? ESCAPE '\\' OR LOWER(i.name) LIKE ? ESCAPE '\\' OR LOWER(COALESCE(m.note, '')) LIKE ? ESCAPE '\\')
      ORDER BY l.received_at DESC, l.id LIMIT 200`).all(tenantId, all ? true : false, text, like, like, like);
    return rows.map((row) => ({
      layerId: row.id, itemId: row.item_id, code: row.code, name: row.name, receivedAt: row.received_at, qty: Number(row.qty), note: row.note,
      unitCost: row.unit_cost == null ? null : Number(row.unit_cost), freightUnitCost: row.freight_unit_cost == null ? null : Number(row.freight_unit_cost),
      freightSource: row.freight_source || '', invoices: row.invoices || '',
    }));
  }

  /**
   * Leest de verdeelregel van een artikel of categorie, met de regel die uiteindelijk geldt.
   * @param {string} tenantId Id van de omgeving.
   * @param {'item'|'category'} kind Artikel of categorie.
   * @param {string} id Id van het artikel of de categorie.
   * @returns {{ rule: object, resolved: object, settings: object }|null} De eigen regel, de regel die geldt en de instelling; null als het niet bestaat.
   */
  function ruleView(tenantId, kind, id) {
    if (!UUID.test(String(id || ''))) return null;
    const table = kind === 'item' ? 'stock_items' : 'item_categories';
    const row = prepare(`SELECT id, freight_mode, freight_pct, freight_per_qty, freight_unit FROM ${table} WHERE tenant_id = ? AND id = ?`).get(tenantId, id);
    if (!row) return null;
    const settings = settingsFor(tenantId);
    let levels;
    if (kind === 'item') levels = ruleLevels(tenantId, [id]).get(String(id)) || {};
    else {
      const above = prepare(`SELECT p.freight_mode AS p_mode, p.freight_pct AS p_pct, p.freight_per_qty AS p_qty, p.freight_unit AS p_unit,
          r.freight_mode AS r_mode, r.freight_pct AS r_pct, r.freight_per_qty AS r_qty, r.freight_unit AS r_unit
        FROM item_categories c LEFT JOIN item_categories p ON p.tenant_id = c.tenant_id AND p.id = c.parent_id
        LEFT JOIN item_categories r ON r.tenant_id = p.tenant_id AND r.id = p.parent_id WHERE c.tenant_id = ? AND c.id = ?`).get(tenantId, id);
      /**
       * De regel van een bovenliggend niveau, of null als dat niveau niet bestaat.
       * @param {string} prefix p of r.
       * @returns {object|null} De regel.
       */
      const aboveRule = (prefix) => (above[`${prefix}_mode`] == null ? null : ruleOf({ freight_mode: above[`${prefix}_mode`], freight_pct: above[`${prefix}_pct`], freight_per_qty: above[`${prefix}_qty`], freight_unit: above[`${prefix}_unit`] }));
      levels = above.r_mode == null ? { category: ruleOf(row), parent: aboveRule('p') } : { category: ruleOf(row), middle: aboveRule('p'), parent: aboveRule('r') };
    }
    return { rule: ruleOf(row), resolved: resolveRule(levels, settings), settings };
  }

  /**
   * Zet de verdeelregel van een artikel of categorie.
   * @param {string} tenantId Id van de omgeving.
   * @param {'item'|'category'} kind Artikel of categorie.
   * @param {string} id Id van het artikel of de categorie.
   * @param {*} input De regel { mode, pct, perQty, unit }.
   * @returns {{ view?: object, error?: string, field?: string, status?: number }} De nieuwe stand, of een fout.
   */
  function setRule(tenantId, kind, id, input) {
    const settings = settingsFor(tenantId);
    const checked = sanitizeRule(input, settings.units.map((unit) => unit.key));
    if (checked.error || !checked.value) return { error: checked.error, field: checked.field, status: 400 };
    if (!ruleView(tenantId, kind, id)) return { error: 'not_found', status: 404 };
    const table = kind === 'item' ? 'stock_items' : 'item_categories';
    const rule = checked.value;
    prepare(`UPDATE ${table} SET freight_mode = ?, freight_pct = ?, freight_per_qty = ?, freight_unit = ? WHERE tenant_id = ? AND id = ?`).run(rule.mode, rule.pct, rule.perQty, rule.unit, tenantId, id);
    return { view: ruleView(tenantId, kind, id) };
  }

  /**
   * Zet een vrachtbedrag dat op een bon staat (zonder factuur) op de ontvangen lagen: verdeeld volgens de regels, bron `handmatig`.
   * Draait in de transactie van de aanroeper.
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} layerIds De lagen van de ontvangst.
   * @param {number} amount Het vrachtbedrag excl. btw.
   * @returns {{ basis?: string, warnings?: string[], error?: string, status?: number }} De verdeling, of een fout.
   */
  function applyManual(tenantId, layerIds, amount) {
    if (!layerIds.length) return { error: 'Er is niets ontvangen om vracht over te verdelen.', status: 409 };
    const planned = plan(tenantId, layerIds, amount);
    if (planned.error || !planned.lines) return planned;
    for (const line of planned.lines) stock.setLayerFreight(tenantId, line.layerId, { amount: line.amount, source: 'handmatig' });
    return { basis: planned.basis, warnings: planned.warnings };
  }

  return { settingsFor, ruleLevels, plan, preview, book, applyManual, invoices, invoice, candidates, ruleView, setRule };
}

/**
 * Hangt de routes van de vracht aan de app: lezen en boeken met recht `voorraad`, de instelling opslaan met recht `beheer`.
 * @param {object} app De Express-app.
 * @param {{ freight: object, settingsOf: Function, requireRight: Function, requireJson: Function, audit: Function }} deps De opslag en hulpfuncties van de server.
 * @returns {void}
 */
function registerFreightRoutes(app, { freight, settingsOf, requireRight, requireJson, audit }) {
  const requireStock = requireRight('voorraad');
  const requireAdmin = requireRight('beheer');
  const bookLimiter = createRateLimiter({ windowMs: 60 * 1000, max: 30, keyFn: (req) => `freight:${req.tenantId}:${req.user && req.user.id}` });
  /**
   * De actieve omgeving van het verzoek.
   * @param {object} req Het verzoek.
   * @returns {string} Id van de omgeving.
   */
  const tenantOf = (req) => req.tenantId || req.user.tenant_id;
  /**
   * Stuurt een fout van de opslag als antwoord.
   * @param {object} res Het antwoord.
   * @param {{ error?: string, field?: string, code?: string, status?: number }} out De fout.
   * @returns {void}
   */
  const fail = (res, out) => {
    if (out.status === 404) { res.status(404).json({ error: 'not_found' }); return; }
    res.status(out.status || 400).json({ error: out.code || 'invalid', message: out.error, field: out.field });
  };

  app.get('/api/stock/freight/settings', requireStock, (req, res) => {
    res.set('Cache-Control', 'no-store');
    res.json(freight.settingsFor(tenantOf(req)));
  });

  app.put('/api/stock/freight/settings', requireAdmin, requireJson, (req, res) => {
    const tenantId = tenantOf(req);
    const clean = sanitizeFreightSettings(req.body);
    settingsOf(tenantId).update({ freightSettings: clean }, req.user.id);
    audit(req, 'vracht_instelling_gewijzigd', { standaard: clean.defaultPct, eenheden: clean.units.length });
    res.set('Cache-Control', 'no-store');
    res.json(freight.settingsFor(tenantId));
  });

  app.get('/api/stock/freight/layers', requireStock, (req, res) => {
    res.set('Cache-Control', 'no-store');
    res.json({ items: freight.candidates(tenantOf(req), { query: String(req.query.q || ''), all: req.query.all === '1' }) });
  });

  app.post('/api/stock/freight/preview', requireStock, requireJson, bookLimiter, (req, res) => {
    const out = freight.preview(tenantOf(req), req.body);
    if (out.error) return fail(res, out);
    res.json(out.result);
  });

  app.get('/api/stock/freight/invoices', requireStock, (req, res) => {
    res.set('Cache-Control', 'no-store');
    res.json({ items: freight.invoices(tenantOf(req)) });
  });

  app.get('/api/stock/freight/invoices/:id', requireStock, (req, res) => {
    const invoice = freight.invoice(tenantOf(req), req.params.id);
    if (!invoice) return res.status(404).json({ error: 'not_found' });
    res.set('Cache-Control', 'no-store');
    res.json({ invoice });
  });

  app.post('/api/stock/freight/invoices', requireStock, requireJson, bookLimiter, (req, res) => {
    const out = freight.book(tenantOf(req), req.body, req.user);
    if (out.error || !out.invoice) return fail(res, out);
    audit(req, 'vrachtfactuur_geboekt', { nummer: out.invoice.invoiceNumber, bedrag: out.invoice.amount, ontvangsten: out.invoice.lines.length, verdeling: out.invoice.basis });
    res.status(201).json({ invoice: out.invoice });
  });

  for (const [kind, path] of [['item', '/api/stock/items/:id/freight'], ['category', '/api/stock/categories/:id/freight']]) {
    app.get(path, requireStock, (req, res) => {
      const view = freight.ruleView(tenantOf(req), /** @type {'item'|'category'} */ (kind), req.params.id);
      if (!view) return res.status(404).json({ error: 'not_found' });
      res.set('Cache-Control', 'no-store');
      res.json(view);
    });
    app.put(path, requireStock, requireJson, (req, res) => {
      const out = freight.setRule(tenantOf(req), /** @type {'item'|'category'} */ (kind), req.params.id, req.body);
      if (out.error) return fail(res, out);
      audit(req, 'vracht_regel_gewijzigd', { soort: kind, id: req.params.id, modus: out.view.rule.mode || 'volgens categorie' });
      res.json(out.view);
    });
  }
}

module.exports = { DEFAULT_PCT, DEFAULT_UNITS, sanitizeFreightSettings, sanitizeRule, resolveRule, allocate, createFreightStore, registerFreightRoutes };
