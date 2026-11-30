// Facturen: opslag (tabel invoices, migratie 26), de factuurinstellingen
// (instelling invoicing: nummering, betaaltermijn, omzetcategorieën met
// grootboekrekening) en de API-routes. De berekening staat in
// frontend/facturen/invoice-core.js en is gedeeld met de browser.
//
// - Een factuur begint als concept (zonder nummer) en wordt definitief met
//   een doorlopend nummer per jaar (<voorvoegsel><jaar>-0001). Daarna ligt
//   hij vast; corrigeren gaat met een creditfactuur.
// - Uit een werkorder: de offerteregels plus meerwerk, of het geboekte
//   materiaal en de geboekte uren (InvoiceCore.fromWorkOrder).
// - Een losse verkoop (zonder werkorder) boekt bij definitief de artikelen
//   af van de voorraad (bron factuur:<id>); een creditfactuur daarvan boekt
//   ze terug. Bij een werkorder doet de werkorder dat al.
// - Export naar de boekhouding (Visma eAccounting): per factuur per
//   omzetcategorie een regel, als Excel in de browser; exported_at onthoudt
//   wat al is geëxporteerd.
// - Definitief maken koppelt de factuur aan een debiteur (debtors.js).
// - Versturen: per e-mail met de factuur als PDF (invoice-pdf.js), met de
//   knop of automatisch bij definitief (instelling autoSend).
// - Uit de webshop: shop-orders.js maakt van een afgeronde bestelling een
//   factuur (shop_order_id); de voorraad volgt dan uit de webshopsynchronisatie.
// Alles per omgeving (req.tenantId); recht 'facturen'.
// @ts-check
const { floorOf } = require('../platform/number-floors');
const { archiveModeOf, archiveClause } = require('../platform/archive-filter');
const path = require('path');
const { FRONTEND_DIR } = require('../paths');
const crypto = require('crypto');
const { transaction } = require('../database/db');
const { validEmail } = require('../platform/mailer');
const { preferencesOf } = require('../platform/store');
const { invoiceFileName } = require('./invoice-pdf');
const { respondShopError } = require('../webshop/woocommerce');
const { withCause } = require('../platform/error-report');
const { requireVerifiedAddress } = require('../platform/address-lookup');
const { withoutInternal } = require('./quotes');
const { createRateLimiter } = require('../beveiliging/rate-limit');

const Core = require(path.join(FRONTEND_DIR, 'facturen', 'invoice-core.js'));
const DocText = require(path.join(FRONTEND_DIR, 'shared', 'doc-text.js'));

const LIST_COLS = `id, number, status, kind, credit_of, customer_id, customer_name, work_order_id, quote_id, invoice_date, due_date,
  subtotal, vat_total, total, stock_booked, finalized_at, paid_at, credited_at, exported_at, created_at, updated_at,
  debtor_id, shop_order_id, sent_at, sent_to, send_error, visma_invoice_id, visma_number, visma_synced_at, visma_error`;
// Debiteurnummer erbij (één query, geen opzoeking per factuur).
const DEBTOR_NUMBER = '(SELECT d.number FROM debtors d WHERE d.tenant_id = invoices.tenant_id AND d.id = invoices.debtor_id) AS debtor_number';
const LIST_LIMIT = 1000;
const EXPORT_LIMIT = 5000;
/**
 * Het huidige moment.
 * @returns {string} Tijdstip als ISO-tekst.
 */
const currentTimestamp = () => new Date().toISOString();
/**
 * Kopie aan de medewerker zelf (voorkeur mailCopy in Mijn profiel).
 * @param {object} user De ingelogde gebruiker.
 * @returns {string|undefined} Het e-mailadres, of niets.
 */
const copyTo = (user) => (user && preferencesOf(user).mailCopy && validEmail(user.email) ? user.email : undefined);
/**
 * Plaatshouders voor een IN-lijst.
 * @param {number} count Aantal waarden.
 * @returns {string} Bijv. "?,?,?".
 */
const marks = (count) => Array.from({ length: count }, () => '?').join(',');

/**
 * Maakt de opslag voor facturen.
 * @param {object} db De database.
 * @param {{ stock?: object, debtors?: object }} [stores] Voorraad (afboeken bij een losse verkoop) en debiteuren (koppelen bij definitief).
 * @returns {object} list, get, create, update, finalize, onFinalized, setPaid, credit, remove, exportList, markExported, nextNumber, workOrder, quote, depositsOf, depositDeducted, outstanding, outstandingMany, unsentDeposits, byShopOrders en markSent.
 */
function createInvoiceStore(db, { stock = null, debtors = null } = {}) {
  /**
   * Bereidt een SQL-opdracht voor.
   * @param {string} sql De SQL.
   * @returns {object} De voorbereide opdracht.
   */
  const prepare = (sql) => db.prepare(sql);

  /**
   * Zet een factuurrij om naar het formaat van de API (zonder de inhoud).
   * @param {Partial<import("../database/row-types").InvoicesRow> & { debtor_number?: string|null }} row Rij met LIST_COLS (en eventueel debtor_number).
   * @returns {object} De factuur.
   */
  const toInvoice = (row) => ({
    id: row.id, number: row.number || '', status: row.status, kind: row.kind, creditOf: row.credit_of || null,
    customerId: row.customer_id || null, customer: row.customer_name, workOrderId: row.work_order_id || null, quoteId: row.quote_id || null,
    date: row.invoice_date, dueDate: row.due_date, subtotal: Number(row.subtotal), vatTotal: Number(row.vat_total), total: Number(row.total),
    stockBooked: Boolean(Number(row.stock_booked)), finalizedAt: row.finalized_at || null, paidAt: row.paid_at || null,
    creditedAt: row.credited_at || null, exportedAt: row.exported_at || null, createdAt: row.created_at, updatedAt: row.updated_at,
    debtorId: row.debtor_id || null, shopOrderId: row.shop_order_id || null,
    source: row.shop_order_id ? 'webshop' : row.work_order_id ? 'werkorder' : 'los',
    sentAt: row.sent_at || null, sentTo: row.sent_to || null, sendError: row.send_error || '',
    vismaInvoiceId: row.visma_invoice_id || null, vismaNumber: row.visma_number || null, vismaSyncedAt: row.visma_synced_at || null, vismaError: row.visma_error || '',
    ...(row.debtor_number !== undefined ? { debtorNumber: row.debtor_number == null ? null : Number(row.debtor_number) } : {}),
    overdue: row.status === 'definitief' && row.kind === 'factuur' && !row.credited_at && row.due_date < Core.today(),
  });

  /**
   * Zoekt een factuurrij binnen de tenant.
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de factuur.
   * @param {string} [cols] De kolommen.
   * @returns {object|undefined} De rij.
   */
  const find = (tenantId, id, cols = LIST_COLS) => prepare(`SELECT ${cols} FROM invoices WHERE tenant_id = ? AND id = ?`).get(tenantId, String(id));

  /**
   * Bouwt de query voor de factuurlijst, nieuwste eerst (hooguit LIST_LIMIT).
   * @param {string} tenantId Id van de tenant.
   * @param {object} [filters] status, from en to (factuurdatum), workOrderId, customerId (alleen facturen van die klant), kinds ('factuur'/'credit') en statuses (meerdere statussen).
   * @returns {{ sql: string, countSql: string, args: Array }} De query, de telquery met dezelfde parameters en de parameters.
   */
  function listQuery(tenantId, { status = '', from = '', to = '', workOrderId = '', customerId = '', kinds = null, statuses = null, archive = 'verberg' } = {}) {
    const args = [tenantId];
    let filter = archiveClause('archived_at', archive);
    if (Core.STATUSES[status]) { filter += ' AND status = ?'; args.push(status); }
    if (Core.isDate(from)) { filter += ' AND invoice_date >= ?'; args.push(from); }
    if (Core.isDate(to)) { filter += ' AND invoice_date <= ?'; args.push(to); }
    if (workOrderId) { filter += ' AND work_order_id = ?'; args.push(String(workOrderId)); }
    if (customerId) { filter += ' AND customer_id = ?'; args.push(String(customerId)); }
    if (Array.isArray(kinds) && kinds.length) { filter += ` AND kind IN (${marks(kinds.length)})`; args.push(...kinds); }
    if (Array.isArray(statuses) && statuses.length) { filter += ` AND status IN (${marks(statuses.length)})`; args.push(...statuses); }
    // De filters staan apart, zodat de lijst- en de telquery dezelfde voorwaarden hebben; id als tiebreaker voor een stabiele volgorde.
    return {
      sql: `SELECT ${LIST_COLS} FROM invoices WHERE tenant_id = ?${filter} ORDER BY invoice_date DESC, created_at DESC, id LIMIT ${LIST_LIMIT}`,
      countSql: `SELECT COUNT(*) AS n FROM invoices WHERE tenant_id = ?${filter}`, args,
    };
  }

  /**
   * Facturen van een tenant, nieuwste eerst (hooguit LIST_LIMIT).
   * @param {string} tenantId Id van de tenant.
   * @param {object} [filters] Zie listQuery.
   * @returns {object[]} De facturen zonder inhoud.
   */
  function list(tenantId, filters = {}) {
    const query = listQuery(tenantId, filters);
    return prepare(query.sql).all(...query.args).map(toInvoice);
  }

  /**
   * Zelfde als list, maar via db.async: een trage lijstquery houdt de hoofdthread niet vast (zonder pool synchroon).
   * @param {string} tenantId Id van de tenant.
   * @param {object} [filters] Zie listQuery.
   * @returns {Promise<object[]>} De facturen zonder inhoud.
   */
  async function listAsync(tenantId, filters = {}) {
    if (!db.async) return list(tenantId, filters);
    const query = listQuery(tenantId, filters);
    return (await db.async.all(query.sql, ...query.args)).map(toInvoice);
  }

  /**
   * Het totaal aantal facturen met deze filters (voor de melding dat de lijst is ingekort).
   * @param {string} tenantId Id van de tenant.
   * @param {object} [filters] Zie listQuery.
   * @returns {Promise<number>} Het aantal.
   */
  async function countList(tenantId, filters = {}) {
    const query = listQuery(tenantId, filters);
    const counted = db.async ? await db.async.get(query.countSql, ...query.args) : prepare(query.countSql).get(...query.args);
    return Number(counted.n);
  }

  /**
   * Eén factuur met inhoud en debiteurnummer.
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de factuur.
   * @returns {object|null} De factuur, of null.
   */
  function get(tenantId, id) {
    const row = find(tenantId, id, `${LIST_COLS}, ${DEBTOR_NUMBER}, data`);
    if (!row) return null;
    return { ...toInvoice(row), data: JSON.parse(row.data) };
  }

  /**
   * Facturen bij webshopbestellingen, in blokken van 500.
   * @param {string} tenantId Id van de tenant.
   * @param {Array<string|number>} orderIds Bestelnummers uit de webshop.
   * @returns {Map<string, string>} Bestelnummer → id van de factuur (alleen bestellingen met een factuur).
   */
  function byShopOrders(tenantId, orderIds) {
    const ids = [...new Set(orderIds.map(String))];
    const out = new Map();
    for (let i = 0; i < ids.length; i += 500) {
      const part = ids.slice(i, i + 500);
      for (const row of prepare(`SELECT id, shop_order_id FROM invoices WHERE tenant_id = ? AND shop_order_id IN (${marks(part.length)})`).all(tenantId, ...part)) out.set(row.shop_order_id, row.id);
    }
    return out;
  }

  /**
   * Het volgende factuurnummer per tenant en jaar: <voorvoegsel><jaar>-0001, oplopend.
   * @param {string} tenantId Id van de tenant.
   * @param {string} prefix Voorvoegsel uit de instellingen.
   * @param {string} year Het jaar van de factuurdatum.
   * @returns {string} Het nummer.
   */
  function nextNumber(tenantId, prefix, year) {
    const head = `${prefix}${year}-`;
    let max = floorOf(prepare, tenantId, 'facturen', head);
    for (const row of prepare('SELECT number FROM invoices WHERE tenant_id = ? AND number IS NOT NULL AND substr(number, 1, ?) = ?').all(tenantId, head.length, head)) {
      const sequence = Number(row.number.slice(head.length));
      if (Number.isInteger(sequence) && sequence > max) max = sequence;
    }
    return `${head}${String(max + 1).padStart(4, '0')}`;
  }

  /**
   * Maakt een conceptfactuur.
   * @param {string} tenantId Id van de tenant.
   * @param {object|null} user Wie hem maakt.
   * @param {object} rawData De inhoud (wordt opgeschoond).
   * @param {object} settings De factuurinstellingen.
   * @param {object} [links] deposit (het kenmerk van een aanbetalingsfactuur), workOrderId, quoteId, customerId, kind ('factuur'|'credit'), creditOf, shopOrderId en debtorId.
   * @returns {object} De nieuwe factuur.
   */
  function create(tenantId, user, rawData, settings, { workOrderId = null, quoteId = null, customerId = null, kind = 'factuur', creditOf = null, shopOrderId = null, debtorId = null, deposit = null } = {}) {
    const data = Core.sanitize(rawData, settings);
    // Het aanbetalingskenmerk zet alleen de aanbetalingsfactuur zelf (via `deposit`), nooit de invoer van een gebruiker.
    delete data.deposit;
    if (deposit) data.deposit = deposit;
    const totals = Core.totals(data, settings);
    const id = crypto.randomUUID();
    const timestamp = currentTimestamp();
    prepare(`INSERT INTO invoices (id, tenant_id, number, status, kind, credit_of, customer_id, customer_name, work_order_id, quote_id, invoice_date, due_date,
        subtotal, vat_total, total, data, stock_booked, created_by, created_at, updated_at, shop_order_id, debtor_id)
       VALUES (?, ?, NULL, 'concept', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?)`)
      .run(id, tenantId, kind === 'credit' ? 'credit' : 'factuur', creditOf, customerId, data.customer.name.trim(), workOrderId, quoteId,
        data.date, data.dueDate, totals.net, totals.vatTotal, totals.total, JSON.stringify(data), user ? user.id : null, timestamp, timestamp,
        shopOrderId ? String(shopOrderId) : null, debtorId);
    return get(tenantId, id);
  }

  /**
   * Slaat een conceptfactuur op; een definitieve ligt vast.
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de factuur.
   * @param {object} rawData De inhoud (wordt opgeschoond).
   * @param {object} settings De factuurinstellingen.
   * @returns {object|null} De factuur, { locked: true } als hij definitief is, of null.
   */
  function update(tenantId, id, rawData, settings) {
    const row = find(tenantId, id, `${LIST_COLS}, data`);
    if (!row) return null;
    if (row.status !== 'concept') return { locked: true };
    const data = Core.sanitize(rawData, settings);
    // Het aanbetalingskenmerk blijft zoals opgeslagen: de invoer kan hem niet zetten of weghalen.
    delete data.deposit;
    const stored = typeof row.data === 'string' ? JSON.parse(row.data || '{}') : (row.data || {});
    if (stored.deposit) data.deposit = stored.deposit;
    const totals = Core.totals(data, settings);
    prepare(`UPDATE invoices SET customer_name = ?, invoice_date = ?, due_date = ?, subtotal = ?, vat_total = ?, total = ?, data = ?, updated_at = ?
       WHERE tenant_id = ? AND id = ? AND status = 'concept'`)
      .run(data.customer.name.trim(), data.date, data.dueDate, totals.net, totals.vatTotal, totals.total, JSON.stringify(data), currentTimestamp(), tenantId, row.id);
    return get(tenantId, row.id);
  }

  // Functies die na definitief draaien (buiten de transactie), bijv. doorsturen naar Visma.
  const finalizedHooks = [];
  /**
   * Laat een functie draaien na elke definitief gemaakte factuur (buiten de transactie), bijv. doorsturen naar Visma.
   * @param {Function} hook Krijgt (tenantId, invoice).
   */
  const onFinalized = (hook) => { finalizedHooks.push(hook); };
  /**
   * Maakt een factuur definitief en roept daarna de haken van onFinalized aan.
   * @param {string} tenantId Id van de tenant.
   * @param {object|null} user Wie het doet.
   * @param {string} id Id van de factuur.
   * @param {object} settings De factuurinstellingen.
   * @param {{ skipStock?: boolean }} [options] Zie finalizeTx.
   * @returns {{ invoice?: object, booked?: number, error?: string, status?: number, field?: string }|null} Zie finalizeTx.
   */
  function finalize(tenantId, user, id, settings, options) {
    const out = finalizeTx(tenantId, user, id, settings, options);
    if (out && out.invoice) {
      for (const hook of finalizedHooks) {
        try { hook(tenantId, out.invoice); } catch (error) { console.warn(`Na definitief: ${error.message}`); }
      }
    }
    return out;
  }
  /**
   * De sleutel waarmee een creditregel bij een regel van de oorspronkelijke factuur past: artikelcode, omschrijving, prijs en btw.
   * @param {object} line De factuurregel.
   * @returns {string} De sleutel.
   */
  const creditLineKey = (line) => [String(line.code || '').toUpperCase(), String(line.description || '').trim(), Core.round2(line.price), Number(line.vat) || 0].join('|');

  /**
   * Wat er bij een factuur al definitief gecrediteerd is: het bedrag en de aantallen per artikelcode en per regel.
   * @param {string} tenantId Id van de tenant.
   * @param {string} originalId Id van de oorspronkelijke factuur.
   * @param {string} [exceptId] Een creditfactuur die niet meetelt (degene die nu definitief wordt).
   * @returns {{ total: number, byCode: Map<string, number>, byLine: Map<string, number> }} Het gecrediteerde bedrag (positief) en de gecrediteerde aantallen (positief).
   */
  function creditedSoFar(tenantId, originalId, exceptId = '') {
    const rows = prepare("SELECT id, total, data FROM invoices WHERE tenant_id = ? AND credit_of = ? AND kind = 'credit' AND status <> 'concept'").all(tenantId, String(originalId));
    const out = { total: 0, byCode: new Map(), byLine: new Map() };
    for (const credit of rows) {
      if (credit.id === exceptId) continue;
      out.total = Core.round2(out.total - Number(credit.total));
      addCreditLines(out, JSON.parse(credit.data).lines);
    }
    return out;
  }

  /**
   * Telt de regels van een creditfactuur op bij de gecrediteerde aantallen (een negatief aantal op de credit telt positief).
   * @param {{ byCode: Map<string, number>, byLine: Map<string, number> }} sums De tellingen tot nu toe.
   * @param {object[]} lines De regels van de creditfactuur.
   * @returns {void}
   */
  function addCreditLines(sums, lines) {
    for (const line of lines || []) {
      const qty = -(Number(line.qty) || 0);
      const code = String(line.code || '').toUpperCase();
      if (code) sums.byCode.set(code, (sums.byCode.get(code) || 0) + qty);
      const key = creditLineKey(line);
      sums.byLine.set(key, (sums.byLine.get(key) || 0) + qty);
    }
  }

  /**
   * Het nog te betalen bedrag van een factuur: het factuurbedrag min wat er definitief van gecrediteerd is.
   * @param {string} tenantId Id van de tenant.
   * @param {{ id: string, total: number }} invoice De factuur.
   * @returns {number} Het restbedrag (nooit negatief).
   */
  function outstanding(tenantId, invoice) {
    return Math.max(0, Core.round2(Number(invoice.total) - creditedSoFar(tenantId, invoice.id).total));
  }

  /**
   * Het restbedrag van meerdere facturen met één query.
   * @param {string} tenantId Id van de tenant.
   * @param {{ id: string, total: number }[]} list De facturen.
   * @returns {Map<string, number>} Per factuur-id het nog te betalen bedrag.
   */
  function outstandingMany(tenantId, list) {
    const out = new Map(list.map((invoice) => [invoice.id, Number(invoice.total)]));
    if (!list.length) return out;
    const rows = prepare("SELECT credit_of, SUM(total) AS credited FROM invoices WHERE tenant_id = ? AND kind = 'credit' AND status <> 'concept' AND credit_of = ANY(?::text[]) GROUP BY credit_of")
      .all(tenantId, list.map((invoice) => invoice.id));
    for (const row of rows) out.set(String(row.credit_of), Math.max(0, Core.round2(out.get(String(row.credit_of)) + Number(row.credited))));
    return out;
  }

  /**
   * Controleert of een creditfactuur definitief mag worden: samen met de eerdere definitieve credits niet meer dan het bedrag
   * van de oorspronkelijke factuur en per artikel niet meer dan er gefactureerd is. Vergrendelt de oorspronkelijke factuur
   * voor de duur van de transactie, zodat twee credits niet tegelijk langs de controle komen.
   * @param {string} tenantId Id van de tenant.
   * @param {object} row De rij van de creditfactuur (id, credit_of, total).
   * @param {object} data De inhoud van de creditfactuur.
   * @returns {string} De melding, of een lege tekst als het mag.
   */
  function creditProblem(tenantId, row, data) {
    const original = prepare('SELECT id, number, total, data FROM invoices WHERE tenant_id = ? AND id = ? FOR UPDATE').get(tenantId, String(row.credit_of));
    if (!original) return '';
    const earlier = creditedSoFar(tenantId, original.id, row.id);
    const room = Core.round2(Number(original.total) - earlier.total);
    const wanted = Core.round2(-Number(row.total));
    if (wanted > room + 0.005) {
      return room <= 0.005
        ? `Factuur ${original.number} is al volledig gecrediteerd.`
        : `Deze creditfactuur (${wanted.toFixed(2)}) is hoger dan wat er van factuur ${original.number} nog te crediteren is (${room.toFixed(2)}).`;
    }
    const invoiced = new Map();
    for (const line of JSON.parse(original.data).lines || []) {
      const code = String(line.code || '').toUpperCase();
      if (code) invoiced.set(code, (invoiced.get(code) || 0) + (Number(line.qty) || 0));
    }
    const current = { byCode: new Map(), byLine: new Map() };
    addCreditLines(current, data.lines);
    for (const [code, qty] of current.byCode) {
      if (qty <= 0) continue;
      const left = (invoiced.get(code) || 0) - (earlier.byCode.get(code) || 0);
      if (qty > left + 1e-6) return `Van artikel ${code} staat meer op deze creditfactuur (${qty}) dan er van factuur ${original.number} nog te crediteren is (${Math.max(0, left)}).`;
    }
    return '';
  }

  /**
   * Definitief maken in één transactie: nummer, voorraad (bij een losse
   * verkoop), debiteur en vastleggen. Een creditfactuur boekt alleen terug wat
   * de oorspronkelijke factuur heeft afgeboekt.
   * @param {string} tenantId Id van de tenant.
   * @param {object|null} user Wie het doet.
   * @param {string} id Id van de factuur.
   * @param {object} settings De factuurinstellingen.
   * @param {{ skipStock?: boolean }} [options] skipStock: niet afboeken (webshopbestelling waarvan de voorraad al via de webshopsynchronisatie is afgeboekt).
   * @returns {{ invoice?: object, booked?: number, error?: string, status?: number, field?: string }|null} De factuur en het aantal afboekingen, een fout, of null.
   */
  function finalizeTx(tenantId, user, id, settings, { skipStock = false } = {}) {
    return transaction(db, () => {
      const row = find(tenantId, id, `${LIST_COLS}, data`);
      if (!row) return null;
      if (row.status !== 'concept') return { error: 'Deze factuur is al definitief.', status: 409 };
      const data = JSON.parse(row.data);
      if (!data.customer.name.trim()) return { error: 'Vul de naam van de klant in.', field: 'customer', status: 400 };
      if (!data.lines.length) return { error: 'Een factuur zonder regels kan niet definitief worden.', field: 'lines', status: 400 };
      // Een creditfactuur mag samen met de eerdere definitieve credits nooit boven de oorspronkelijke factuur uitkomen (T-02).
      if (row.kind === 'credit' && row.credit_of) {
        const problem = creditProblem(tenantId, row, data);
        if (problem) return { error: problem, status: 409 };
      }
      const number = nextNumber(tenantId, settings.prefix, data.date.slice(0, 4));
      const timestamp = currentTimestamp();
      let booked = 0;
      if (stock && !row.work_order_id && !(row.shop_order_id && skipStock)) {
        const wantCredit = row.kind === 'credit';
        // Een creditfactuur boekt alleen terug wat de oorspronkelijke factuur heeft afgeboekt.
        const original = wantCredit && row.credit_of ? find(tenantId, row.credit_of) : null;
        if (!wantCredit || (original && Number(original.stock_booked))) {
          for (const line of data.lines) {
            const item = line.code ? stock.findCode(tenantId, line.code) : null;
            // Een artikelgroep heeft geen eigen voorraad; alleen gewone artikelen en subartikelen afboeken.
            if (!item || item.archived || Number(item.is_group) || !line.qty) continue;
            stock.book(tenantId, item.id, -line.qty, {
              kind: line.qty > 0 ? 'afboeking' : 'retour', source: `factuur:${row.id}`, user,
              note: `${wantCredit ? 'Creditfactuur' : 'Factuur'} ${number}`,
            });
            booked++;
          }
        }
      }
      // Debiteur: dezelfde als bij de vorige factuur van deze klant, of een nieuwe.
      let debtorId = row.debtor_id || null;
      if (debtors && !debtorId) {
        const debtor = debtors.ensure(tenantId, data.customer, { customerId: row.customer_id, source: row.shop_order_id ? 'webshop' : 'factuur', start: settings.debtorStart });
        if (debtor) debtorId = debtor.id;
      }
      prepare(`UPDATE invoices SET number = ?, status = 'definitief', finalized_at = ?, stock_booked = ?, debtor_id = ?, updated_at = ? WHERE tenant_id = ? AND id = ?`)
        .run(number, timestamp, booked ? 1 : 0, debtorId, timestamp, tenantId, row.id);
      if (row.kind === 'credit' && row.credit_of) {
        // Alleen een volledig gecrediteerde factuur telt als gecrediteerd; bij een deelcredit blijft het restant open.
        const original = prepare('SELECT total FROM invoices WHERE tenant_id = ? AND id = ?').get(tenantId, String(row.credit_of));
        const credited = creditedSoFar(tenantId, row.credit_of).total;
        if (original && credited + 0.005 >= Number(original.total)) {
          prepare('UPDATE invoices SET credited_at = ?, updated_at = ? WHERE tenant_id = ? AND id = ?').run(timestamp, timestamp, tenantId, row.credit_of);
        }
      }
      return { invoice: get(tenantId, row.id), booked };
    });
  }

  /**
   * Zet een definitieve factuur op betaald of terug op onbetaald.
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de factuur.
   * @param {boolean} paid Betaald of niet.
   * @param {string} [date] Betaaldatum (JJJJ-MM-DD); zonder = nu.
   * @param {{ confirmOnline?: boolean }} [options] confirmOnline: een online betaalde factuur toch terugzetten op openstaand.
   * @returns {{ invoice: object, changed: boolean }|{ error: string, status: number, code?: string }|null} De factuur (changed: de status is echt gewijzigd), een fout (code confirm_required: eerst bevestigen), of null.
   */
  function setPaid(tenantId, id, paid, date, { confirmOnline = false } = {}) {
    const row = find(tenantId, id);
    if (!row) return null;
    if (row.status === 'concept') return { error: 'Maak de factuur eerst definitief.', status: 409 };
    // Een factuur die de klant online heeft betaald gaat niet per ongeluk terug naar openstaand (B-19): dat vraagt een bevestiging.
    if (!paid && row.status === 'betaald' && !confirmOnline && paidOnline(tenantId, row)) {
      return { error: 'Deze factuur is online betaald (Mollie). Zet je hem terug op openstaand, dan kan de klant hem opnieuw betalen en krijgt hij weer herinneringen.', status: 409, code: 'confirm_required' };
    }
    // Bewust terugzetten van een online betaalde factuur: de betaalrijen krijgen de stand 'teruggezet', zodat een late webhook de factuur niet weer op betaald zet (FU-26).
    if (!paid && row.status === 'betaald') prepare("UPDATE invoice_payments SET status = 'teruggezet' WHERE tenant_id = ? AND invoice_id = ? AND status = 'betaald'").run(tenantId, row.id);
    const paidAt = paid ? (Core.isDate(date) ? `${date}T12:00:00.000Z` : currentTimestamp()) : null;
    prepare('UPDATE invoices SET status = ?, paid_at = ?, updated_at = ? WHERE tenant_id = ? AND id = ?').run(paid ? 'betaald' : 'definitief', paidAt, currentTimestamp(), tenantId, row.id);
    return { invoice: get(tenantId, row.id), changed: row.status !== (paid ? 'betaald' : 'definitief') };
  }

  /**
   * Of er voor deze factuur een geslaagde online betaling is: via het klantportaal of de betaallink (invoice_payments), of de
   * webshopbestelling waar de factuur bij hoort is online betaald.
   * @param {string} tenantId Id van de tenant.
   * @param {object} row De rij van de factuur (id, shop_order_id).
   * @returns {boolean} True bij een geslaagde online betaling.
   */
  function paidOnline(tenantId, row) {
    if (prepare("SELECT 1 AS found FROM invoice_payments WHERE tenant_id = ? AND invoice_id = ? AND status = 'betaald' LIMIT 1").get(tenantId, row.id)) return true;
    const webOrderId = String(row.shop_order_id || '').startsWith('web:') ? String(row.shop_order_id).slice(4) : '';
    if (!webOrderId) return false;
    if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(webOrderId)) return false;
    return Boolean(prepare("SELECT 1 AS found FROM web_orders WHERE tenant_id = ? AND id = ? AND data->'pay'->>'status' = 'betaald' LIMIT 1").get(tenantId, webOrderId));
  }

  /**
   * Maakt een creditfactuur (concept) bij een definitieve factuur; een open concept wordt hergebruikt. Wat al definitief gecrediteerd is staat er niet meer op; is alles gecrediteerd, dan komt er geen nieuwe.
   * @param {string} tenantId Id van de tenant.
   * @param {object|null} user Wie het doet.
   * @param {string} id Id van de oorspronkelijke factuur.
   * @param {object} settings De factuurinstellingen.
   * @returns {{ invoice: object, existing?: boolean }|{ error: string, status: number }|null} De creditfactuur, een fout, of null.
   */
  function credit(tenantId, user, id, settings) {
    const original = get(tenantId, id);
    if (!original) return null;
    if (original.status === 'concept') return { error: 'Een concept kun je gewoon aanpassen of verwijderen.', status: 409 };
    if (original.kind === 'credit') return { error: 'Een creditfactuur kun je niet crediteren.', status: 409 };
    const openCredit = prepare("SELECT id FROM invoices WHERE tenant_id = ? AND credit_of = ? AND status = 'concept'").get(tenantId, original.id);
    if (openCredit) return { invoice: get(tenantId, openCredit.id), existing: true };
    // Alleen wat nog niet definitief gecrediteerd is (T-02): een tweede credit begint met de resterende regels.
    const earlier = creditedSoFar(tenantId, original.id);
    const draft = Core.creditOf(original);
    if (earlier.total || earlier.byLine.size) {
      if (Core.round2(Number(original.total) - earlier.total) <= 0.005) return { error: `Factuur ${original.number} is al volledig gecrediteerd.`, status: 409 };
      draft.lines = draft.lines.map((line) => {
        const key = creditLineKey(line);
        const used = Math.min(earlier.byLine.get(key) || 0, -line.qty);
        if (used > 0) earlier.byLine.set(key, earlier.byLine.get(key) - used);
        return { ...line, qty: line.qty + used };
      }).filter((line) => line.qty);
      if (!draft.lines.length) return { error: `Van factuur ${original.number} zijn alle regels al gecrediteerd.`, status: 409 };
    }
    return {
      invoice: create(tenantId, user, draft, settings, {
        workOrderId: original.workOrderId, quoteId: original.quoteId, customerId: original.customerId, kind: 'credit', creditOf: original.id, debtorId: original.debtorId,
      }),
    };
  }

  /**
   * Verwijdert een conceptfactuur; een definitieve kan niet weg (bewaarplicht).
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de factuur.
   * @returns {{ deleted: boolean }|{ error: string, status: number }|null} Resultaat, een fout, of null.
   */
  function remove(tenantId, id) {
    const row = find(tenantId, id);
    if (!row) return null;
    if (row.status !== 'concept') return { error: 'Een definitieve factuur kan niet weg (bewaarplicht); maak een creditfactuur.', status: 409 };
    prepare("DELETE FROM invoices WHERE tenant_id = ? AND id = ? AND status = 'concept'").run(tenantId, row.id);
    return { deleted: true };
  }

  /**
   * Definitieve facturen met inhoud voor de export, oudste eerst.
   * @param {string} tenantId Id van de tenant.
   * @param {{ from?: string, to?: string, onlyNew?: boolean }} [filters] Periode (factuurdatum) en alleen nog niet geëxporteerde.
   * @returns {object[]} De facturen.
   */
  function exportList(tenantId, { from = '', to = '', onlyNew = false } = {}) {
    const args = [tenantId];
    let sql = `SELECT ${LIST_COLS}, ${DEBTOR_NUMBER}, data FROM invoices WHERE tenant_id = ? AND status <> 'concept'`;
    if (Core.isDate(from)) { sql += ' AND invoice_date >= ?'; args.push(from); }
    if (Core.isDate(to)) { sql += ' AND invoice_date <= ?'; args.push(to); }
    if (onlyNew) sql += ' AND exported_at IS NULL';
    return prepare(`${sql} ORDER BY invoice_date, number LIMIT ${EXPORT_LIMIT}`).all(...args).map((row) => ({ ...toInvoice(row), data: JSON.parse(row.data) }));
  }

  /**
   * Markeert facturen als geëxporteerd.
   * @param {string} tenantId Id van de tenant.
   * @param {string[]} ids Id's van de facturen.
   * @returns {number} Aantal gemarkeerde facturen.
   */
  function markExported(tenantId, ids) {
    const uniqueIds = [...new Set((Array.isArray(ids) ? ids : []).map(String))].slice(0, EXPORT_LIMIT);
    if (!uniqueIds.length) return 0;
    const timestamp = currentTimestamp();
    let marked = 0;
    for (let i = 0; i < uniqueIds.length; i += 500) {
      const part = uniqueIds.slice(i, i + 500);
      marked += Number(prepare(`UPDATE invoices SET exported_at = ? WHERE tenant_id = ? AND status <> 'concept' AND id IN (${marks(part.length)})`).run(timestamp, tenantId, ...part).changes || 0);
    }
    return marked;
  }

  /**
   * Legt vast dat een factuur per e-mail is verstuurd, of waarom dat mislukte.
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de factuur.
   * @param {string} to De ontvangers.
   * @param {string} [error] De foutmelding; leeg = gelukt.
   */
  function markSent(tenantId, id, to, error = '') {
    if (error) prepare('UPDATE invoices SET send_error = ? WHERE tenant_id = ? AND id = ?').run(String(error).slice(0, 300), tenantId, String(id));
    else prepare("UPDATE invoices SET sent_at = ?, sent_to = ?, send_error = '' WHERE tenant_id = ? AND id = ?").run(currentTimestamp(), String(to).slice(0, 400), tenantId, String(id));
  }

  /**
   * Een werkorder als bron voor een factuur (alleen binnen de eigen omgeving);
   * bij een werkorder uit een melding de klant van de melding.
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de werkorder.
   * @returns {object|null} id, number, quoteId, data en customerId, of null.
   */
  function workOrder(tenantId, id) {
    const row = prepare('SELECT id, number, quote_id, data FROM work_orders WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL').get(tenantId, String(id));
    if (!row) return null;
    // Werkorder uit een melding: de klant van de melding.
    const serviceRequest = prepare('SELECT customer_id FROM service_requests WHERE tenant_id = ? AND work_order_id = ?').get(tenantId, row.id);
    return { id: row.id, number: row.number, quoteId: row.quote_id || null, data: JSON.parse(row.data), customerId: (serviceRequest && serviceRequest.customer_id) || null };
  }
  /**
   * Een offerte als bron voor een factuur.
   * @param {string} tenantId Id van de tenant.
   * @param {string} id Id van de offerte.
   * @returns {object|null} id, number, status, customerId en data, of null.
   */
  function quote(tenantId, id) {
    const row = prepare("SELECT id, number, status, customer_id, owner_id, order_id, data FROM quotes WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL").get(tenantId, String(id));
    return row ? { id: row.id, number: row.number, status: row.status, orderId: row.order_id || null, customerId: row.customer_id || null, ownerId: row.owner_id || null, data: JSON.parse(row.data) } : null;
  }

  /**
   * De aanbetalingsfacturen van een offerte die nog gelden (niet gecrediteerd), oudste eerst: nummer, status, bedrag incl. btw en per btw-tarief het bedrag excl. btw.
   * @param {string} tenantId Id van de tenant.
   * @param {string} quoteId Id van de offerte.
   * @returns {{ id: string, number: string, status: string, paid: boolean, amount: number, lines: { rate: number, net: number }[] }[]} De aanbetalingen.
   */
  function depositsOf(tenantId, quoteId) {
    const rows = prepare(`SELECT id, number, status, paid_at, total, data FROM invoices
      WHERE tenant_id = ? AND quote_id = ? AND kind = 'factuur' AND credited_at IS NULL AND (data -> 'deposit') IS NOT NULL ORDER BY created_at, id`).all(tenantId, String(quoteId));
    return rows.map((row) => {
      const byRate = new Map();
      for (const line of JSON.parse(row.data).lines || []) byRate.set(Number(line.vat) || 0, Core.round2((byRate.get(Number(line.vat) || 0) || 0) + Core.lineTotal(line)));
      return { id: row.id, number: row.number || '', status: row.status, paid: Boolean(row.paid_at), amount: Number(row.total), lines: [...byRate.entries()].map(([rate, net]) => ({ rate, net })) };
    });
  }

  /**
   * Of de aanbetaling van een offerte al op een eerdere, niet-gecrediteerde eindfactuur is afgetrokken (een regel met `deposit: true`).
   * @param {string} tenantId Id van de tenant.
   * @param {string} quoteId Id van de offerte.
   * @returns {boolean} true als een eerdere factuur de aanbetaling al verrekende.
   */
  function depositDeducted(tenantId, quoteId) {
    return Boolean(prepare(`SELECT id FROM invoices WHERE tenant_id = ? AND quote_id = ? AND kind = 'factuur' AND credited_at IS NULL
      AND (data -> 'deposit') IS NULL AND (data -> 'lines') @> '[{"deposit": true}]'::jsonb LIMIT 1`).get(tenantId, String(quoteId)));
  }

  /**
   * Definitieve aanbetalingsfacturen die nog niet naar de klant zijn gegaan (geen mailserver, geen adres of een fout), voor de openstaande taken.
   * @param {string} tenantId Id van de tenant.
   * @param {number} [limit] Hoeveel er in de lijst komen (het totaal telt altijd alles).
   * @returns {Promise<{ total: number, items: { id: string, number: string, customer: string, total: number, error: string }[] }>} Het aantal en de eerste facturen.
   */
  async function unsentDeposits(tenantId, limit = 5) {
    const [counted, rows] = await Promise.all([
      db.async.get(`SELECT COUNT(*) AS found FROM invoices WHERE tenant_id = ? AND kind = 'factuur' AND status = 'definitief' AND sent_at IS NULL
        AND paid_at IS NULL AND credited_at IS NULL AND (data -> 'deposit') IS NOT NULL`, tenantId),
      db.async.all(`SELECT id, number, customer_name, total, send_error FROM invoices WHERE tenant_id = ? AND kind = 'factuur' AND status = 'definitief'
        AND sent_at IS NULL AND paid_at IS NULL AND credited_at IS NULL AND (data -> 'deposit') IS NOT NULL ORDER BY finalized_at, id LIMIT ?`, tenantId, limit),
    ]);
    const total = Number(counted.found);
    const items = rows.map((row) => ({ id: row.id, number: row.number, customer: row.customer_name, total: Number(row.total), error: row.send_error || '' }));
    return { total, items };
  }

  return { list, listAsync, countList, get, create, update, finalize, onFinalized, setPaid, credit, remove, exportList, markExported, nextNumber, workOrder, quote, depositsOf, depositDeducted, outstanding, outstandingMany, unsentDeposits, byShopOrders, markSent };
}

/**
 * Registreert de API-routes voor facturen (recht facturen).
 * @param {object} app De Express-app.
 * @param {object} ctx invoices, requireRight, requireJson, audit, settingsOf(req), loggedOf(tid, woId), articlesOf(tid), catalog(), sender (invoice-mail.js), shopOrders (shop-orders.js), mailConfigured(req), shopOf(req) en syncLimiter.
 * @returns {{ draftOnDone: Function }} draftOnDone(req, workOrderId): zet bij Gereed een conceptfactuur klaar (voor de werkorderroutes).
 */
function registerInvoiceRoutes(app, ctx) {
  const { invoices, requireRight, requireJson, audit, settingsOf, sender, shopOrders } = ctx;
  const syncLimiter = ctx.syncLimiter || ((req, res, next) => next());
  /**
   * Of de voorraad van een webshopfactuur al is afgeboekt doordat de voorraad naar de webshop gaat (shop-sync.js).
   * @param {object} req Het Express-verzoek.
   * @returns {boolean} True als de webshopvoorraad wordt bijgewerkt.
   */
  const shopStockSynced = (req) => {
    const shop = ctx.shopOf ? ctx.shopOf(req) : {};
    return Boolean(shop.push && shop.pushStock !== false && shop.mode === 'rest');
  };
  const requireInvoices = requireRight('facturen');
  /**
   * De actieve omgeving van het verzoek.
   * @param {object} req Het Express-verzoek.
   * @returns {string} Id van de tenant.
   */
  const tenantOf = (req) => req.tenantId || req.user.tenant_id;
  /**
   * De gecontroleerde factuurinstellingen van de omgeving.
   * @param {object} req Het Express-verzoek.
   * @returns {object} Instelling invoicing, opgeschoond.
   */
  const invoicingOf = (req) => Core.sanitizeSettings(settingsOf(req).get('invoicing'));
  /**
   * Stuurt het antwoord 404 "factuur niet gevonden".
   * @param {object} res Het Express-antwoord.
   * @returns {object} Het antwoord.
   */
  const notFound = (res) => res.status(404).json({ error: 'not_found', message: 'Factuur niet gevonden.' });
  /**
   * Stuurt een foutmelding uit de opslag (409 bij een conflict, anders 400).
   * @param {object} res Het Express-antwoord.
   * @param {{ status?: number, error: string, field?: string }} out De fout.
   * @returns {object} Het antwoord.
   */
  const fail = (res, out) => res.status(out.status || 400).json({ error: out.status === 409 ? 'conflict' : 'invalid', message: out.error, field: out.field });
  /**
   * Of de inhoud van een factuur een object is.
   * @param {*} data De inhoud uit het verzoek.
   * @returns {boolean} True bij een gewoon object.
   */
  const validData = (data) => data && typeof data === 'object' && !Array.isArray(data);

  app.get('/api/invoices', requireInvoices, async (req, res) => {
    const filters = { status: String(req.query.status || ''), from: String(req.query.from || ''), to: String(req.query.to || ''), workOrderId: String(req.query.workOrderId || ''), archive: archiveModeOf(req.query.archief) };
    const items = await invoices.listAsync(tenantOf(req), filters);
    // Laatste verstuurde betalingsherinnering erbij (alleen voor facturen over de vervaldatum, één query).
    const overdueIds = items.filter((invoice) => invoice.overdue).map((invoice) => invoice.id);
    const latest = ctx.paymentReminders && overdueIds.length ? ctx.paymentReminders.latestByInvoice(tenantOf(req), overdueIds) : new Map();
    // Staat er meer dan de lijst toont (hooguit LIST_LIMIT), dan weet de pagina dat het totaal groter is.
    const truncated = items.length >= LIST_LIMIT;
    const total = truncated ? await invoices.countList(tenantOf(req), filters) : items.length;
    res.json({ items: items.map((invoice) => (latest.has(invoice.id) ? { ...invoice, reminder: latest.get(invoice.id) } : invoice)), total, truncated: total > items.length });
  });

  // Instellingen en artikelen vóór /:id.
  app.get('/api/invoices/settings', requireInvoices, (req, res) => {
    // Zonder interne velden (kostprijs per uur): facturen hebben die niet nodig.
    const profile = withoutInternal(settingsOf(req).get('quoteProfile'));
    const shop = ctx.shopOf ? ctx.shopOf(req) : {};
    res.json({
      settings: invoicingOf(req), profile: profile, groups: Core.GROUPS, rates: Core.VAT_RATES, shopStatuses: Core.SHOP_STATUSES,
      mail: ctx.mailConfigured ? ctx.mailConfigured(req) : false,
      shop: { url: shop.url || '', rest: shop.mode === 'rest', stockSynced: shopStockSynced(req), orders: shopOrders ? shopOrders.status(tenantOf(req)) : null },
    });
  });

  app.put('/api/invoices/settings', requireJson, requireInvoices, (req, res) => {
    const value = Core.sanitizeSettings(req.body);
    // Bestellingen ophalen aangezet zonder datum: vanaf vandaag (oudere zijn al gefactureerd).
    if (value.shopOrders.enabled && !value.shopOrders.since) value.shopOrders.since = Core.today();
    try {
      settingsOf(req).update({ invoicing: value }, req.user.id);
    } catch (error) {
      // Alleen een ongeldige instelling is een 400 met de melding; een andere fout (database) wordt een 500 met foutcode.
      if (!error || error.name !== 'SettingsError') throw error;
      return res.status(400).json({ error: 'invalid_setting', field: error.field, message: error.message });
    }
    audit(req, 'instellingen_gewijzigd', { fields: ['invoicing'] });
    res.json({ settings: invoicingOf(req) });
  });

  app.get('/api/invoices/articles', requireInvoices, (req, res) => {
    res.json({ articles: ctx.articlesOf(tenantOf(req)) });
  });

  app.get('/api/invoices/export', requireInvoices, (req, res) => {
    const from = String(req.query.from || '');
    const to = String(req.query.to || '');
    if ((from && !Core.isDate(from)) || (to && !Core.isDate(to))) return res.status(400).json({ error: 'invalid_date', message: 'Ongeldige datum.' });
    const items = invoices.exportList(tenantOf(req), { from, to, onlyNew: req.query.new === '1' });
    res.json({ items, settings: invoicingOf(req), limit: EXPORT_LIMIT });
  });

  app.post('/api/invoices/export/mark', requireJson, requireInvoices, (req, res) => {
    const marked = invoices.markExported(tenantOf(req), req.body && req.body.ids);
    if (marked) audit(req, 'facturen_geexporteerd', { count: marked });
    res.json({ marked: marked });
  });

  // Webshopbestellingen nu ophalen (anders elke 10 minuten vanzelf).
  app.post('/api/invoices/shop-orders/sync', requireJson, requireInvoices, syncLimiter, async (req, res, next) => {
    if (!shopOrders) return res.status(404).json({ error: 'not_found', message: 'Niet beschikbaar.' });
    try {
      const out = await shopOrders.run(tenantOf(req), { user: req.user });
      if (out.skipped === 'disabled') return res.status(409).json({ error: 'disabled', message: 'Zet eerst het ophalen van webshopbestellingen aan (Instellingen).' });
      if (out.skipped === 'not_configured') return res.status(409).json({ error: 'not_configured', message: 'Er is geen webshop gekoppeld (Beheer → Integraties → Webshop).' });
      if (out.imported) audit(req, 'webshopbestellingen_gefactureerd', { count: out.imported });
      res.json({ ...out, status: shopOrders.status(tenantOf(req)) });
    } catch (error) {
      respondShopError(res, error, next);
    }
  });

  app.get('/api/invoices/:id', requireInvoices, (req, res) => {
    const invoice = invoices.get(tenantOf(req), req.params.id);
    if (!invoice) return notFound(res);
    res.json({ ...invoice, reminders: ctx.paymentReminders ? ctx.paymentReminders.forInvoice(tenantOf(req), invoice.id) : [] });
  });

  /**
   * Maakt een conceptfactuur uit een werkorder (uren, materiaal en offerteregels), zonder te controleren of er al een is.
   * @param {object} req Het verzoek (organisatie, gebruiker en instellingen).
   * @param {object} workOrder De werkorder (invoices.workOrder).
   * @param {{ skipEmpty?: boolean }} [options] skipEmpty: maak niets aan als er geen regels zijn.
   * @returns {{ created: object|null, built: object }} De conceptfactuur (null bij skipEmpty zonder regels) en de opbouw (met waarschuwingen).
   */
  const createDraftFromWorkOrder = (req, workOrder, { skipEmpty = false } = {}) => {
    const tenantId = tenantOf(req);
    const settings = invoicingOf(req);
    const quote = workOrder.quoteId ? invoices.quote(tenantId, workOrder.quoteId) : null;
    // Aanbetalingen van de offerte: de definitieve gaan van de factuur af, een concept krijgt een waarschuwing (anders zou de klant dubbel betalen).
    const alreadyDeducted = quote ? invoices.depositDeducted(tenantId, quote.id) : false;
    const deposits = quote && !alreadyDeducted ? invoices.depositsOf(tenantId, quote.id) : [];
    const language = quote && quote.data && quote.data.language;
    const built = Core.fromWorkOrder(workOrder, {
      quote, logged: ctx.loggedOf(tenantId, workOrder.id), articles: ctx.articlesOf(tenantId), catalog: ctx.catalog(),
      hourlyRate: settingsOf(req).get('quoteProfile').hourlyRate, settings,
      deposits: deposits.filter((deposit) => deposit.status !== 'concept'),
      text: (key, values) => DocText.text(language, key, values),
    });
    if (alreadyDeducted) built.warnings.push('De aanbetaling is al afgetrokken van een eerdere factuur van deze offerte; ze wordt hier niet nog een keer afgetrokken.');
    if (deposits.some((candidate) => candidate.status === 'concept')) {
      built.warnings.push('De aanbetalingsfactuur van de offerte is nog een concept: maak die eerst definitief, anders wordt hij niet van deze factuur afgetrokken.');
    }
    if (skipEmpty && !(built.data.lines || []).length) return { created: null, built };
    const created = invoices.create(tenantId, req.user, built.data, settings, { workOrderId: workOrder.id, quoteId: quote ? quote.id : null, customerId: (quote && quote.customerId) || workOrder.customerId || null });
    return { created, built };
  };

  /**
   * Zet bij Gereed een conceptfactuur klaar (instelling `draftOnDone`, standaard aan): alleen als de werkorder nog geen
   * factuur heeft en er regels zijn. Een concept, nooit definitief of verstuurd. Een fout hier houdt het opslaan van de werkorder niet tegen.
   * Bewust zonder recht `facturen`: de uitvoerder die Gereed meldt heeft dat meestal niet, en het resultaat is alleen een concept dat de
   * facturist controleert. Niets bij een uitgezette module Facturen. Controle en aanmaken lopen zonder `await` in één synchrone
   * aanroep (één proces), dus twee gelijktijdige verzoeken maken niet allebei een concept.
   * @param {object} req Het verzoek van de medewerker die de werkorder op Gereed zette.
   * @param {string} workOrderId Id van de werkorder.
   * @returns {object|null} De conceptfactuur, of null als er niets is aangemaakt.
   */
  const draftOnDone = (req, workOrderId) => {
    const tenantId = tenantOf(req);
    if (!invoicingOf(req).draftOnDone || (ctx.invoicesEnabled && !ctx.invoicesEnabled(tenantId))) return null;
    const workOrder = invoices.workOrder(tenantId, String(workOrderId));
    if (!workOrder || invoices.list(tenantId, { workOrderId: workOrder.id }).some((candidate) => candidate.kind === 'factuur')) return null;
    const { created } = createDraftFromWorkOrder(req, workOrder, { skipEmpty: true });
    if (!created) return null;
    audit(req, 'factuur_concept_bij_gereed', { invoiceId: created.id, workOrderId: workOrder.id });
    return created;
  };

  // Nieuw: { workOrderId } (uit de werkorder; force = ook als er al een is) of { data }.
  app.post('/api/invoices', requireJson, requireInvoices, requireVerifiedAddress(ctx.addressGuard, (req) => (req.body?.workOrderId ? '' : req.body?.data?.customer?.address)), (req, res) => {
    const body = req.body || {};
    const tenantId = tenantOf(req);
    const settings = invoicingOf(req);
    if (body.workOrderId) {
      const workOrder = invoices.workOrder(tenantId, String(body.workOrderId));
      if (!workOrder) return res.status(404).json({ error: 'not_found', message: 'Werkorder niet gevonden.' });
      const existing = invoices.list(tenantId, { workOrderId: workOrder.id }).filter((candidate) => candidate.kind === 'factuur');
      if (existing.length && !body.force) {
        return res.status(409).json({ error: 'exists', message: `Voor deze werkorder bestaat al factuur ${existing[0].number || '(concept)'}.`, invoiceId: existing[0].id });
      }
      const { created, built } = createDraftFromWorkOrder(req, workOrder);
      audit(req, 'factuur_aangemaakt', { invoiceId: created.id, workOrderId: workOrder.id });
      return res.status(201).json({ ...created, warnings: built.warnings });
    }
    if (body.data !== undefined && !validData(body.data)) return res.status(400).json({ error: 'invalid_invoice', message: 'Ongeldige factuur.' });
    const invoice = invoices.create(tenantId, req.user, body.data || {}, settings);
    audit(req, 'factuur_aangemaakt', { invoiceId: invoice.id });
    res.status(201).json(invoice);
  });

  app.put('/api/invoices/:id', requireJson, requireInvoices, requireVerifiedAddress(ctx.addressGuard, (req) => req.body?.data?.customer?.address, (req) => () => invoices.get(tenantOf(req), req.params.id)?.data?.customer?.address), (req, res) => {
    if (!validData(req.body && req.body.data)) return res.status(400).json({ error: 'invalid_invoice', message: 'Ongeldige factuur.' });
    const out = invoices.update(tenantOf(req), req.params.id, req.body.data, invoicingOf(req));
    if (!out) return notFound(res);
    if (out.locked) return res.status(409).json({ error: 'locked', message: 'Een definitieve factuur kan niet meer veranderen; maak een creditfactuur.' });
    res.json(out);
  });

  app.post('/api/invoices/:id/finalize', requireJson, requireInvoices, async (req, res) => {
    const out = invoices.finalize(tenantOf(req), req.user, req.params.id, invoicingOf(req), { skipStock: shopStockSynced(req) });
    if (!out) return notFound(res);
    if (out.error) return fail(res, out);
    audit(req, 'factuur_definitief', { invoiceId: out.invoice.id, number: out.invoice.number, total: out.invoice.total });
    // Automatisch versturen (instelling); mislukt dat, dan staat dat op de factuur.
    const mail = sender ? await sender.autoSend(tenantOf(req), out.invoice.id) : { sent: false };
    if (mail.sent) audit(req, 'factuur_verstuurd', { invoiceId: out.invoice.id, number: out.invoice.number, auto: true });
    res.json({ ...invoices.get(tenantOf(req), out.invoice.id), autoSent: mail.sent });
  });

  // De factuur als PDF (dezelfde als de bijlage van de e-mail).
  app.get('/api/invoices/:id/pdf', requireInvoices, (req, res) => {
    const invoice = invoices.get(tenantOf(req), req.params.id);
    if (!invoice || !sender) return notFound(res);
    const pdf = sender.pdfOf(tenantOf(req), invoice);
    const name = invoiceFileName(invoice);
    res.set({
      'Content-Type': 'application/pdf', 'Cache-Control': 'private, no-store',
      'Content-Disposition': `${req.query.download === '1' ? 'attachment' : 'inline'}; filename="${name}"; filename*=UTF-8''${encodeURIComponent(name)}`,
    });
    res.send(pdf);
  });

  // Voorstel voor de e-mail (adres, onderwerp, tekst uit de instellingen).
  app.get('/api/invoices/:id/mail', requireInvoices, (req, res) => {
    const invoice = invoices.get(tenantOf(req), req.params.id);
    if (!invoice || !sender) return notFound(res);
    res.json({ ...sender.draft(tenantOf(req), invoice), configured: ctx.mailConfigured ? ctx.mailConfigured(req) : false });
  });

  // Versturen per e-mail met de PDF als bijlage.
  /** Hoeveel losse mails per uur een gebruiker via deze route mag versturen (de bulkroute heeft een eigen limiet). */
  const invoiceSendLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 30, keyFn: (req) => `invoiceSendLimiter:${req.user.tenant_id}|${req.user.id}` });
  app.post('/api/invoices/:id/send', requireJson, requireInvoices, invoiceSendLimiter, async (req, res) => {
    if (!sender) return notFound(res);
    const body = req.body || {};
    const to = String(body.to || '').split(/[,;\s]+/).filter(Boolean);
    if (!to.length || to.length > 5 || !to.every(validEmail)) return res.status(400).json({ error: 'invalid_to', message: 'Vul een of meer geldige e-mailadressen in.' });
    try {
      const invoice = await sender.send(tenantOf(req), req.params.id, {
        to, subject: typeof body.subject === 'string' ? body.subject : '', message: typeof body.message === 'string' ? body.message : '', bcc: copyTo(req.user),
      });
      audit(req, 'factuur_verstuurd', { invoiceId: invoice.id, number: invoice.number, recipients: to.length });
      res.json(invoice);
    } catch (error) {
      if (error.code === 'not_found') return notFound(res);
      const status = { not_final: 409, not_configured: 409, invalid_to: 400, send_failed: 502 }[error.code];
      if (!status) throw error;
      withCause(res, error.cause || error).status(status).json({ error: error.code, message: error.message });
    }
  });

  app.post('/api/invoices/:id/paid', requireJson, requireInvoices, (req, res) => {
    const paid = Boolean(req.body && req.body.paid !== false);
    const out = invoices.setPaid(tenantOf(req), req.params.id, paid, req.body && req.body.date, { confirmOnline: Boolean(req.body && req.body.confirm === true) });
    if (!out) return notFound(res);
    if (out.code === 'confirm_required') return res.status(409).json({ error: 'confirm_required', message: out.error });
    if (out.error) return fail(res, out);
    if (out.changed) {
      audit(req, paid ? 'factuur_betaald' : 'factuur_onbetaald', {
        invoiceId: out.invoice.id, number: out.invoice.number, ...(paid ? { date: String(out.invoice.paidAt || '').slice(0, 10) } : { onlineBetaald: Boolean(req.body && req.body.confirm === true) }),
      });
    }
    res.json(out.invoice);
  });

  app.post('/api/invoices/:id/credit', requireJson, requireInvoices, (req, res) => {
    const out = invoices.credit(tenantOf(req), req.user, req.params.id, invoicingOf(req));
    if (!out) return notFound(res);
    if (out.error) return fail(res, out);
    if (!out.existing) audit(req, 'creditfactuur_aangemaakt', { invoiceId: out.invoice.id, creditOf: req.params.id });
    res.status(out.existing ? 200 : 201).json(out.invoice);
  });

  app.delete('/api/invoices/:id', requireInvoices, (req, res) => {
    const out = invoices.remove(tenantOf(req), req.params.id);
    if (!out) return notFound(res);
    if (out.error) return fail(res, out);
    audit(req, 'factuur_verwijderd', { invoiceId: req.params.id });
    res.json(out);
  });

  return { draftOnDone };
}

module.exports = { createInvoiceStore, registerInvoiceRoutes, sanitizeInvoicing: Core.sanitizeSettings };
