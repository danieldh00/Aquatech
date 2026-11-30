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

const MAX_SUPPLIERS_PER_ITEM = 20;
const MAX_COST_PRICE = 1000000;
const MAX_ORDER_QTY = 1000000;
const STOCK_STATUSES = ['', 'in_stock', 'out'];
const EMAIL_PATTERN = /^[^\s@<>]+@[^\s@<>]+\.[^\s@<>]+$/;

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
 * Controleert en schoont de gegevens van een leverancier.
 * @param {object} input De invoer (name, contactName, email, phone, address, notes).
 * @param {{ partial?: boolean }} [options] Bij een wijziging mogen velden ontbreken.
 * @returns {{ value?: object, error?: string, field?: string }} De schone velden, of een fout.
 */
function sanitizeSupplier(input, { partial = false } = {}) {
  const source = input && typeof input === 'object' ? input : {};
  const value = {};
  if (!partial || source.name !== undefined) {
    value.name = cleanText(source.name, 120);
    if (!value.name) return { error: 'Vul de naam van de leverancier in.', field: 'name' };
  }
  if (!partial || source.contactName !== undefined) value.contactName = cleanText(source.contactName, 120);
  if (!partial || source.email !== undefined) {
    value.email = cleanText(source.email, 200);
    if (value.email && !EMAIL_PATTERN.test(value.email)) return { error: 'Dit e-mailadres is niet geldig.', field: 'email' };
  }
  if (!partial || source.phone !== undefined) value.phone = cleanText(source.phone, 40);
  if (!partial || source.address !== undefined) value.address = cleanText(source.address, 300);
  if (!partial || source.notes !== undefined) value.notes = cleanText(source.notes, 2000);
  if (partial && source.archived !== undefined) {
    if (typeof source.archived !== 'boolean') return { error: 'Archiveren is ja of nee.', field: 'archived' };
    value.archived = source.archived;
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
    // Levertijd van de leverancier in kalenderdagen (leeg = onbekend); dient voor de levertijd in de webshop als het artikel niet op voorraad is.
    let leadDays = null;
    if (entry.leadDays !== undefined && entry.leadDays !== null && entry.leadDays !== '') {
      leadDays = Number(entry.leadDays);
      if (!Number.isInteger(leadDays) || leadDays < 0 || leadDays > 365) return { error: 'De levertijd van de leverancier is een heel aantal dagen van 0 tot en met 365.', field: 'leadDays' };
    }
    const stockStatus = entry.stockStatus === undefined || entry.stockStatus === null ? '' : String(entry.stockStatus);
    if (!STOCK_STATUSES.includes(stockStatus)) return { error: 'De voorraadstatus van de leverancier is onbekend, leverbaar of niet leverbaar.', field: 'stockStatus' };
    value.push({ supplierId, supplierSku: cleanText(entry.supplierSku, 80), costPrice, orderQty, leadDays, stockStatus, preferred: Boolean(entry.preferred) });
  }
  // Hoogstens één voorkeur: de eerste die is aangevinkt; zonder voorkeur is de eerste leverancier het.
  const firstPreferred = value.findIndex((entry) => entry.preferred);
  value.forEach((entry, index) => { entry.preferred = index === (firstPreferred >= 0 ? firstPreferred : 0); });
  return { value };
}

/**
 * Zet een rij uit suppliers om naar het formaat van de API.
 * @param {object} row De rij.
 * @param {number} [itemCount] Aantal artikelen dat de leverancier levert.
 * @returns {object} De leverancier.
 */
function supplierOf(row, itemCount) {
  const out = { id: row.id, name: row.name, contactName: row.contact_name, email: row.email, phone: row.phone, address: row.address, notes: row.notes, archived: Boolean(Number(row.archived)) };
  if (itemCount !== undefined) out.itemCount = itemCount;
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
    return prepare('SELECT id, name, contact_name, email, phone, address, notes, archived FROM suppliers WHERE tenant_id = ? AND id = ?').get(tenantId, String(id || ''));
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
   * De leveranciers van de omgeving, op naam, met het aantal artikelen per leverancier.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ archived?: boolean }} [options] Ook de gearchiveerde.
   * @returns {object[]} De leveranciers.
   */
  function list(tenantId, { archived = false } = {}) {
    const counts = new Map(prepare('SELECT supplier_id, COUNT(*) AS n FROM item_suppliers WHERE tenant_id = ? GROUP BY supplier_id').all(tenantId).map((row) => [row.supplier_id, Number(row.n)]));
    const rows = prepare(`SELECT id, name, contact_name, email, phone, address, notes, archived FROM suppliers WHERE tenant_id = ?${archived ? '' : ' AND archived = 0'}`).all(tenantId);
    return rows.map((row) => supplierOf(row, counts.get(row.id) || 0)).sort((left, right) => left.name.localeCompare(right.name, 'nl'));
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
    return supplierOf(row, Number(count));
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
      const id = crypto.randomUUID();
      const timestamp = currentTimestamp();
      prepare('INSERT INTO suppliers (id, tenant_id, name, contact_name, email, phone, address, notes, archived, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)')
        .run(id, tenantId, fields.name, fields.contactName, fields.email, fields.phone, fields.address, fields.notes, timestamp, timestamp);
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
      const merged = {
        name: fields.name ?? row.name, contactName: fields.contactName ?? row.contact_name, email: fields.email ?? row.email,
        phone: fields.phone ?? row.phone, address: fields.address ?? row.address, notes: fields.notes ?? row.notes,
        archived: fields.archived !== undefined ? (fields.archived ? 1 : 0) : Number(row.archived),
      };
      prepare('UPDATE suppliers SET name = ?, contact_name = ?, email = ?, phone = ?, address = ?, notes = ?, archived = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
        .run(merged.name, merged.contactName, merged.email, merged.phone, merged.address, merged.notes, merged.archived, currentTimestamp(), tenantId, row.id);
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
      prepare('DELETE FROM suppliers WHERE tenant_id = ? AND id = ?').run(tenantId, row.id);
      return { deleted: true, name: row.name };
    });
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
    const rows = prepare(`SELECT l.supplier_id, l.supplier_sku, l.cost_price, l.order_qty, l.lead_days, l.preferred, l.rank, l.stock_status, s.name AS supplier_name, s.archived AS supplier_archived
      FROM item_suppliers l JOIN suppliers s ON s.tenant_id = l.tenant_id AND s.id = l.supplier_id
      WHERE l.tenant_id = ? AND l.item_id = ?
      ORDER BY l.rank, l.created_at, l.id`).all(tenantId, item.id);
    return rows.map((row) => ({
      supplierId: row.supplier_id, supplierName: row.supplier_name, supplierArchived: Boolean(Number(row.supplier_archived)), supplierSku: row.supplier_sku,
      costPrice: row.cost_price == null ? null : Number(row.cost_price), orderQty: Number(row.order_qty), leadDays: row.lead_days == null ? null : Number(row.lead_days), preferred: Boolean(Number(row.preferred)),
      rank: Number(row.rank), stockStatus: row.stock_status,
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
      prepare('DELETE FROM item_suppliers WHERE tenant_id = ? AND item_id = ?').run(tenantId, item.id);
      const timestamp = currentTimestamp();
      // De aangevinkte voorkeur gaat vooraan; de rest houdt de volgorde van de lijst (backup 1, backup 2, ...).
      const ordered = [...checked.value.filter((entry) => entry.preferred), ...checked.value.filter((entry) => !entry.preferred)];
      ordered.forEach((entry, rank) => {
        prepare('INSERT INTO item_suppliers (id, tenant_id, item_id, supplier_id, supplier_sku, cost_price, order_qty, lead_days, stock_status, rank, preferred, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
          .run(crypto.randomUUID(), tenantId, item.id, entry.supplierId, entry.supplierSku, entry.costPrice, entry.orderQty, entry.leadDays, entry.stockStatus, rank, rank === 0 ? 1 : 0, timestamp);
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
    const rows = prepare('SELECT item_id, supplier_id, supplier_sku, cost_price, order_qty, lead_days, stock_status, preferred FROM item_suppliers WHERE tenant_id = ? ORDER BY item_id, rank, created_at, id').all(tenantId);
    const links = new Map();
    const entriesByItem = new Map();
    for (const row of rows) {
      const entry = { supplierId: row.supplier_id, supplierSku: row.supplier_sku, costPrice: row.cost_price == null ? null : Number(row.cost_price), orderQty: Number(row.order_qty), leadDays: row.lead_days == null ? null : Number(row.lead_days), stockStatus: row.stock_status, preferred: Boolean(Number(row.preferred)) };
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

  return { list, get, create, update, remove, forItem, setForItem, preferredByItem, rememberSkus, skusOf, priceListContext, atomically };
}

/**
 * Hangt de routes voor leveranciers aan de app (recht voorraad).
 * @param {object} app De Express-app.
 * @param {{ suppliers: object, requireRight: Function, requireJson: Function, audit: Function }} ctx De opslag en hulpfuncties van de server.
 * @returns {void}
 */
function registerSupplierRoutes(app, ctx) {
  const { suppliers, requireRight, requireJson, audit } = ctx;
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

  app.get('/api/suppliers', requireStock, (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.json({ items: suppliers.list(tenantOf(req), { archived: req.query.archived === '1' }) });
  });

  app.post('/api/suppliers', requireJson, requireStock, (req, res) => {
    const out = suppliers.create(tenantOf(req), req.body);
    if (out.error) return fail(res, out, 'Leverancier');
    audit(req, 'leverancier_aangemaakt', { name: out.supplier.name });
    res.status(201).json(out.supplier);
  });

  app.patch('/api/suppliers/:id', requireJson, requireStock, (req, res) => {
    const out = suppliers.update(tenantOf(req), req.params.id, req.body);
    if (out.error) return fail(res, out, 'Leverancier');
    audit(req, 'leverancier_gewijzigd', { name: out.supplier.name });
    res.json(out.supplier);
  });

  app.delete('/api/suppliers/:id', requireStock, (req, res) => {
    const out = suppliers.remove(tenantOf(req), req.params.id);
    if (!out) return notFound(res, 'Leverancier');
    audit(req, out.archived ? 'leverancier_gearchiveerd' : 'leverancier_verwijderd', { name: out.name });
    res.json(out.archived ? { archived: true } : { deleted: true });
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
