// Voorraadtelling via Excel (Melding: TAK-0029): de voorraad-export krijgt kolommen Geteld aantal, Inkoopdatum en Opmerking telling;
// hetzelfde bestand wordt hier teruggelezen. Eerst een controle per artikel (geen schrijfactie), daarna het boeken van een mutatie
// van soort telling per artikel via stock.applyCountLines. Dezelfde artikelcode meerdere keren = meerdere voorraadlagen (FIFO).
// Een fout in één regel van een artikel houdt het hele artikel tegen. Lege Geteld aantal = overslaan, een lege prijs wist nooit iets.
// @ts-check
const { normalizeCode } = require('./stock-helpers');
const { cellText, parseNumber, readTable, BATCH_SIZE, yieldToEventLoop } = require('../platform/excel-import');
const { createRateLimiter } = require('../beveiliging/rate-limit');
const { clientKey } = require('../beveiliging/auth');

/** Hoeveel regels een telling hoogstens bevat (een volledige voorraadlijst past erin). */
const MAX_COUNT_ROWS = 5000;

/** De kolommen van de telling die gelezen worden; alle andere kolommen van de export worden genegeerd. */
const FIELDS = [
  { key: 'code', label: 'Artikelcode', aliases: ['code', 'artikelcode intern'], required: true, example: 'WC-5674', hint: 'Het artikel wordt op de code herkend. Dezelfde code mag vaker voorkomen: elke regel is dan een voorraadlaag.' },
  { key: 'countedQty', label: 'Geteld aantal', aliases: ['geteld', 'aantal geteld', 'telling'], required: true, example: '40', hint: 'Leeg = niet geteld (overslaan). 0 = voorraad op 0 zetten. Een artikel met meerdere regels: het totaal is de som.' },
  { key: 'costPrice', label: 'Inkoopprijs', aliases: ['inkoopprijs per eenheid excl btw', 'inkoopprijs per eenheid', 'inkoopprijs excl btw'], example: '1,10', hint: 'Per eenheid, excl. btw. Leeg = de huidige inkoopprijs blijft; een lege cel wist nooit een prijs.' },
  { key: 'date', label: 'Inkoopdatum', aliases: ['datum inkoop', 'inkoop datum'], example: '01-03-2026', hint: 'Bepaalt de volgorde van de lagen (oudste eerst). Leeg = volgorde van de regels in het bestand.' },
  { key: 'note', label: 'Opmerking telling', aliases: ['opmerking'], example: '', hint: 'Komt bij de mutatie in het voorraadlogboek.' },
];

/**
 * Leest een datum als dd-mm-jjjj, dd/mm/jjjj of jjjj-mm-dd.
 * @param {string} text De tekst uit de cel.
 * @returns {string|null|undefined} De datum als jjjj-mm-dd, null bij een lege cel, undefined als de datum niet bestaat.
 */
function parseDate(text) {
  if (!text) return null;
  let year; let month; let day;
  let match = /^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T ].*)?$/.exec(text);
  if (match) [, year, month, day] = match;
  else if ((match = /^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$/.exec(text))) [, day, month, year] = match;
  else return undefined;
  const date = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)));
  if (date.getUTCFullYear() !== Number(year) || date.getUTCMonth() !== Number(month) - 1 || date.getUTCDate() !== Number(day)) return undefined;
  return date.toISOString().slice(0, 10);
}

/**
 * Rondt af op twee decimalen.
 * @param {number} value Het bedrag.
 * @returns {number} Het afgeronde bedrag.
 */
const round2 = (value) => Math.round(value * 100) / 100;

/**
 * Maakt van een bedrag leesbare tekst, bijv. "€ 1,10".
 * @param {number|null|undefined} value Het bedrag.
 * @returns {string} De tekst (leeg bij niets).
 */
const euro = (value) => (value == null ? '' : `€ ${Number(value).toFixed(2).replace('.', ',')}`);

/**
 * Controleert een telling tegen de voorraad. Schrijft niets.
 * @param {{ stock: object, tenantId: string, body: object }} options De opslag, omgeving en het verzoek ({ headers, rows }).
 * @returns {{ error?: string, unknown?: string[], results?: object[], counts?: object, summary?: string[] }} De controle of een melding.
 */
function planCountImport({ stock, tenantId, body }) {
  const table = readTable(body, FIELDS, { maxRows: MAX_COUNT_ROWS });
  if (table.error) return table;
  const byCode = new Map(stock.list(tenantId, { archived: true }).map((item) => [item.code, item]));
  /** @type {Map<string, { line: number, code: string, item: ?object, rows: object[], problems: string[] }>} */
  const groups = new Map();
  for (const { line, values } of table.rows) {
    const code = normalizeCode(cellText(values.code));
    if (!code) continue;
    if (!groups.has(code)) groups.set(code, { line, code, item: byCode.get(code) || null, rows: [], problems: [] });
    const group = groups.get(code);
    const qtyText = cellText(values.countedQty);
    const qty = qtyText ? parseNumber(qtyText) : null;
    if (qtyText && (qty === undefined || qty === null)) group.problems.push(`Regel ${line}: Geteld aantal "${qtyText}" is geen getal.`);
    else if (qty != null && qty < 0) group.problems.push(`Regel ${line}: Geteld aantal mag niet negatief zijn.`);
    const costText = cellText(values.costPrice);
    const costPrice = costText ? parseNumber(costText) : null;
    if (costText && (costPrice === undefined || costPrice === null)) group.problems.push(`Regel ${line}: Inkoopprijs "${costText}" is geen geldig bedrag.`);
    else if (costPrice != null && costPrice < 0) group.problems.push(`Regel ${line}: Inkoopprijs mag niet negatief zijn.`);
    const dateText = cellText(values.date);
    const date = parseDate(dateText);
    if (date === undefined) group.problems.push(`Regel ${line}: Inkoopdatum "${dateText}" is geen geldige datum.`);
    group.rows.push({ line, qty: qty === undefined ? null : qty, unitCost: costPrice === undefined ? null : costPrice, date: date || '', note: cellText(values.note) });
  }
  let valueDifference = 0;
  const results = [...groups.values()].map((group) => {
    const { item } = group;
    const base = { line: group.line, code: group.code, name: item ? item.name : '', problems: group.problems, warnings: [], changes: [], plan: null };
    if (!item) return { ...base, status: 'fout', problems: [`Artikelcode ${group.code} bestaat niet.`, ...group.problems] };
    if (item.archived) return { ...base, status: 'fout', problems: ['Dit artikel is gearchiveerd.', ...group.problems] };
    if (item.isGroup) return { ...base, status: 'fout', problems: ['Een artikelgroep heeft geen voorraad; tel de subartikelen.', ...group.problems] };
    if (group.problems.length) return { ...base, status: 'fout' };
    const counted = group.rows.filter((row) => row.qty != null);
    const priced = group.rows.filter((row) => row.unitCost != null);
    const lastCost = priced.length ? priced[priced.length - 1].unitCost : null;
    const costChanges = lastCost != null && (item.costPrice == null || Math.abs(Number(item.costPrice) - lastCost) > 0.00005);
    const changes = [];
    if (!counted.length && !priced.length) return { ...base, status: 'overgeslagen', warnings: ['Niet geteld: Geteld aantal is leeg.'] };
    const note = group.rows.map((row) => row.note).find(Boolean) || '';
    const plan = { itemId: item.id, lines: group.rows.map((row) => ({ qty: row.qty, unitCost: row.unitCost, date: row.date })), note };
    let changed = costChanges;
    if (counted.length) {
      const total = Math.round(counted.reduce((sum, row) => sum + row.qty, 0) * 1000) / 1000;
      const onHand = Number(item.onHand) || 0;
      const difference = Math.round((total - onHand) * 1000) / 1000;
      const fallbackCost = item.costPrice == null ? null : Number(item.costPrice);
      if (counted.length > 1) {
        changed = true;
        counted.forEach((row, index) => changes.push({ label: `Laag ${index + 1}`, from: '', to: `${row.qty} × ${euro(row.unitCost ?? fallbackCost) || 'prijs onbekend'}${row.date ? ` (${row.date})` : ''}` }));
        valueDifference += counted.reduce((sum, row) => sum + row.qty * (row.unitCost ?? fallbackCost ?? 0), 0) - (Number(item.value) || 0);
      } else {
        if (counted[0].date) base.warnings.push('Inkoopdatum wordt bij één regel niet gebruikt; zet de regel meerdere keren voor aparte lagen.');
        const cost = counted[0].unitCost ?? fallbackCost;
        if (difference !== 0) changed = true;
        if (difference > 0 && cost != null) valueDifference += difference * cost;
        else if (difference < 0 && fallbackCost != null) valueDifference += difference * fallbackCost;
      }
      changes.unshift({ label: 'Voorraad', from: String(onHand), to: `${total} (verschil ${difference > 0 ? '+' : ''}${difference})` });
    } else changes.push({ label: 'Alleen inkoopprijs', from: '', to: 'geen voorraadmutatie' });
    if (costChanges) changes.push({ label: 'Inkoopprijs', from: item.costPrice == null ? '' : euro(item.costPrice), to: euro(lastCost) });
    return { ...base, status: changed ? 'wijzigt' : 'ongewijzigd', changes: changed ? changes : [], plan };
  });
  /** @type {Record<string, number>} */
  const counts = { nieuw: 0, wijzigt: 0, ongewijzigd: 0, overgeslagen: 0, fout: 0 };
  for (const result of results) counts[result.status] = (counts[result.status] || 0) + 1;
  const summary = [`${results.length} artikelen in het bestand. Waardeverschil door de telling: ${euro(round2(valueDifference)) || '€ 0,00'}.`];
  return { unknown: table.unknown, results, counts, summary };
}

/**
 * Boekt de gewijzigde artikelen van een gecontroleerde telling.
 * @param {{ stock: object, tenantId: string, user: object, results: object[] }} options De opslag, omgeving, gebruiker en de uitkomst van planCountImport.
 * @returns {Promise<{ updated: number, failed: { line: number, code: string, message: string }[] }>} De aantallen.
 */
async function applyCountImport({ stock, tenantId, user, results }) {
  let updated = 0;
  const failed = [];
  const stamp = new Date().toLocaleDateString('nl-NL', { timeZone: 'Europe/Amsterdam', day: '2-digit', month: '2-digit', year: 'numeric' }).replace(/\//g, '-');
  let handled = 0;
  for (const result of results) {
    if (result.status !== 'wijzigt') continue;
    if (handled > 0 && handled % BATCH_SIZE === 0) await yieldToEventLoop();
    handled += 1;
    const { plan } = result;
    const note = `Telling via Excel ${stamp}${plan.note ? `: ${plan.note}` : ''}`;
    const out = stock.applyCountLines(tenantId, user, plan.itemId, plan.lines, note);
    if (out.error) failed.push({ line: result.line, code: result.code, message: out.error });
    else updated += 1;
  }
  return { updated, failed };
}

/**
 * Registreert de routes van de telling via Excel: de velden (voor de uitleg) en de controle/verwerking.
 * @param {object} app De Express-app.
 * @param {{ stock: object, requireRight: Function, requireJson: Function, audit: Function }} ctx De afhankelijkheden van registerStockRoutes.
 * @returns {void}
 */
function registerCountImportRoutes(app, ctx) {
  const { stock, requireRight, requireJson, audit } = ctx;
  const requireStock = requireRight('voorraad');
  const perUser = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 30, keyFn: (req) => `voorraadtelling-excel:${req.user?.id || clientKey(req)}` });

  app.get('/api/stock/import-count/fields', requireStock, (req, res) => {
    res.json({ max: MAX_COUNT_ROWS, fields: FIELDS.map(({ label, required, example, hint }) => ({ label, required: Boolean(required), example, hint })) });
  });

  app.post('/api/stock/import-count', requireJson, requireStock, perUser, async (req, res, next) => {
    try {
      const body = req.body || {};
      const tenantId = req.tenantId || req.user.tenant_id;
      const plan = planCountImport({ stock, tenantId, body });
      if (plan.error) return res.status(400).json({ error: 'invalid_import', message: plan.error });
      const preview = { unknown: plan.unknown, counts: plan.counts, summary: plan.summary, rows: plan.results.map(({ line, status, code, name, problems, warnings, changes }) => ({ line, status, code, name, problems, warnings, changes })) };
      if (body.apply !== true) return res.json(preview);
      if (plan.counts.fout && body.skipErrors !== true) return res.status(409).json({ error: 'has_errors', message: 'Het bestand bevat artikelen met fouten. Herstel ze, of verwerk alleen de goede artikelen.', ...preview });
      const done = await applyCountImport({ stock, tenantId, user: req.user, results: plan.results });
      audit(req, 'voorraad_telling_excel', { geboekt: done.updated, overgeslagen: plan.counts.overgeslagen, fouten: plan.counts.fout, mislukt: done.failed.length });
      return res.json({ ...done, skipped: plan.counts.overgeslagen + plan.counts.fout, unchanged: plan.counts.ongewijzigd });
    } catch (error) {
      return next(error);
    }
  });
}

module.exports = { FIELDS, MAX_COUNT_ROWS, parseDate, planCountImport, applyCountImport, registerCountImportRoutes };
