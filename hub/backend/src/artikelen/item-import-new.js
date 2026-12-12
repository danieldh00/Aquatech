// Nieuwe artikelen importeren uit het compacte Excel-sjabloon op Alle artikelen (Melding: TAK-0019): 12 kolommen, eerst een controle met
// rijnummer en reden per foute regel, daarna verwerken. Een nieuwe code maakt een artikel aan dat direct bruikbaar is maar verborgen
// blijft in de webshop; een bestaande code blijft ongewijzigd, alleen de inkoopprijs wordt bijgewerkt. Eenheid, categorie, merk,
// leverancier en voorraadstatus moeten al bestaan: de import maakt niets nieuws aan. Opslaan loopt via stock.create/update en
// suppliers.setForItem, dus EAN-regels, prijshistorie en prijsfactor werken zoals in het artikelformulier.
// @ts-check
const { normalizeCode, sanitizeItem } = require('./stock-helpers');
const { cellText, parseNumber, readTable, countStatuses, BATCH_SIZE, yieldToEventLoop } = require('../platform/excel-import');
const { categoryByNames } = require('./item-import');
const StockDisplay = require('../webshop/stock-display');
const { createRateLimiter } = require('../beveiliging/rate-limit');
const { clientKey } = require('../beveiliging/auth');

/** Hoeveel artikelen een import hoogstens bevat. */
const MAX_ITEMS = 1000;

/** De kolommen van het sjabloon, in volgorde. */
const FIELDS = [
  { key: 'code', label: 'Artikelcode intern', aliases: ['artikelcode', 'code', 'interne code'], required: true, example: 'PKM60', hint: 'Zelf te kiezen en uniek. Bestaat de code al, dan blijft het artikel staan en wordt alleen de inkoopprijs bijgewerkt.' },
  { key: 'name', label: 'Omschrijving', aliases: ['naam', 'artikelnaam'], required: true, example: 'Pedrollo PKm 60 perifere pomp 0,37 kW 230V', hint: 'Verplicht bij een nieuw artikel.' },
  { key: 'supplierNumber', label: 'Leveranciersnummer', aliases: ['leverancier nummer', 'leveranciercode', 'leverancier'], example: 'L0012', hint: 'Het nummer van de leverancier zoals bij Leveranciers (of de naam). Optioneel; moet bestaan.' },
  { key: 'supplierSku', label: 'Artikelcode leverancier', aliases: ['fabrikantcode', 'artikelnummer leverancier', 'code leverancier'], example: '41PNK60A1EU', hint: 'Fabrikant- of leveranciercode. Optioneel; werkt alleen samen met een leverancier.' },
  { key: 'costPrice', label: 'Inkoopprijs excl btw', aliases: ['inkoopprijs', 'inkoop'], required: true, example: '125,40', hint: 'Verplicht. Komma en punt zijn allebei goed.' },
  { key: 'unit', label: 'Eenheid', aliases: [], required: true, example: 'st', hint: 'Verplicht bij een nieuw artikel; moet bestaan (zie het tabblad Toegestane waarden).' },
  { key: 'mainCategory', label: 'Hoofdcategorie', aliases: ['hoofd categorie'], required: true, example: 'Pompen', hint: 'Verplicht bij een nieuw artikel; moet bestaan.' },
  { key: 'subCategory', label: 'Categorie', aliases: ['tweede categorie', 'subcategorie'], required: true, example: 'Perifere pompen', hint: 'Verplicht bij een nieuw artikel; de tweede categorie onder de hoofdcategorie.' },
  { key: 'brand', label: 'Merk', aliases: [], example: 'Pedrollo', hint: 'Optioneel; moet bestaan bij Merken & soorten.' },
  { key: 'stockDisplay', label: 'Voorraadstatus', aliases: ['voorraadweergave', 'status'], example: 'Op voorraad', hint: 'Optioneel; een vaste status uit het tabblad Toegestane waarden. Leeg = automatisch.' },
  { key: 'priceMode', label: 'Prijsbepaling', aliases: ['prijsmodus'], required: true, example: 'Factor', hint: 'Verplicht bij een nieuw artikel: Factor of Vaste prijs.' },
  { key: 'priceValue', label: 'Waarde', aliases: ['factor of prijs'], required: true, example: '1,6', hint: 'Bij Factor de factor (verkoopprijs = inkoopprijs × factor), bij Vaste prijs de verkoopprijs excl. btw.' },
];

/**
 * Vergelijkt twee namen zonder letterverschil of spaties aan de randen.
 * @param {*} left De ene tekst.
 * @param {*} right De andere tekst.
 * @returns {boolean} true als ze gelijk zijn.
 */
const same = (left, right) => String(left).trim().toLowerCase() === String(right).trim().toLowerCase();

/**
 * Zoekt een voorraadstatus op zijn naam of sleutel.
 * @param {string} text De tekst uit het bestand.
 * @returns {string|null} De sleutel, of null als de status niet bestaat.
 */
function statusKeyOf(text) {
  const found = Object.entries(StockDisplay.STATUSES).find(([key, name]) => same(key, text) || same(name, text));
  return found ? found[0] : null;
}

/**
 * De toegestane waarden per lijstkolom, voor het sjabloon.
 * @param {{ stock: object, tenantId: string, categories: { categories: object[] }, groups?: object, suppliers?: object }} lookups De opslag en lijsten.
 * @returns {Record<string, string[]>} Lijstnaam → waarden.
 */
function allowedValues({ stock, tenantId, categories, groups, suppliers }) {
  const mains = categories.categories.filter((category) => !category.parentId);
  return {
    Eenheid: stock.units(tenantId).map((unit) => unit.name),
    Hoofdcategorie: mains.map((category) => category.name),
    Categorie: categories.categories.filter((category) => category.parentId && mains.some((main) => main.id === category.parentId) && category.selectable !== false).map((category) => `${mains.find((main) => main.id === category.parentId).name} / ${category.name}`),
    Merk: groups ? groups.list(tenantId).mainGroups.map((group) => group.name) : [],
    Leverancier: suppliers ? suppliers.list(tenantId).map((supplier) => `${supplier.code} - ${supplier.name}`) : [],
    Voorraadstatus: Object.values(StockDisplay.STATUSES),
    Prijsbepaling: ['Factor', 'Vaste prijs'],
  };
}

/**
 * Controleert een bestand met nieuwe artikelen tegen de bestaande artikelen. Schrijft niets.
 * @param {{ stock: object, tenantId: string, body: object, categories?: { categories: object[] }, groups?: object, suppliers?: object }} options De opslag, omgeving, het verzoek ({ headers, rows }) en de lijsten van de omgeving.
 * @returns {{ error?: string, unknown?: string[], results?: object[], counts?: object }} De controle of een melding.
 */
function planNewItemImport({ stock, tenantId, body, categories = { categories: [] }, groups = null, suppliers = null }) {
  const table = readTable(body, FIELDS);
  if (table.error) return table;
  if (table.rows.length > MAX_ITEMS) return { error: `Hoogstens ${MAX_ITEMS} artikelen per keer.` };
  const byCode = new Map(stock.list(tenantId, { archived: true }).map((item) => [item.code, item]));
  const unitNames = stock.units(tenantId).map((unit) => unit.name);
  const brandNames = groups ? groups.list(tenantId).mainGroups.map((group) => group.name) : [];
  const supplierList = suppliers ? suppliers.list(tenantId) : [];
  const seenCodes = new Set();
  const results = table.rows.map(({ line, values }) => {
    const code = normalizeCode(cellText(values.code));
    const problems = [];
    const existing = byCode.get(code) || null;
    if (!code) problems.push('Artikelcode intern ontbreekt.');
    else if (seenCodes.has(code)) problems.push('Deze artikelcode staat al eerder in het bestand.');
    seenCodes.add(code);
    /** @type {{ existing: ?object, raw: Record<string, any>, supplier: ?object }} */
    const plan = { existing, raw: { code }, supplier: null };
    let changes = [];
    const costText = cellText(values.costPrice);
    const costPrice = costText ? parseNumber(costText) : undefined;
    if (!costText) problems.push('Inkoopprijs ontbreekt.');
    else if (costPrice === undefined || costPrice < 0) problems.push('Inkoopprijs is geen geldig bedrag.');
    if (existing) {
      if (existing.archived) problems.push('Dit artikel is gearchiveerd; zet het eerst terug uit het archief.');
      else if (existing.isGroup) problems.push('Een artikelgroep wijzig je niet via de import; importeer de subartikelen zelf.');
      else if (!problems.length && (existing.costPrice == null || Number(existing.costPrice) !== costPrice)) changes = [{ field: 'costPrice', label: 'Inkoopprijs', from: existing.costPrice == null ? '' : String(existing.costPrice), to: String(costPrice) }];
      if (!problems.length) plan.raw = { costPrice };
    } else if (code) {
      const raw = { code, name: cellText(values.name), costPrice, shopSync: false };
      if (!raw.name) problems.push('Omschrijving ontbreekt.');
      const unit = cellText(values.unit);
      const knownUnit = unit && unitNames.find((name) => same(name, unit));
      if (!unit) problems.push('Eenheid ontbreekt.');
      else if (!knownUnit) problems.push(`Eenheid "${unit}" bestaat niet.`);
      else raw.unit = knownUnit;
      const found = categoryByNames(categories, cellText(values.mainCategory), cellText(values.subCategory));
      if (!cellText(values.mainCategory) || !cellText(values.subCategory)) problems.push('Hoofdcategorie en Categorie zijn verplicht.');
      else if (found.error) problems.push(found.error);
      else raw.categoryId = found.category.id;
      const brand = cellText(values.brand);
      if (brand) {
        const knownBrand = brandNames.find((name) => same(name, brand));
        if (!knownBrand) problems.push(`Merk "${brand}" bestaat niet.`);
        else raw.brand = knownBrand;
      }
      const statusText = cellText(values.stockDisplay);
      if (statusText) {
        const key = statusKeyOf(statusText);
        if (!key) problems.push(`Voorraadstatus "${statusText}" bestaat niet.`);
        else raw.stockDisplay = key;
      }
      const mode = cellText(values.priceMode);
      const valueText = cellText(values.priceValue);
      const value = valueText ? parseNumber(valueText) : undefined;
      if (same(mode, 'factor')) {
        raw.priceMode = 'factor';
        if (value === undefined || value <= 0) problems.push('Waarde moet bij Factor een factor groter dan 0 zijn.');
        else raw.priceFactor = value;
      } else if (same(mode, 'vaste prijs') || same(mode, 'vast')) {
        raw.priceMode = 'vast';
        if (value === undefined || value < 0) problems.push('Waarde moet bij Vaste prijs de verkoopprijs zijn.');
        else raw.salePrice = value;
      } else problems.push(mode ? `Prijsbepaling "${mode}" bestaat niet (kies Factor of Vaste prijs).` : 'Prijsbepaling ontbreekt.');
      const supplierText = cellText(values.supplierNumber);
      const supplierSku = cellText(values.supplierSku);
      if (supplierText) {
        const supplier = supplierList.find((candidate) => same(candidate.code, supplierText) || same(candidate.name, supplierText));
        if (!supplier) problems.push(`Leverancier "${supplierText}" bestaat niet.`);
        else plan.supplier = { supplierId: supplier.id, supplierSku, costPrice: costPrice === undefined ? null : costPrice, preferred: true };
      } else if (supplierSku) problems.push('Artikelcode leverancier heeft een leverancier nodig.');
      // Zelfde controle als bij opslaan, zodat een regel niet pas bij Verwerken faalt.
      if (!problems.length) {
        const checked = sanitizeItem(raw);
        if (checked.error) problems.push(checked.error);
      }
      plan.raw = raw;
    }
    const status = problems.length ? 'fout' : (!existing ? 'nieuw' : (changes.length ? 'wijzigt' : 'ongewijzigd'));
    return { line, code, name: cellText(values.name) || (existing && existing.name) || '', status, problems, warnings: [], changes, plan };
  });
  return { unknown: table.unknown, results, counts: countStatuses(results) };
}

/**
 * Verwerkt de nieuwe en gewijzigde regels van een gecontroleerd bestand.
 * @param {{ stock: object, suppliers?: object, tenantId: string, user: object, results: object[] }} options De opslag, omgeving, gebruiker en de uitkomst van planNewItemImport.
 * @returns {Promise<{ created: number, updated: number, failed: { line: number, code: string, message: string }[] }>} De aantallen.
 */
async function applyNewItemImport({ stock, suppliers, tenantId, user, results }) {
  let created = 0;
  let updated = 0;
  const failed = [];
  const createdCodes = [];
  let handled = 0;
  for (const result of results) {
    if (!['nieuw', 'wijzigt'].includes(result.status)) continue;
    if (handled > 0 && handled % BATCH_SIZE === 0) await yieldToEventLoop();
    handled += 1;
    const { existing, raw, supplier } = result.plan;
    const out = existing ? stock.update(tenantId, existing.id, { costPrice: raw.costPrice }, user) : stock.create(tenantId, user, { onHand: 0, ...raw }, { resync: false });
    if (out.error) { failed.push({ line: result.line, code: result.code, message: out.error }); continue; }
    if (existing) { updated += 1; continue; }
    created += 1;
    createdCodes.push(raw.code);
    if (supplier && suppliers) {
      const linked = suppliers.setForItem(tenantId, out.item.id, [supplier]);
      if (linked.error) failed.push({ line: result.line, code: result.code, message: `Artikel is aangemaakt, maar de leverancier niet gekoppeld: ${linked.error}` });
    }
  }
  if (createdCodes.length) stock.resyncOpen(tenantId, createdCodes);
  return { created, updated, failed };
}

/**
 * Registreert de routes van de import van nieuwe artikelen: de velden met toegestane waarden (voor het sjabloon) en de controle/verwerking.
 * @param {object} app De Express-app.
 * @param {{ stock: object, itemCategories?: object, codeGroups?: object, suppliers?: object, requireRight: Function, requireJson: Function, audit: Function }} ctx De afhankelijkheden van registerStockRoutes.
 * @returns {void}
 */
function registerNewItemImportRoutes(app, ctx) {
  const { stock, itemCategories, codeGroups, suppliers, requireRight, requireJson, audit } = ctx;
  const requireStock = requireRight('voorraad');
  const perUser = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 30, keyFn: (req) => `artikelimport-nieuw:${req.user?.id || clientKey(req)}` });
  /**
   * De categorieën van de omgeving.
   * @param {string} tenantId Id van de omgeving.
   * @returns {{ categories: object[] }} De lijst.
   */
  const categoriesOf = (tenantId) => (itemCategories ? itemCategories.list(tenantId) : { categories: [] });

  app.get('/api/stock/import-new/fields', requireStock, (req, res) => {
    const tenantId = req.tenantId || req.user.tenant_id;
    res.json({
      max: MAX_ITEMS,
      fields: FIELDS.map(({ label, required, example, hint }) => ({ label, required: Boolean(required), example, hint })),
      lists: allowedValues({ stock, tenantId, categories: categoriesOf(tenantId), groups: codeGroups, suppliers }),
    });
  });

  app.post('/api/stock/import-new', requireJson, requireStock, perUser, async (req, res, next) => {
    try {
      const body = req.body || {};
      const tenantId = req.tenantId || req.user.tenant_id;
      const plan = planNewItemImport({ stock, tenantId, body, categories: categoriesOf(tenantId), groups: codeGroups, suppliers });
      if (plan.error) return res.status(400).json({ error: 'invalid_import', message: plan.error });
      const preview = { unknown: plan.unknown, counts: plan.counts, rows: plan.results.map(({ line, status, code, name, problems, warnings, changes }) => ({ line, status, code, name, problems, warnings, changes })) };
      if (body.apply !== true) return res.json(preview);
      if (plan.counts.fout && body.skipErrors !== true) return res.status(409).json({ error: 'has_errors', message: 'Het bestand bevat regels met fouten. Herstel ze, of verwerk alleen de goede regels.', ...preview });
      const done = await applyNewItemImport({ stock, suppliers, tenantId, user: req.user, results: plan.results });
      audit(req, 'voorraad_artikelen_nieuw_geimporteerd', { aangemaakt: done.created, prijs_bijgewerkt: done.updated, overgeslagen: plan.counts.fout, mislukt: done.failed.length });
      return res.json({ ...done, skipped: plan.counts.fout, unchanged: plan.counts.ongewijzigd });
    } catch (error) {
      return next(error);
    }
  });
}

module.exports = { FIELDS, MAX_ITEMS, planNewItemImport, applyNewItemImport, registerNewItemImportRoutes };
