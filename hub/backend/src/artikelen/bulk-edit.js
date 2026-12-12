// @ts-check
// Bulk bewerken van artikelen (Artikelen > Alle artikelen > Bulk bewerken): per veld een keuze "Geen verandering", "Wijzig naar",
// "Verhoog met" of "Verlaag met" (€ of %), eerst een voorbeeld met oud en nieuw per artikel, dan doorvoeren. Alleen wat de
// gebruiker kiest verandert. Alles loopt via de bestaande opslag (`stock.update`, `addCostPrice`, prijslijstregels), dus de
// prijsfactor, de prijshistorie en het auditlog van de prijzen werken zoals bij een wijziging per artikel.
// Een inkoopprijs met een ingangsdatum in de toekomst wordt klaargezet bij de voorkeursleverancier (supplier_price_changes) en
// gaat op die dag in via het uurlijkse onderhoud; de verkoopprijs van artikelen op factor volgt dan vanzelf.
const PriceFactor = require('./price-factor');
const ItemPromo = require('./item-promo');
const StockDisplay = require('../webshop/stock-display');
const { commitLine } = require('./supplier-price-list');

/** Hoeveel artikelen in één keer bewerkt mogen worden. */
const MAX_ITEMS = 5000;
/** Hoeveel regels het voorbeeld toont (de aantallen gelden voor alle artikelen). */
const PREVIEW_ROWS = 500;
/** Na zoveel artikelen krijgen andere verzoeken ruimte. */
const BATCH_SIZE = 50;
/** De wijzen waarop een prijs of factor kan veranderen. */
const MODES = ['set', 'raise', 'lower'];

/**
 * Rondt af op een aantal decimalen.
 * @param {number} value Het getal.
 * @param {number} digits Het aantal decimalen.
 * @returns {number} Het afgeronde getal.
 */
const roundTo = (value, digits) => { const scale = 10 ** digits; return Math.round((value + Number.EPSILON) * scale) / scale; };

/**
 * Geeft andere verzoeken ruimte tussen twee porties.
 * @returns {Promise<void>}
 */
const yieldToEventLoop = () => new Promise((resolve) => { setImmediate(resolve); });

/**
 * Saneert de keuze voor één getalveld (prijs, inkoopprijs of factor).
 * @param {*} raw De invoer: { mode: ''|'set'|'raise'|'lower', unit: 'amount'|'pct', value, effectiveOn? }.
 * @param {{ label: string, field: string, allowDate?: boolean }} options Naam voor de melding, veldnaam en of een ingangsdatum mag (alleen verhogen met %).
 * @returns {{ spec?: ?{ mode: string, unit: string, value: number, effectiveOn: ?string }, error?: string, field?: string }} De keuze (null = geen verandering) of een melding.
 */
function sanitizeAdjust(raw, { label, field, allowDate = false }) {
  if (!raw || typeof raw !== 'object' || !raw.mode) return { spec: null };
  if (!MODES.includes(raw.mode)) return { error: `${label}: kies een geldige wijze.`, field };
  const unit = raw.mode === 'set' ? 'amount' : raw.unit;
  if (unit !== 'amount' && unit !== 'pct') return { error: `${label}: kies een bedrag of een percentage.`, field };
  const value = Number(raw.value);
  if (raw.value === '' || raw.value == null || !Number.isFinite(value) || value <= 0 || value > 1000000) return { error: `${label}: vul een getal groter dan 0 in.`, field };
  if (unit === 'pct' && raw.mode === 'lower' && value >= 100) return { error: `${label}: verlagen kan met minder dan 100%.`, field };
  let effectiveOn = null;
  if (raw.effectiveOn) {
    if (!allowDate || raw.mode !== 'raise' || unit !== 'pct') return { error: `${label}: een ingangsdatum kan alleen bij verhogen met een percentage.`, field };
    if (!ItemPromo.isDate(String(raw.effectiveOn))) return { error: `${label}: ongeldige ingangsdatum.`, field };
    effectiveOn = String(raw.effectiveOn) > ItemPromo.todayOf() ? String(raw.effectiveOn) : null;
  }
  return { spec: { mode: raw.mode, unit, value, effectiveOn } };
}

/**
 * Past een keuze toe op een huidige waarde.
 * @param {number} base De huidige waarde.
 * @param {{ mode: string, unit: string, value: number }} spec De keuze.
 * @param {number} digits Het aantal decimalen van het resultaat.
 * @returns {number} De nieuwe waarde.
 */
function adjusted(base, spec, digits) {
  if (spec.mode === 'set') return roundTo(spec.value, digits);
  const sign = spec.mode === 'raise' ? 1 : -1;
  return roundTo(spec.unit === 'pct' ? base * (1 + (sign * spec.value) / 100) : base + sign * spec.value, digits);
}

/**
 * Saneert de hele invoer van het scherm. Een veld dat op "Geen verandering" staat of ontbreekt telt niet mee.
 * @param {*} raw De wijzigingen uit de browser.
 * @returns {{ changes?: object, error?: string, field?: string }} De gesaneerde wijzigingen of een melding.
 */
function sanitizeChanges(raw) {
  const input = raw && typeof raw === 'object' ? raw : {};
  const changes = {};
  for (const { key, label, allowDate } of [{ key: 'salePrice', label: 'Verkoopprijs', allowDate: false }, { key: 'costPrice', label: 'Inkoopprijs', allowDate: true }, { key: 'factor', label: 'Factor', allowDate: false }]) {
    const out = sanitizeAdjust(input[key], { label, field: key, allowDate });
    if (out.error) return out;
    if (out.spec) changes[key] = out.spec;
  }
  if (changes.salePrice && changes.factor) return { error: 'Kies óf een verkoopprijs óf een factor: de verkoopprijs wordt dan uit de factor berekend.', field: 'factor' };
  const promo = input.promo;
  if (promo && typeof promo === 'object' && promo.clear) changes.promo = { clear: true };
  else if (promo && typeof promo === 'object' && promo.pct !== undefined && promo.pct !== '' && promo.pct !== null) {
    const cleaned = ItemPromo.sanitizePromo({ direction: 'omlaag', kind: 'pct', value: promo.pct, from: promo.from || null, until: promo.until || null });
    if (cleaned.error) return { error: `Aanbieding: ${cleaned.error}`, field: 'promo' };
    changes.promo = { pct: Math.abs(/** @type {{ value: number }} */ (cleaned.promo).value), from: promo.from || null, until: promo.until || null };
  }
  if (typeof input.unit === 'string' && input.unit.trim()) changes.unit = input.unit.trim().slice(0, 12);
  if (typeof input.brand === 'string' && input.brand.trim()) changes.brand = input.brand.trim().slice(0, 80);
  if (typeof input.categoryId === 'string' && input.categoryId.trim()) changes.categoryId = input.categoryId.trim().slice(0, 64);
  if (input.stockDisplay) {
    const display = StockDisplay.sanitize(input.stockDisplay, input.stockDisplayDays);
    if (display.error) return { error: display.error, field: display.field || 'stockDisplay' };
    changes.stockDisplay = display.status;
    changes.stockDisplayDays = display.days;
  }
  if (input.archive === true) changes.archive = true;
  return { changes };
}

/**
 * Maakt de opslag voor bulk bewerken.
 * @param {object} db De database (voor de koppelingen artikel-leverancier).
 * @param {{ stock: object, suppliers: object, priceFactors: object }} stores De voorraad, de leveranciers en de prijsfactor.
 * @returns {{ plan: Function, apply: Function, supplierLinks: Function }} plan (voorbeeld), apply (doorvoeren) en supplierLinks (filter op leverancier).
 */
function createBulkEdit(db, { stock, suppliers, priceFactors }) {
  /**
   * Welk artikel bij welke leveranciers hoort, voor het filter op leverancier.
   * @param {string} tenantId Id van de omgeving.
   * @returns {{ itemId: string, supplierId: string }[]} De koppelingen.
   */
  function supplierLinks(tenantId) {
    return db.prepare('SELECT item_id, supplier_id FROM item_suppliers WHERE tenant_id = ?').all(tenantId).map((row) => ({ itemId: row.item_id, supplierId: row.supplier_id }));
  }

  /**
   * Maakt per geselecteerd artikel een plan: wat verandert er, wat wordt overgeslagen en met welke reden. Schrijft niets.
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} ids De geselecteerde artikelen.
   * @param {object} changes De gesaneerde wijzigingen (sanitizeChanges).
   * @returns {Promise<object>} { items (de plannen), unknown (aantal onbekende id's), rounding, factors }.
   */
  async function buildPlans(tenantId, ids, changes) {
    const wanted = new Set(ids);
    const rows = (await stock.listAsync(tenantId, { archived: true })).filter((item) => wanted.has(item.id));
    const { factors, rounding } = priceFactors.factorsOf(tenantId);
    const preferred = suppliers.preferredByItem(tenantId);
    const items = [];
    for (const item of rows) {
      const plan = { item, patch: {}, cost: null, archive: false, notes: [], before: {}, after: {} };
      const priced = !item.isGroup;
      const effective = factors.get(item.id) || null;
      const ownFactor = item.priceMode === 'factor' ? (item.priceFactor ?? null) : null;
      const currentFactor = priced ? (item.priceFactor ?? (effective ? effective.factor : null)) : null;
      plan.before = { salePrice: priced ? item.salePrice ?? null : null, costPrice: priced ? item.costPrice ?? null : null, factor: item.priceMode === 'factor' ? (ownFactor ?? (effective ? effective.factor : null)) : null, priceMode: item.priceMode };
      plan.after = { ...plan.before };
      let costAfter = plan.before.costPrice;
      let factorAfter = plan.before.factor;
      let modeAfter = item.priceMode;
      /**
       * Onthoudt waarom een veld bij dit artikel niet verandert.
       * @param {string} reason De reden.
       * @returns {number} Het aantal opmerkingen.
       */
      const skip = (reason) => plan.notes.push(reason);

      if (changes.costPrice) {
        if (!priced) skip('Inkoopprijs: een artikelgroep heeft geen eigen prijs, kies de subartikelen.');
        else if (changes.costPrice.mode !== 'set' && (item.costPrice == null || !(item.costPrice > 0))) skip('Inkoopprijs: geen huidige inkoopprijs om over te rekenen.');
        else {
          const base = item.costPrice ?? 0;
          const next = adjusted(base, changes.costPrice, 4);
          if (!(next > 0)) skip('Inkoopprijs: de nieuwe prijs zou niet boven 0 liggen.');
          else if (Math.abs(next - base) < 0.00005) skip('Inkoopprijs: blijft gelijk.');
          else {
            const link = (suppliers.forItem(tenantId, item.id) || []).find((entry) => entry.preferred && !entry.supplierArchived) || null;
            if (changes.costPrice.effectiveOn && !link) skip('Inkoopprijs: met een ingangsdatum in de toekomst is een voorkeursleverancier nodig; dit artikel heeft er geen.');
            else {
              plan.cost = { from: base, to: next, effectiveOn: changes.costPrice.effectiveOn || null, link };
              if (!changes.costPrice.effectiveOn) costAfter = next;
            }
          }
        }
      }

      if (changes.salePrice) {
        if (!priced) skip('Verkoopprijs: een artikelgroep heeft geen eigen prijs, kies de subartikelen.');
        else if (changes.salePrice.mode !== 'set' && item.salePrice == null) skip('Verkoopprijs: geen huidige verkoopprijs om over te rekenen.');
        else {
          const next = adjusted(item.salePrice ?? 0, changes.salePrice, 2);
          if (!(next > 0)) skip('Verkoopprijs: de nieuwe prijs zou niet boven 0 liggen.');
          else {
            if (next !== item.salePrice || item.priceMode !== 'vast') plan.patch.salePrice = next;
            if (item.priceMode !== 'vast') plan.patch.priceMode = 'vast';
            plan.after.salePrice = next;
            modeAfter = 'vast';
            factorAfter = null;
          }
        }
      }

      if (changes.factor) {
        if (!priced) skip('Factor: een artikelgroep heeft geen eigen factor, kies de subartikelen.');
        else if (changes.factor.mode !== 'set' && currentFactor == null) skip('Factor: er is geen factor om over te rekenen.');
        else {
          const next = PriceFactor.cleanFactor(adjusted(currentFactor ?? 0, changes.factor, 4));
          if (next === null) skip(`Factor: moet tussen ${PriceFactor.MIN_FACTOR} en ${PriceFactor.MAX_FACTOR} liggen.`);
          else {
            plan.patch.priceMode = 'factor';
            plan.patch.priceFactor = next;
            modeAfter = 'factor';
            factorAfter = next;
          }
        }
      }

      // De verkoopprijs na afloop voor artikelen op factor (zonder inkoopprijs blijft de huidige staan).
      if (priced && modeAfter === 'factor' && (plan.patch.priceFactor !== undefined || plan.cost)) {
        const factorFor = plan.patch.priceFactor ?? (ownFactor ?? (effective ? effective.factor : null));
        const futureCost = plan.cost && plan.cost.effectiveOn ? plan.cost.to : costAfter;
        const price = factorFor == null ? null : PriceFactor.priceFrom(futureCost, factorFor, rounding);
        if (price !== null) plan.after.salePrice = price;
        plan.after.factor = factorFor ?? factorAfter;
        if (plan.cost && plan.cost.effectiveOn) plan.after.costPrice = plan.cost.to;
      }
      if (plan.cost) plan.after.costPrice = plan.cost.to;

      if (changes.promo) {
        if (!priced) skip('Aanbieding: een artikelgroep heeft geen eigen prijs, kies de subartikelen.');
        else if (changes.promo.clear) plan.patch.promo = null;
        else plan.patch.promo = { direction: 'omlaag', kind: 'pct', value: changes.promo.pct, from: changes.promo.from, until: changes.promo.until };
      }
      if (changes.unit) {
        if (item.groupId) skip('Eenheid: een subartikel volgt de artikelgroep.');
        else if (item.unit !== changes.unit) plan.patch.unit = changes.unit;
      }
      if (changes.brand) {
        if (item.isGroup) skip('Merk: kies de subartikelen.');
        else plan.patch.brand = changes.brand;
      }
      if (changes.categoryId) {
        if (item.groupId) skip('Categorie: een subartikel volgt de artikelgroep.');
        else if (item.categoryId !== changes.categoryId) plan.patch.categoryId = changes.categoryId;
      }
      if (changes.stockDisplay !== undefined) {
        if (item.isGroup) skip('Voorraadstatus: kies de subartikelen.');
        else { plan.patch.stockDisplay = changes.stockDisplay; plan.patch.stockDisplayDays = changes.stockDisplayDays; }
      }
      if (changes.archive) {
        if (item.isGroup) skip('Archiveren: een artikelgroep volgt zijn subartikelen.');
        else if (!item.archived) plan.archive = true;
      }
      plan.changed = Object.keys(plan.patch).length > 0 || Boolean(plan.cost) || plan.archive;
      plan.preferred = preferred.get(item.id) || null;
      items.push(plan);
    }
    return { items, unknown: ids.length - rows.length, rounding, factors };
  }

  /**
   * Een regel van het voorbeeld: oud en nieuw per artikel.
   * @param {object} plan Het plan van één artikel.
   * @returns {object} code, naam, prijzen, factor en opmerkingen.
   */
  function previewRow(plan) {
    const { item, before, after } = plan;
    /**
     * Verschillen twee waarden (leeg telt als gelijk aan leeg)?
     * @param {*} left De ene waarde.
     * @param {*} right De andere waarde.
     * @returns {boolean} true als ze verschillen.
     */
    const differs = (left, right) => (left ?? null) !== (right ?? null);
    return {
      id: item.id, code: item.code, name: item.name, archive: plan.archive, notes: plan.notes,
      salePrice: { from: before.salePrice, to: after.salePrice, changed: differs(before.salePrice, after.salePrice) },
      costPrice: { from: before.costPrice, to: after.costPrice, changed: differs(before.costPrice, after.costPrice), on: plan.cost ? plan.cost.effectiveOn : null },
      factor: { from: before.factor, to: after.factor, changed: differs(before.factor, after.factor) },
      other: Object.keys(plan.patch).filter((key) => !['salePrice', 'priceMode', 'priceFactor'].includes(key)),
    };
  }

  /**
   * Artikelen op factor waarvan de factor afwijkt van de meest voorkomende factor in de selectie.
   * @param {object[]} plans De plannen.
   * @returns {{ common: ?number, items: { code: string, name: string, factor: number }[] }} De meest voorkomende factor en de afwijkers.
   */
  function deviatingFactors(plans) {
    const counts = new Map();
    const withFactor = plans.filter((plan) => !plan.item.isGroup && plan.item.priceMode === 'factor' && plan.before.factor != null);
    for (const plan of withFactor) counts.set(plan.before.factor, (counts.get(plan.before.factor) || 0) + 1);
    let common = null;
    let best = 0;
    for (const [factor, count] of counts) if (count > best || (count === best && common !== null && factor < common)) { common = factor; best = count; }
    return { common, items: withFactor.filter((plan) => plan.before.factor !== common).map((plan) => ({ code: plan.item.code, name: plan.item.name, factor: plan.before.factor })) };
  }

  /**
   * Het voorbeeld: hoeveel artikelen veranderen, oud en nieuw per artikel en de waarschuwing voor afwijkende factoren.
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} ids De geselecteerde artikelen.
   * @param {object} changes De gesaneerde wijzigingen.
   * @returns {Promise<object>} count (artikelen die veranderen), selected, unchanged, scheduled, rows, rowsTruncated, deviating en unknown.
   */
  async function plan(tenantId, ids, changes) {
    const built = await buildPlans(tenantId, ids, changes);
    const changed = built.items.filter((entry) => entry.changed);
    const scheduled = changed.filter((entry) => entry.cost && entry.cost.effectiveOn).length;
    const skippedWithNotes = built.items.filter((entry) => !entry.changed && entry.notes.length);
    const rows = [...changed, ...skippedWithNotes].slice(0, PREVIEW_ROWS).map(previewRow);
    const deviating = changes.factor || changes.salePrice ? deviatingFactors(built.items) : { common: null, items: [] };
    return {
      count: changed.length, selected: built.items.length, unchanged: built.items.length - changed.length, scheduled,
      rows, rowsTruncated: changed.length + skippedWithNotes.length > PREVIEW_ROWS, unknown: built.unknown,
      deviating: { common: deviating.common, count: deviating.items.length, items: deviating.items.slice(0, 100) },
    };
  }

  /**
   * Voert de wijzigingen door. Het plan wordt hier opnieuw gemaakt (nooit uit de browser overgenomen); een artikel dat niet lukt
   * blijft ongewijzigd en komt in `failed`, de rest gaat door.
   * @param {string} tenantId Id van de omgeving.
   * @param {object|null} user Wie het doet.
   * @param {string[]} ids De geselecteerde artikelen.
   * @param {object} changes De gesaneerde wijzigingen.
   * @param {number} expectedCount Het aantal dat het voorbeeld toonde; een ander aantal betekent dat er intussen iets veranderde.
   * @returns {Promise<{ error?: string, status?: number, applied?: number, scheduled?: number, archivedGroups?: number, failed?: { code: string, message: string }[], itemIds?: string[] }>} De uitkomst.
   */
  async function apply(tenantId, user, ids, changes, expectedCount) {
    const built = await buildPlans(tenantId, ids, changes);
    const todo = built.items.filter((entry) => entry.changed);
    if (todo.length !== expectedCount) return { error: `Het voorbeeld liet ${expectedCount} artikelen zien, maar nu zijn dat er ${todo.length}. Bekijk het voorbeeld opnieuw.`, status: 409 };
    const listBySupplier = new Map();
    const failed = [];
    const itemIds = [];
    const touchedGroups = new Set();
    let applied = 0;
    let scheduled = 0;
    let handled = 0;
    for (const entry of todo) {
      if (handled > 0 && handled % BATCH_SIZE === 0) await yieldToEventLoop();
      handled += 1;
      const { item } = entry;
      try {
        if (Object.keys(entry.patch).length) {
          const out = stock.update(tenantId, item.id, entry.patch, user);
          if (out.error) throw new Error(out.error);
        }
        // De inkoopprijs als laatste: een mislukte wijziging hierboven laat de prijs ongemoeid, zodat een nieuwe poging nooit twee keer verhoogt.
        try {
          if (entry.cost) {
            const link = entry.cost.link;
            const ratio = entry.cost.from > 0 ? entry.cost.to / entry.cost.from : 1;
            if (link && entry.cost.effectiveOn) {
              if (!listBySupplier.has(link.supplierId)) listBySupplier.set(link.supplierId, suppliers.recordList(tenantId, { supplierId: link.supplierId, effectiveOn: entry.cost.effectiveOn, fileName: 'Bulk bewerken', changed: 0, added: 0, archived: 0, skipped: 0, createdBy: user ? user.display_name || user.displayName || '' : '' }));
              suppliers.planChange(tenantId, { supplierId: link.supplierId, itemId: item.id, listId: listBySupplier.get(link.supplierId), effectiveOn: entry.cost.effectiveOn, supplierSku: link.supplierSku || '', grossPrice: link.grossPrice == null ? null : roundTo(link.grossPrice * ratio, 4), discountPct: link.discountPct ?? null, costPrice: entry.cost.to });
              scheduled += 1;
            } else if (link) {
              const supplier = suppliers.get(tenantId, link.supplierId);
              commitLine({ stock, suppliers, tenantId, supplier, user, item, entries: suppliers.forItem(tenantId, item.id) || [], line: { sku: link.supplierSku, price: entry.cost.to, grossPrice: link.grossPrice == null ? null : roundTo(link.grossPrice * ratio, 4), discountPct: link.discountPct ?? null, orderQty: null, leadDays: null } });
            } else {
              const out = stock.addCostPrice(tenantId, user, item.id, { price: entry.cost.to, note: 'Bulk bewerken' });
              if (out.error) throw new Error(out.error);
            }
          }
        } catch (error) {
          throw new Error(`De overige wijzigingen zijn doorgevoerd, maar de inkoopprijs niet: ${error instanceof Error ? error.message : String(error)}`);
        }
        if (entry.archive) {
          const out = stock.update(tenantId, item.id, { archived: true }, user);
          if (out.error) throw new Error(out.error);
          if (item.groupId) touchedGroups.add(item.groupId);
        }
        applied += 1;
        itemIds.push(item.id);
      } catch (error) {
        failed.push({ code: item.code, message: error instanceof Error ? error.message : String(error) });
      }
    }
    for (const [supplierId, listId] of listBySupplier) {
      const count = todo.filter((entry) => entry.cost && entry.cost.link && entry.cost.link.supplierId === supplierId && entry.cost.effectiveOn).length;
      suppliers.finishList(tenantId, listId, { changed: count, added: 0, archived: 0, skipped: 0 });
    }
    // Een artikelgroep zonder actieve subartikelen gaat mee naar het archief.
    let archivedGroups = 0;
    if (touchedGroups.size) {
      const all = await stock.listAsync(tenantId, { archived: true });
      for (const groupId of touchedGroups) {
        const group = all.find((candidate) => candidate.id === groupId);
        if (!group || group.archived) continue;
        if (all.filter((candidate) => candidate.groupId === groupId).every((candidate) => candidate.archived)) {
          const out = stock.update(tenantId, groupId, { archived: true }, user);
          if (!out.error) archivedGroups += 1;
        }
      }
    }
    return { applied, scheduled, archivedGroups, failed, itemIds };
  }

  return { plan, apply, supplierLinks };
}

/**
 * Hangt de routes aan de app (recht 'voorraad').
 * @param {object} app De Express-app.
 * @param {{ bulkEdit: ReturnType<typeof createBulkEdit>, requireRight: Function, requireJson: Function, audit: Function, limiter: import("express").RequestHandler }} ctx De opslag en hulpfuncties.
 * @returns {void}
 */
function registerBulkEditRoutes(app, { bulkEdit, requireRight, requireJson, audit, limiter }) {
  const requireStock = requireRight('voorraad');
  /**
   * De actieve omgeving van het verzoek.
   * @param {object} req Het verzoek.
   * @returns {string} Id van de omgeving.
   */
  const tenantOf = (req) => req.tenantId || req.user.tenant_id;

  /**
   * Leest en saneert de selectie en de wijzigingen uit een verzoek.
   * @param {object} body De inhoud van het verzoek.
   * @returns {{ ids?: string[], changes?: object, error?: string, field?: string }} De invoer of een melding.
   */
  function readRequest(body) {
    const ids = [...new Set((Array.isArray(body && body.ids) ? body.ids : []).map((id) => String(id)).filter(Boolean))];
    if (!ids.length) return { error: 'Selecteer eerst artikelen.', field: 'ids' };
    if (ids.length > MAX_ITEMS) return { error: `Hoogstens ${MAX_ITEMS} artikelen per keer.`, field: 'ids' };
    const checked = sanitizeChanges(body && body.changes);
    if (checked.error) return { error: checked.error, field: checked.field };
    if (!Object.keys(/** @type {object} */ (checked.changes)).length) return { error: 'Kies minstens één veld om te wijzigen.', field: 'changes' };
    return { ids, changes: checked.changes };
  }

  app.get('/api/stock/supplier-links', requireStock, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.json({ links: bulkEdit.supplierLinks(tenantOf(req)) });
  });

  app.post('/api/stock/bulk-edit/preview', requireJson, requireStock, limiter, async (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const input = readRequest(req.body);
    if (input.error) return res.status(400).json({ error: 'invalid', message: input.error, field: input.field });
    res.json(await bulkEdit.plan(tenantOf(req), /** @type {string[]} */ (input.ids), input.changes));
  });

  app.post('/api/stock/bulk-edit/apply', requireJson, requireStock, limiter, async (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    const input = readRequest(req.body);
    if (input.error) return res.status(400).json({ error: 'invalid', message: input.error, field: input.field });
    const expected = Number(req.body.expectedCount);
    if (!Number.isInteger(expected) || expected < 1) return res.status(400).json({ error: 'invalid', message: 'Bekijk eerst het voorbeeld.', field: 'expectedCount' });
    const out = await bulkEdit.apply(tenantOf(req), req.user, /** @type {string[]} */ (input.ids), input.changes, expected);
    if (out.error) return res.status(out.status || 400).json({ error: out.status === 409 ? 'conflict' : 'invalid', message: out.error });
    const fields = Object.keys(/** @type {object} */ (input.changes));
    audit(req, 'voorraad_bulk_bewerkt', { velden: fields, doorgevoerd: out.applied, klaargezet: out.scheduled, mislukt: (out.failed || []).length, geselecteerd: /** @type {string[]} */ (input.ids).length });
    res.json(out);
  });
}

module.exports = { createBulkEdit, registerBulkEditRoutes, sanitizeChanges, sanitizeAdjust, adjusted, MAX_ITEMS };
