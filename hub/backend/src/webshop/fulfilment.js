// @ts-check
// Leverstatus van webshopbestellingen (punt 15, backorders en deelleveringen): per orderregel besteld, geleverd, nu leverbaar
// en backorder, plus de verwachte leverdatum uit de openstaande inkooporders. De voorraad wordt eerst-besteld-eerst-geleverd
// (FIFO) over de open bestellingen verdeeld: de oudste bestelling krijgt als eerste wat er fysiek ligt. Alles wordt berekend
// uit de huidige voorraad en reserveringen; er staat niets extra in de database.

/**
 * Rondt een aantal af op drie decimalen (buis per meter).
 * @param {*} value Het aantal.
 * @returns {number} Het afgeronde aantal.
 */
const round3 = (value) => Math.round((Number(value) || 0) * 1000) / 1000;

/**
 * Het aantal basiseenheden dat één eenheid van een bestelregel van de voorraad vraagt.
 * @param {{ stockPer?: number }} line De orderregel.
 * @returns {number} De factor (1 voor de basiseenheid).
 */
const factorOf = (line) => (Number(line.stockPer) > 1 ? Number(line.stockPer) : 1);

/**
 * Het nog te leveren aantal van een regel (besteld min al geleverd).
 * @param {{ qty: number, shippedQty?: number }} line De orderregel.
 * @returns {number} Het aantal, nooit negatief.
 */
function remainingOf(line) {
  return Math.max(0, round3((Number(line.qty) || 0) - (Number(line.shippedQty) || 0)));
}

/**
 * Verdeelt de fysieke voorraad van één artikel over de bestellingen die erop wachten, de oudste eerst.
 * @param {number} pool De vrije fysieke voorraad (basiseenheid).
 * @param {{ orderId: string, qty: number }[]} queue De vraag per bestelling in volgorde van voorrang (basiseenheid).
 * @returns {Map<string, number>} Per bestelling wat er nu geleverd kan worden (basiseenheid).
 */
function allocate(pool, queue) {
  const given = new Map();
  let left = Math.max(0, pool);
  for (const entry of queue) {
    const take = Math.min(entry.qty, left);
    given.set(entry.orderId, round3((given.get(entry.orderId) || 0) + take));
    left = round3(left - take);
  }
  return given;
}

/**
 * Wijst de verwachte levering (inkoop) toe aan de bestellingen met een tekort, de oudste eerst.
 * @param {{ date: string, qty: number }[]} incoming De openstaande inkoopregels, op datum (zonder datum onderaan).
 * @param {{ orderId: string, qty: number }[]} shortages Het tekort per bestelling in volgorde van voorrang (basiseenheid).
 * @returns {Map<string, string>} Per bestelling de datum waarop het hele tekort gedekt is (leeg = onbekend of niet gedekt).
 */
function assignExpected(incoming, shortages) {
  const result = new Map();
  let cumulative = 0;
  for (const entry of shortages) {
    cumulative = round3(cumulative + entry.qty);
    let covered = null;
    let total = 0;
    for (const arrival of incoming) {
      total = round3(total + arrival.qty);
      if (total >= cumulative) { covered = arrival; break; }
    }
    result.set(entry.orderId, covered ? covered.date : '');
  }
  return result;
}

/**
 * Maakt de berekening van de leverstatus.
 * @param {object} db De database.
 * @returns {{ plan: Function, planAsync: Function }} De functies.
 */
function createFulfilment(db) {
  /**
   * Maakt een query klaar.
   * @param {string} sql De query.
   * @returns {object} De voorbereide query.
   */
  const prepare = (sql) => db.prepare(sql);

  /**
   * De vier queries voor één groep artikelen (voorraad, reserveringen van werkorders, reserveringen van bestellingen en openstaande inkoop).
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} chunk Hoogstens 200 artikel-id's.
   * @returns {{ sql: string, params: any[] }[]} De queries, in vaste volgorde.
   */
  function chunkQueries(tenantId, chunk) {
    const marks = chunk.map(() => '?').join(', ');
    return [
      { sql: `SELECT id, on_hand, stock_managed FROM stock_items WHERE tenant_id = ? AND id IN (${marks})`, params: [tenantId, ...chunk] },
      { sql: `SELECT item_id, SUM(qty) AS qty FROM stock_reservations WHERE tenant_id = ? AND item_id IN (${marks}) AND web_order_id IS NULL GROUP BY item_id`, params: [tenantId, ...chunk] },
      { sql: `SELECT r.item_id, r.qty, r.web_order_id, o.created_at, o.number FROM stock_reservations r
        JOIN web_orders o ON o.tenant_id = r.tenant_id AND o.id = r.web_order_id
        WHERE r.tenant_id = ? AND r.item_id IN (${marks}) AND r.web_order_id IS NOT NULL AND o.status = 'nieuw'`, params: [tenantId, ...chunk] },
      { sql: `SELECT l.item_id, l.qty, l.received_qty, p.expected_date FROM purchase_order_lines l
        JOIN purchase_orders p ON p.tenant_id = l.tenant_id AND p.id = l.order_id
        WHERE l.tenant_id = ? AND l.item_id IN (${marks}) AND p.status IN ('besteld', 'deels_ontvangen')`, params: [tenantId, ...chunk] },
    ];
  }

  /**
   * Verwerkt de rijen van één groep artikelen in de verzamelde gegevens.
   * @param {{ items: Map<string, object>, workOrderReserved: Map<string, number>, queues: Map<string, object[]>, incoming: Map<string, object[]> }} state De verzamelde gegevens.
   * @param {object[][]} rowSets De rijen van de vier queries uit `chunkQueries`.
   * @returns {void}
   */
  function absorb(state, rowSets) {
    const [itemRows, reservedRows, reservations, lines] = rowSets;
    for (const row of itemRows) {
      state.items.set(String(row.id), { onHand: Number(row.on_hand) || 0, managed: row.stock_managed === undefined || row.stock_managed === null || Boolean(Number(row.stock_managed)) });
    }
    for (const row of reservedRows) state.workOrderReserved.set(String(row.item_id), Number(row.qty) || 0);
    for (const row of reservations) {
      const queue = state.queues.get(String(row.item_id)) || [];
      queue.push({ orderId: String(row.web_order_id), qty: Number(row.qty) || 0, createdAt: row.created_at, number: row.number });
      state.queues.set(String(row.item_id), queue);
    }
    for (const row of lines) {
      const open = round3((Number(row.qty) || 0) - (Number(row.received_qty) || 0));
      if (open <= 0) continue;
      const list = state.incoming.get(String(row.item_id)) || [];
      list.push({ date: String(row.expected_date || ''), qty: open });
      state.incoming.set(String(row.item_id), list);
    }
  }

  /**
   * Rondt het verzamelen af: de vrije voorraad per artikel en de inkoop op datum.
   * @param {{ items: Map<string, any>, workOrderReserved: Map<string, number>, queues: Map<string, object[]>, incoming: Map<string, object[]> }} state De verzamelde gegevens.
   * @returns {{ items: Map<string, any>, queues: Map<string, object[]>, incoming: Map<string, object[]> }} De gegevens per artikel.
   */
  function finish(state) {
    for (const [itemId, item] of state.items) item.pool = Math.max(0, round3(item.onHand - (state.workOrderReserved.get(itemId) || 0)));
    for (const list of state.incoming.values()) list.sort((left, right) => (left.date && !right.date ? -1 : !left.date && right.date ? 1 : left.date.localeCompare(right.date)));
    return { items: state.items, queues: state.queues, incoming: state.incoming };
  }

  /**
   * Een leeg verzamelrecord.
   * @returns {{ items: Map<string, any>, workOrderReserved: Map<string, number>, queues: Map<string, object[]>, incoming: Map<string, object[]> }} Lege kaarten.
   */
  const emptyState = () => ({ items: new Map(), workOrderReserved: new Map(), queues: new Map(), incoming: new Map() });

  /**
   * Leest per artikel de fysieke voorraad, de reserveringen en de openstaande inkoop (synchroon). Vier queries per 200 artikelen.
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} itemIds De artikelen.
   * @returns {{ items: Map<string, object>, queues: Map<string, object[]>, incoming: Map<string, object[]> }} De gegevens per artikel.
   */
  function load(tenantId, itemIds) {
    const state = emptyState();
    for (let start = 0; start < itemIds.length; start += 200) {
      absorb(state, chunkQueries(tenantId, itemIds.slice(start, start + 200)).map((query) => prepare(query.sql).all(...query.params)));
    }
    return finish(state);
  }

  /**
   * Zoals `load`, maar via de pool zodat de hoofdthread vrij blijft (de vier queries per groep lopen naast elkaar).
   * @param {string} tenantId Id van de omgeving.
   * @param {string[]} itemIds De artikelen.
   * @returns {Promise<{ items: Map<string, object>, queues: Map<string, object[]>, incoming: Map<string, object[]> }>} De gegevens per artikel.
   */
  async function loadAsync(tenantId, itemIds) {
    const state = emptyState();
    for (let start = 0; start < itemIds.length; start += 200) {
      absorb(state, await Promise.all(chunkQueries(tenantId, itemIds.slice(start, start + 200)).map((query) => db.async.all(query.sql, ...query.params))));
    }
    return finish(state);
  }

  /**
   * Berekent van open bestellingen per regel wat er nu geleverd kan worden en wat op backorder staat.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ id: string, number: string, createdAt: string, status: string, lines: object[], allowPartial?: boolean }[]} orders De bestellingen (regels met itemId, qty, shippedQty, stockPer).
   * @returns {Map<string, { lines: object[], canShip: boolean, complete: boolean, backorder: boolean }>} Per bestelling-id de leverstatus: per regel
   *   { index, ordered, shipped, remaining, ready, backorder, expected }; `complete` = alles wat nog moet kan nu mee, `canShip` = er mag nu iets
   *   verzonden worden (alles, of bij toegestane deellevering een deel), `backorder` = er blijft iets achter.
   */
  function plan(tenantId, orders) {
    const itemIds = itemIdsOf(orders);
    return planFrom(orders, itemIds, itemIds.length ? load(tenantId, itemIds) : finish(emptyState()));
  }

  /**
   * Zoals `plan`, maar de voorraadgegevens komen via de pool.
   * @param {string} tenantId Id van de omgeving.
   * @param {{ id: string, number: string, createdAt: string, status: string, lines: object[], allowPartial?: boolean }[]} orders De bestellingen.
   * @returns {Promise<Map<string, { lines: object[], canShip: boolean, complete: boolean, backorder: boolean }>>} Per bestelling-id de leverstatus.
   */
  async function planAsync(tenantId, orders) {
    const itemIds = itemIdsOf(orders);
    return planFrom(orders, itemIds, itemIds.length ? await loadAsync(tenantId, itemIds) : finish(emptyState()));
  }

  /**
   * De artikelen waar nog iets van geleverd moet worden.
   * @param {{ lines: object[] }[]} orders De bestellingen.
   * @returns {string[]} De unieke artikel-id's.
   */
  const itemIdsOf = (orders) => [...new Set(orders.flatMap((order) => (order.lines || []).filter((line) => line.itemId && remainingOf(line) > 0).map((line) => String(line.itemId))))];

  /**
   * De verdeling van voorraad over de bestellingen, uit de al gelezen gegevens.
   * @param {{ id: string, number: string, createdAt: string, lines: object[], allowPartial?: boolean }[]} orders De bestellingen.
   * @param {string[]} itemIds De artikelen van `itemIdsOf`.
   * @param {{ items: Map<string, any>, queues: Map<string, any[]>, incoming: Map<string, any[]> }} data De gegevens van `load`.
   * @returns {Map<string, { lines: object[], canShip: boolean, complete: boolean, backorder: boolean }>} Per bestelling-id de leverstatus.
   */
  function planFrom(orders, itemIds, data) {
    const result = new Map();
    // Per artikel: de volgorde van voorrang. Bestellingen met een reservering gaan voor, de rest (vrijgegeven reservering) sluit achteraan aan.
    const allocated = new Map();
    const shortage = new Map();
    for (const itemId of itemIds) {
      const item = data.items.get(itemId);
      if (!item || !item.managed) continue;
      const queue = (data.queues.get(itemId) || []).slice();
      const queued = new Set(queue.map((entry) => entry.orderId));
      for (const order of orders) {
        if (queued.has(order.id)) continue;
        const need = round3((order.lines || []).filter((line) => String(line.itemId) === itemId).reduce((sum, line) => sum + remainingOf(line) * factorOf(line), 0));
        if (need > 0) queue.push({ orderId: order.id, qty: need, createdAt: order.createdAt, number: order.number, late: true });
      }
      queue.sort((left, right) => (Number(Boolean(left.late)) - Number(Boolean(right.late))) || String(left.createdAt).localeCompare(String(right.createdAt)) || String(left.number).localeCompare(String(right.number)));
      const given = allocate(item.pool, queue);
      allocated.set(itemId, given);
      const short = queue.map((entry) => ({ orderId: entry.orderId, qty: round3(entry.qty - (given.get(entry.orderId) || 0)) })).filter((entry) => entry.qty > 0);
      shortage.set(itemId, assignExpected(data.incoming.get(itemId) || [], short));
    }
    for (const order of orders) {
      // Per artikel krijgen de regels van deze bestelling achter elkaar wat er voor de bestelling is toegewezen.
      const left = new Map();
      for (const itemId of itemIds) if (allocated.has(itemId) && allocated.get(itemId).has(order.id)) left.set(itemId, allocated.get(itemId).get(order.id));
      const lines = (order.lines || []).map((line, index) => {
        const remaining = remainingOf(line);
        const base = { index, ordered: Number(line.qty) || 0, shipped: Number(line.shippedQty) || 0, remaining };
        const itemId = String(line.itemId || '');
        const item = data.items.get(itemId);
        // Vrije regels en artikelen zonder voorraadbeheer zijn altijd leverbaar.
        if (!remaining || !itemId || !item || !item.managed) return { ...base, ready: remaining, backorder: 0, expected: '' };
        const factor = factorOf(line);
        const available = left.get(itemId) || 0;
        const ready = Math.min(remaining, factor > 1 ? Math.floor(available / factor) : round3(available));
        left.set(itemId, round3(available - ready * factor));
        const backorder = round3(remaining - ready);
        return { ...base, ready, backorder, expected: backorder > 0 && shortage.has(itemId) ? shortage.get(itemId).get(order.id) || '' : '' };
      });
      const open = lines.filter((entry) => entry.remaining > 0);
      const complete = open.every((entry) => entry.backorder === 0);
      const backorder = open.some((entry) => entry.backorder > 0);
      const canShip = open.length > 0 && (complete || (order.allowPartial !== false && open.some((entry) => entry.ready > 0)));
      result.set(order.id, { lines, canShip, complete, backorder });
    }
    return result;
  }

  return { plan, planAsync };
}

module.exports = { createFulfilment, remainingOf, allocate, assignExpected, factorOf };
