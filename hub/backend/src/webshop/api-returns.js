// Retouren in de webshop via de webshop-API van de nieuwe stack (ADR 0057, 0091): dezelfde functies die de shop van de
// retouropslag gebruikt (web-returns.js: listForOrder, eligibility, request, get, withdraw), maar de retouren staan in de API.
// De toegang (eigen klant of gasttoken) komt van de bestelling uit accessOf (api-web-orders.js); zonder die bestelling geeft
// de adapter niets. Een API-retour is in de vorm van de oude retour omgezet, zodat het blok Retourneren gelijk blijft.

// @ts-check
const { STATUSES, REASONS, RETURN_DAYS } = require('./web-returns');

/** Het label van een deels goedgekeurde retour (zoals web-returns.js). */
const PARTIAL_LABEL = 'Deels goedgekeurd';
/** Een retour-id (uuid). */
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
/** Geen retouren en niets terug te sturen (zonder toegang of bij een storing). */
const EMPTY = Object.freeze({ eligibility: Object.freeze({ shipped: false, open: false, until: null, lines: [] }), returns: [] });
/** Meldingen bij een weigering van de API, per foutcode, in de woorden van de oude shop. */
const REFUSALS = {
  not_shipped: 'Een retour kan pas als de bestelling is verzonden.',
  period_over: `Een retour moet binnen ${RETURN_DAYS} dagen na verzending worden aangevraagd.`,
  no_lines: 'Kies minstens één artikel om terug te sturen.',
  wrong_status: 'Deze retour kan niet meer worden ingetrokken.',
  return_not_found: 'Retour niet gevonden.',
  order_not_found: 'Bestelling niet gevonden.',
};

/**
 * Zet een retour uit de API (ReturnData) om naar de vorm van web-returns.js.
 * @param {object} record De retour uit de API.
 * @returns {object} De retour zoals het blok Retourneren hem kent.
 */
function returnFromApi(record) {
  const apiLines = Array.isArray(record.lines) ? record.lines : [];
  const asked = apiLines.map((line) => ({ code: String(line.code || ''), name: String(line.name || ''), unit: String(line.unit || ''), qty: Number(line.requested_qty) || 0 }));
  const approved = apiLines.map((line) => ({ code: String(line.code || ''), name: String(line.name || ''), unit: String(line.unit || ''), qty: line.qty === null || line.qty === undefined ? Number(line.requested_qty) || 0 : Number(line.qty) }));
  const partial = approved.some((line, index) => line.qty < asked[index].qty);
  const declined = partial ? asked.map((line, index) => ({ ...line, qty: line.qty - approved[index].qty })).filter((line) => line.qty > 0) : [];
  return {
    id: record.id, orderId: record.order_id, userId: null, number: record.number, status: record.status,
    statusLabel: partial && record.status === 'goedgekeurd' ? PARTIAL_LABEL : STATUSES[record.status] || record.status,
    createdAt: record.created_at, updatedAt: record.decided_at || record.created_at,
    lines: partial ? approved.filter((line) => line.qty > 0) : approved, requested: partial ? asked : null, declined, partial,
    reason: record.reason, reasonLabel: REASONS[record.reason] || '', note: record.note || '', decisionNote: record.decision_note || '', credit: null,
  };
}

/**
 * De retourfuncties van de shop op de API (vervangt web-returns.js in de shop).
 * @param {{ api: { request: Function } }} deps De verbinding met de webshop-API (shop-api.js).
 * @returns {{ listForOrder: Function, eligibility: Function, request: Function, get: Function, withdraw: Function }} De functies.
 */
function createApiReturns({ api }) {
  /** Het laatste antwoord per bestelling, binnen één verzoek: lijst en mogelijkheden komen uit dezelfde aanroep. */
  const overviews = new WeakMap();

  /**
   * De pad- en kopgegevens van de toegang van een bestelling.
   * @param {object} order De bestelling (met apiAccess, zie api-web-orders.js).
   * @returns {{ query: string, body: object, guestToken: ?string }} Query, body-velden en gasttoken.
   */
  const accessOf = (order) => {
    const access = (order && order.apiAccess) || {};
    return {
      query: access.customerId ? `?customer_id=${encodeURIComponent(access.customerId)}` : '',
      body: access.customerId ? { customer_id: access.customerId } : {},
      guestToken: access.guestToken || null,
    };
  };

  /**
   * Haalt de retouren en de mogelijkheden van een bestelling op (één keer per bestelling-object).
   * @param {object} order De bestelling met toegang.
   * @returns {Promise<{ eligibility: object, returns: object[] }>} Het antwoord van de API.
   */
  const overviewOf = (order) => {
    if (!order || !order.apiAccess) return Promise.resolve(EMPTY);
    if (!overviews.has(order)) {
      const access = accessOf(order);
      overviews.set(order, api.request('GET', `shop/orders/${order.id}/returns${access.query}`, { guestToken: access.guestToken || undefined }).then(({ status, data }) => {
        // Een storing laat de bestelpagina staan, alleen zonder blok Retourneren.
        if (status !== 200) { console.error(`Retouren ophalen bij de webshop-API mislukt (status ${status}).`); return EMPTY; }
        return { eligibility: data.eligibility || {}, returns: Array.isArray(data.returns) ? data.returns : [] };
      }, (error) => { console.error(`Retouren ophalen bij de webshop-API mislukt: ${error.message}`); return EMPTY; }));
    }
    return overviews.get(order);
  };

  /**
   * Een weigering van de API als foutmelding.
   * @param {number} status De status.
   * @param {object} data Het antwoord.
   * @param {string} fallback De melding als de API er geen geeft.
   * @returns {{ error: string, status: number }} De fout.
   */
  const refusal = (status, data, fallback) => ({ error: REFUSALS[data && data.code] || String((data && data.message) || fallback), status: status >= 400 && status < 600 ? status : 400 });

  return {
    /**
     * De retouren van één bestelling, oudste eerst.
     * @param {string} tenantId Id van de omgeving (niet gebruikt: de API kent één organisatie).
     * @param {string} orderId Id van de bestelling.
     * @param {object} order De bestelling met toegang (uit accessOf).
     * @returns {Promise<object[]>} De retouren.
     */
    async listForOrder(tenantId, orderId, order) {
      if (!order || order.id !== orderId) return [];
      return (await overviewOf(order)).returns.map(returnFromApi);
    },
    /**
     * Of er voor de bestelling nog een retour kan worden aangevraagd en wat er terug kan.
     * @param {string} tenantId Id van de omgeving.
     * @param {object} order De bestelling met toegang.
     * @returns {Promise<{ shipped: boolean, open: boolean, until: ?string, lines: object[] }>} Zoals web-returns.js eligibility.
     */
    async eligibility(tenantId, order) {
      const found = (await overviewOf(order)).eligibility;
      const lines = (Array.isArray(found.lines) ? found.lines : []).map((line) => ({ lineId: line.line_id, code: String(line.code || ''), name: String(line.name || ''), unit: String(line.unit || ''), qty: Number(line.returnable) || 0 }));
      return { shipped: Boolean(found.shipped), open: Boolean(found.open), until: found.until || null, lines };
    },
    /**
     * Vraagt een retour aan, met dezelfde controles en meldingen als de oude shop; de API controleert opnieuw.
     * @param {string} tenantId Id van de omgeving.
     * @param {object} user De klant of gast (niet gebruikt: de toegang zit in de bestelling).
     * @param {string} orderId Id van de bestelling.
     * @param {{ lines?: { code: string, qty: * }[], reason?: string, note?: string }} raw De gekozen regels, de reden en een toelichting.
     * @param {object} order De bestelling met toegang.
     * @returns {Promise<{ return?: object, error?: string, status?: number }>} De aangevraagde retour of een foutmelding.
     */
    async request(tenantId, user, orderId, raw, order) {
      if (!order || order.id !== String(orderId)) return { error: 'Bestelling niet gevonden.', status: 404 };
      const eligible = await this.eligibility(tenantId, order);
      if (!eligible.shipped) return { error: REFUSALS.not_shipped, status: 409 };
      if (!eligible.open) return { error: REFUSALS.period_over, status: 409 };
      const reason = REASONS[raw && raw.reason] ? raw.reason : null;
      if (!reason) return { error: 'Kies een reden voor de retour.', status: 400 };
      const wanted = new Map();
      for (const entry of Array.isArray(raw && raw.lines) ? raw.lines : []) {
        const qty = Math.floor(Number(entry && entry.qty));
        if (!(qty > 0)) continue;
        wanted.set(String(entry.code || ''), (wanted.get(String(entry.code || '')) || 0) + qty);
      }
      if (!wanted.size) return { error: REFUSALS.no_lines, status: 400 };
      const lines = [];
      for (const [code, qty] of wanted) {
        // Komt een code op meer regels voor, dan gaat het aantal over die regels, in volgorde.
        const available = eligible.lines.filter((line) => line.code === code);
        const total = available.reduce((sum, line) => sum + line.qty, 0);
        if (!available.length) return { error: `Artikel ${code} kan niet (meer) terug.`, status: 409 };
        if (qty > total) return { error: `Van ${available[0].name} kunnen nog ${total} terug.`, status: 409 };
        let left = qty;
        for (const line of available) {
          const part = Math.min(left, line.qty);
          if (part > 0) lines.push({ line_id: line.lineId, qty: part });
          left -= part;
        }
      }
      overviews.delete(order);
      const access = accessOf(order);
      const note = String((raw && raw.note) || '').replace(/[\u0000-\u001f\u007f]+/g, ' ').trim().slice(0, 1000);
      const { status, data } = await api.request('POST', `shop/orders/${order.id}/returns`, { body: { ...access.body, lines, reason, note: note || null }, guestToken: access.guestToken || undefined });
      if (status !== 201) return refusal(status, data, 'De retour kon niet worden aangevraagd.');
      return { return: returnFromApi(data.return) };
    },
    /**
     * Leest één retour van de bestelling.
     * @param {string} tenantId Id van de omgeving.
     * @param {string} id Id van de retour.
     * @param {object} order De bestelling met toegang.
     * @returns {Promise<?object>} De retour, of null.
     */
    async get(tenantId, id, order) {
      if (!UUID.test(String(id)) || !order) return null;
      const found = (await overviewOf(order)).returns.find((record) => record.id === String(id));
      return found ? returnFromApi(found) : null;
    },
    /**
     * Trekt een aangevraagde retour in.
     * @param {string} tenantId Id van de omgeving.
     * @param {object} user De klant of gast (niet gebruikt).
     * @param {string} id Id van de retour.
     * @param {object} order De bestelling met toegang.
     * @returns {Promise<{ return?: object, error?: string, status?: number }>} De ingetrokken retour of een foutmelding.
     */
    async withdraw(tenantId, user, id, order) {
      if (!UUID.test(String(id)) || !order) return { error: 'Retour niet gevonden.', status: 404 };
      overviews.delete(order);
      const access = accessOf(order);
      const { status, data } = await api.request('POST', `shop/orders/${order.id}/returns/${id}/withdraw`, { body: access.body, guestToken: access.guestToken || undefined });
      if (status !== 200) return refusal(status, data, 'De retour kon niet worden ingetrokken.');
      return { return: returnFromApi(data.return) };
    },
  };
}

module.exports = { createApiReturns, returnFromApi };
