// Verpakkingseenheden per artikel (tabel item_packagings, migratie 63): naast de basiseenheid (bijvoorbeeld 1 stuk) kan een
// artikel in een grotere eenheid worden verkocht, zoals een doos of een pallet van 144 stuks.
//
// - De voorraad blijft altijd in de basiseenheid staan; een verpakking heeft alleen een factor (aantal basiseenheden).
// - Een verpakking heeft een korte code (bijvoorbeeld PAL, in de winkelwagen CODE@PAL), een naam, een eigen prijs
//   (leeg = factor × de prijs van het artikel), een eigen zakelijke prijs en een eigen EAN voor de streepjescode.
// - `audience` bepaalt voor welke klantcategorie de verpakking zichtbaar is: iedereen, zakelijk of groothandel.
// - Een verpakking kan uit een andere verpakking bestaan (zak = 100 st, doos = 13 zakken): `parentCode` + `parentQty` bij het opslaan,
//   `parent_id` + `parent_qty` in de tabel. De factor (aantal basiseenheden) wordt dan afgeleid: factor van de onderliggende × aantal.
//   Afboeken blijft dus overal in de basiseenheid (stockQtyOf). Hoogstens drie niveaus (zak, doos, pallet); een kring wordt geweigerd.
// - Een verpakking heeft geen eigen voorraad of voorraadwaarde. Het scherm toont alleen afgeleide cijfers: voorraad = basisvoorraad ÷
//   factor (naar beneden) en kostprijs = kostprijs van het artikel × factor; `breakdownOf` splitst de voorraad uit in grote verpakkingen.
// - Een artikelgroep (met subartikelen) heeft zelf geen verpakkingen: die horen bij de subartikelen.
// - De EAN is uniek over artikelen én verpakkingen, gecontroleerd vóór het schrijven; de unieke indexen vangen alleen een
//   botsing binnen één tabel op. Een artikel en een verpakking die gelijktijdig dezelfde EAN krijgen kan dus (heel zelden)
//   allebei slagen; wie later op EAN zoekt behandelt een dubbele treffer als fout.
// @ts-check
const crypto = require('crypto');
const path = require('path');
const { transaction } = require('../database/db');
const { FRONTEND_DIR } = require('../paths');
const Barcode = require(path.join(FRONTEND_DIR, 'shared', 'barcode.js'));

const MAX_PER_ITEM = 10;
const MAX_FACTOR = 1000000;
const MAX_PRICE = 1000000;
/** Hoogstens zoveel niveaus verpakkingen boven elkaar (zak in doos in pallet). */
const MAX_LEVELS = 3;
/** Wie de verpakking ziet, van breed naar smal. */
const AUDIENCES = ['iedereen', 'zakelijk', 'groothandel'];
/** Een verpakkingscode mag net zo lang zijn als een artikelcode (40 tekens, letters, cijfers en - . / +), bijvoorbeeld ATN.PF230V13A-D12. */
const CODE_MAX_LENGTH = 40;
const CODE_PATTERN = /^[A-Z0-9][A-Z0-9._\-/+]*$/;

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
 * Leest een optionele prijs (excl. btw): leeg = null.
 * @param {*} value De invoer.
 * @returns {{ value?: (number|null), error?: boolean }} De prijs op twee decimalen, null als hij leeg is, of een fout.
 */
function priceOf(value) {
  const text = String(value ?? '').trim();
  if (text === '') return { value: null };
  const number = Number(text.replace(',', '.'));
  if (!Number.isFinite(number) || number < 0 || number > MAX_PRICE) return { error: true };
  return { value: Math.round(number * 100) / 100 };
}

/**
 * Controleert en schoont de verpakkingen van een artikel.
 * @param {*} entries De regels: [{ code, name, factor, salePrice, businessPrice, ean, audience, active }].
 * @returns {{ value?: object[], error?: string, field?: string }} De schone regels, of een fout.
 */
function sanitizePackagings(entries) {
  if (!Array.isArray(entries)) return { error: 'Geef de verpakkingen als lijst.', field: 'packagings' };
  if (entries.length > MAX_PER_ITEM) return { error: `Een artikel heeft hoogstens ${MAX_PER_ITEM} verpakkingen.`, field: 'packagings' };
  const value = [];
  const codes = new Set();
  const eans = new Set();
  for (const entry of entries) {
    const source = entry && typeof entry === 'object' ? entry : {};
    const code = cleanText(source.code, CODE_MAX_LENGTH).toUpperCase();
    if (!CODE_PATTERN.test(code)) return { error: 'Geef een code van letters, cijfers en - . / + (hoogstens 40 tekens), bijvoorbeeld PAL of ATN.PF230V13A-D12.', field: 'code' };
    if (codes.has(code)) return { error: `De code ${code} staat er twee keer in.`, field: 'code' };
    codes.add(code);
    const name = cleanText(source.name, 40);
    if (!name) return { error: 'Vul de naam van de verpakking in, bijvoorbeeld Pallet.', field: 'name' };
    const parentCode = cleanText(source.parentCode, CODE_MAX_LENGTH).toUpperCase();
    let factor = Number(source.factor);
    let parentQty = null;
    if (parentCode) {
      parentQty = Number(source.parentQty);
      if (!Number.isInteger(parentQty) || parentQty < 2 || parentQty > MAX_FACTOR) return { error: 'Het aantal van de onderliggende verpakking is een heel getal van 2 of meer.', field: 'parentQty' };
      factor = 0;
    } else if (!Number.isInteger(factor) || factor < 2 || factor > MAX_FACTOR) return { error: 'Het aantal per verpakking is een heel getal van 2 of meer.', field: 'factor' };
    const salePrice = priceOf(source.salePrice);
    const businessPrice = priceOf(source.businessPrice);
    if (salePrice.error || businessPrice.error) return { error: 'Geef een prijs van 0 of meer, of laat hem leeg.', field: 'salePrice' };
    let ean = null;
    if (source.ean !== undefined && source.ean !== null && String(source.ean).trim() !== '') {
      ean = Barcode.cleanEan(source.ean);
      if (!ean) return { error: 'Dit is geen geldige EAN (controlecijfer klopt niet).', field: 'ean' };
      if (eans.has(ean)) return { error: 'Dezelfde EAN staat bij twee verpakkingen.', field: 'ean' };
      eans.add(ean);
    }
    const audience = AUDIENCES.includes(source.audience) ? source.audience : 'iedereen';
    value.push({ code, name, factor, parentCode: parentCode || null, parentQty, level: 1, salePrice: salePrice.value, businessPrice: businessPrice.value, ean, audience, active: source.active === undefined ? true : Boolean(source.active) });
  }
  const resolved = resolveNesting(value);
  if (resolved.error) return resolved;
  return { value };
}

/**
 * Rekent bij verpakkingen die uit een andere verpakking bestaan de factor uit (factor van de onderliggende × aantal) en het niveau
 * (1 = bestaat uit basiseenheden). Weigert een onbekende onderliggende verpakking, een kring en te veel niveaus. Past de regels aan.
 * @param {{ code: string, factor: number, parentCode: (string|null), parentQty: (number|null), level: number }[]} entries De schone regels.
 * @returns {{ error?: string, field?: string }} Een fout, of een leeg object als alles klopt.
 */
function resolveNesting(entries) {
  const byCode = new Map(entries.map((entry) => [entry.code, entry]));
  /** @type {Map<string, boolean>} Codes die klaar zijn (true) of nog bezig (false, dan is het een kring). */
  const state = new Map();
  /**
   * Bepaalt factor en niveau van één regel, eerst die van de onderliggende verpakking.
   * @param {object} entry De regel.
   * @returns {{ error?: string, field?: string }} Een fout of een leeg object.
   */
  const settle = (entry) => {
    if (state.get(entry.code) === true) return {};
    if (state.get(entry.code) === false) return { error: `De verpakkingen ${entry.code} en de verpakking waaruit ze bestaan verwijzen naar elkaar; een verpakking kan niet uit zichzelf bestaan.`, field: 'parentCode' };
    state.set(entry.code, false);
    if (entry.parentCode) {
      const parent = byCode.get(entry.parentCode);
      if (!parent) return { error: `${entry.code} bestaat uit ${entry.parentCode}, maar die verpakking staat er niet bij.`, field: 'parentCode' };
      const inner = settle(parent);
      if (inner.error) return inner;
      entry.level = parent.level + 1;
      entry.factor = parent.factor * Number(entry.parentQty);
      if (entry.level > MAX_LEVELS) return { error: `Verpakkingen mogen hoogstens ${MAX_LEVELS} niveaus diep (bijvoorbeeld zak, doos, pallet).`, field: 'parentCode' };
      if (entry.factor > MAX_FACTOR) return { error: `${entry.code} komt op meer dan ${MAX_FACTOR} basiseenheden; dat is te veel.`, field: 'parentQty' };
    }
    state.set(entry.code, true);
    return {};
  };
  for (const entry of entries) {
    const outcome = settle(entry);
    if (outcome.error) return outcome;
  }
  return {};
}

/**
 * Splitst een voorraad uit in de grootste verpakkingen en een rest, bijvoorbeeld 12 dozen + 4 zakken + 3 stuks.
 * @param {number} onHand Voorraad in de basiseenheid.
 * @param {{ code: string, name: string, factor: number }[]} packagings De verpakkingen van het artikel.
 * @returns {{ parts: { code: string, name: string, count: number }[], rest: number }} Per verpakking het aantal (alleen > 0, grootste eerst) en de rest in de basiseenheid.
 */
function breakdownOf(onHand, packagings) {
  let remaining = Math.max(0, Math.round(Number(onHand) * 1000) / 1000);
  const parts = [];
  for (const packaging of [...packagings].sort((left, right) => right.factor - left.factor)) {
    const count = Math.floor(remaining / packaging.factor);
    if (count > 0) parts.push({ code: packaging.code, name: packaging.name, count });
    remaining = Math.round((remaining - count * packaging.factor) * 1000) / 1000;
  }
  return { parts, rest: remaining };
}

/**
 * Zet een rij uit item_packagings om naar het formaat van de API.
 * @param {object} row De rij.
 * @returns {object} De verpakking.
 */
const packagingOf = (row) => ({
  id: row.id, itemId: row.item_id, code: row.code, name: row.name, factor: Number(row.factor), parentId: row.parent_id || null, parentQty: row.parent_qty == null ? null : Number(row.parent_qty),
  salePrice: row.sale_price == null ? null : Number(row.sale_price), businessPrice: row.business_price == null ? null : Number(row.business_price),
  ean: row.ean || null, audience: row.audience, active: Boolean(Number(row.active)),
});

/**
 * Of een klant van deze categorie de verpakking mag zien.
 * @param {string} audience Doelgroep van de verpakking (iedereen, zakelijk of groothandel).
 * @param {{ group?: string, wholesale?: boolean }} customer De klant: groep ('' of 'zakelijk') en of hij groothandelsklant is.
 * @returns {boolean} true als de verpakking zichtbaar is.
 */
function visibleFor(audience, customer = {}) {
  if (audience === 'iedereen') return true;
  if (audience === 'zakelijk') return customer.group === 'zakelijk';
  return customer.group === 'zakelijk' && Boolean(customer.wholesale);
}

/**
 * Maakt de opslag voor verpakkingseenheden.
 * @param {object} db De database.
 * @returns {object} forItem, overviewOf, setForItem, byItemIds.
 */
function createPackagingStore(db) {
  /**
   * Maakt een query klaar.
   * @param {string} sql De query.
   * @returns {object} De voorbereide query.
   */
  const prepare = (sql) => db.prepare(sql);
  const COLUMNS = 'id, item_id, code, name, factor, parent_id, parent_qty, sale_price, business_price, ean, audience, active';

  /**
   * De verpakkingen van één artikel (kleinste eerst).
   * @param {string} tenantId Id van de omgeving.
   * @param {string} itemId Id van het artikel.
   * @returns {object[]|null} De verpakkingen, of null als het artikel niet bestaat.
   */
  function forItem(tenantId, itemId) {
    const overview = overviewOf(tenantId, itemId);
    return overview ? overview.items : null;
  }

  /**
   * De verpakkingen van één artikel met alleen af te leiden cijfers: per verpakking de voorraad (basisvoorraad ÷ factor, naar beneden), de
   * kostprijs (kostprijs van het artikel × factor) en de onderliggende verpakking (`parentCode`); daarbij de voorraad van het artikel zelf
   * en de uitsplitsing daarvan. Er is geen eigen voorraad of waarde van een verpakking: dit wordt nergens bewaard.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} itemId Id van het artikel.
   * @returns {{ items: object[], onHand: number, unit: string, breakdown: { parts: object[], rest: number } }|null} Het overzicht, of null als het artikel niet bestaat.
   */
  function overviewOf(tenantId, itemId) {
    const item = prepare('SELECT id, unit, on_hand, cost_price FROM stock_items WHERE tenant_id = ? AND id = ?').get(tenantId, String(itemId || ''));
    if (!item) return null;
    const rows = prepare(`SELECT ${COLUMNS} FROM item_packagings WHERE tenant_id = ? AND item_id = ? ORDER BY factor, code`).all(tenantId, item.id);
    const codeOf = new Map(rows.map((row) => [row.id, row.code]));
    const onHand = Number(item.on_hand) || 0;
    const items = rows.map((row) => ({
      ...packagingOf(row), parentCode: row.parent_id ? codeOf.get(row.parent_id) || null : null,
      stock: Math.max(0, Math.floor(Math.round(onHand * 1000) / 1000 / Number(row.factor))),
      costPrice: item.cost_price == null ? null : Math.round(Number(item.cost_price) * Number(row.factor) * 100) / 100,
    }));
    return { items, onHand, unit: String(item.unit || ''), breakdown: breakdownOf(onHand, items.filter((entry) => entry.active)) };
  }

  /**
   * Vervangt de verpakkingen van een artikel door de opgegeven lijst.
   * @param {string} tenantId Id van de omgeving.
   * @param {string} itemId Id van het artikel.
   * @param {*} entries De regels (zie sanitizePackagings).
   * @returns {{ packagings?: object[], error?: string, field?: string, status?: number }} De nieuwe lijst, of een fout.
   */
  function setForItem(tenantId, itemId, entries) {
    const checked = sanitizePackagings(entries);
    if (checked.error) return checked;
    try {
      return transaction(db, () => {
        const item = prepare('SELECT id, is_group, archived FROM stock_items WHERE tenant_id = ? AND id = ?').get(tenantId, String(itemId || ''));
        if (!item) return { error: 'not_found', status: 404 };
        if (Number(item.archived)) return { error: 'Dit artikel is gearchiveerd; zet het eerst terug om de verpakkingen te wijzigen.', field: 'packagings', status: 409 };
        if (Number(item.is_group) && checked.value.length) return { error: 'Een artikelgroep heeft geen eigen verpakkingen; stel die in bij de subartikelen.', field: 'packagings', status: 409 };
        // Valideer alles vóór de eerste schrijfactie: een fout die als waarde terugkomt wordt door transaction() niet teruggedraaid.
        for (const entry of checked.value.filter((candidate) => candidate.ean)) {
          const stockOwner = prepare('SELECT code FROM stock_items WHERE tenant_id = ? AND ean = ?').get(tenantId, entry.ean);
          if (stockOwner) return { error: `Deze EAN hoort al bij artikel ${stockOwner.code}.`, field: 'ean', status: 409 };
          const packagingOwner = prepare('SELECT i.code AS code FROM item_packagings p JOIN stock_items i ON i.tenant_id = p.tenant_id AND i.id = p.item_id WHERE p.tenant_id = ? AND p.ean = ? AND p.item_id <> ?')
            .get(tenantId, entry.ean, item.id);
          if (packagingOwner) return { error: `Deze EAN hoort al bij een verpakking van artikel ${packagingOwner.code}.`, field: 'ean', status: 409 };
        }
        prepare('DELETE FROM item_packagings WHERE tenant_id = ? AND item_id = ?').run(tenantId, item.id);
        const timestamp = currentTimestamp();
        const idOf = new Map(checked.value.map((entry) => [entry.code, crypto.randomUUID()]));
        // Onderliggende verpakkingen eerst, zodat parent_id altijd naar een bestaande rij wijst.
        for (const entry of [...checked.value].sort((left, right) => left.level - right.level)) {
          prepare(`INSERT INTO item_packagings (id, tenant_id, item_id, code, name, factor, parent_id, parent_qty, sale_price, business_price, ean, audience, active, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`)
            .run(idOf.get(entry.code), tenantId, item.id, entry.code, entry.name, entry.factor, entry.parentCode ? idOf.get(entry.parentCode) : null, entry.parentQty, entry.salePrice, entry.businessPrice, entry.ean, entry.audience, entry.active ? 1 : 0, timestamp);
        }
        return { packagings: forItem(tenantId, item.id), overview: overviewOf(tenantId, item.id) };
      });
    } catch (error) {
      // Twee gelijktijdige aanvragen met dezelfde EAN: de unieke index vangt de tweede op.
      if (/item_packagings_ean|item_packagings\.ean/.test(String(error && error.message))) return { error: 'Deze EAN hoort al bij een andere verpakking.', field: 'ean', status: 409 };
      throw error;
    }
  }

  /**
   * Zoekt actieve verpakkingen op artikel-id (voor de winkelwagen: één query voor alle regels).
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} itemIds De artikel-id's.
   * @returns {Map<string, object[]>} Artikel-id naar zijn actieve verpakkingen.
   */
  function byItemIds(tenantId, itemIds) {
    const ids = [...new Set(itemIds)];
    const map = new Map();
    if (!ids.length) return map;
    const rows = prepare(`SELECT ${COLUMNS} FROM item_packagings WHERE tenant_id = ? AND active = 1 AND item_id IN (${ids.map(() => '?').join(', ')}) ORDER BY factor, code`).all(tenantId, ...ids);
    for (const row of rows) {
      if (!map.has(row.item_id)) map.set(row.item_id, []);
      map.get(row.item_id).push(packagingOf(row));
    }
    return map;
  }

  return { forItem, overviewOf, setForItem, byItemIds };
}

/**
 * Hangt de routes voor verpakkingseenheden aan de app (recht voorraad).
 * @param {object} app De Express-app.
 * @param {{ packagings: object, requireRight: Function, requireJson: Function, audit: Function }} ctx De opslag en hulpfuncties van de server.
 * @returns {void}
 */
function registerPackagingRoutes(app, ctx) {
  const { packagings, requireRight, requireJson, audit } = ctx;
  const requireStock = requireRight('voorraad');
  /**
   * De actieve omgeving van het verzoek.
   * @param {object} req Het verzoek.
   * @returns {string} Id van de omgeving.
   */
  const tenantOf = (req) => req.tenantId || req.user.tenant_id;

  app.get('/api/stock/items/:id/packagings', requireStock, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const overview = packagings.overviewOf(tenantOf(req), req.params.id);
    if (!overview) return res.status(404).json({ error: 'not_found', message: 'Artikel niet gevonden.' });
    res.json(overview);
  });

  app.put('/api/stock/items/:id/packagings', requireJson, requireStock, (req, res) => {
    const out = packagings.setForItem(tenantOf(req), req.params.id, req.body && req.body.packagings);
    if (out.error) {
      if (out.status === 404) return res.status(404).json({ error: 'not_found', message: 'Artikel niet gevonden.' });
      return res.status(out.status || 400).json({ error: out.status === 409 ? 'conflict' : 'invalid', message: out.error, field: out.field });
    }
    audit(req, 'artikel_verpakkingen_gewijzigd', { itemId: req.params.id, count: out.packagings.length });
    res.json(out.overview);
  });
}

module.exports = { createPackagingStore, registerPackagingRoutes, sanitizePackagings, breakdownOf, visibleFor, AUDIENCES, MAX_LEVELS };
