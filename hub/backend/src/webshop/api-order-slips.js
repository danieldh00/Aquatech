// De eigen pakbon van een klant bij een dropshippingbestelling als de shop op de webshop-API draait (ADR 0093): dezelfde functies
// als order-slips.js (save, read) die de shop gebruikt, maar opgeslagen in de API. De shop controleert en herbouwt de PDF eerst zelf
// (inspectSlip in order-slips.js); de API controleert hem nog een keer, versleutelt hem en geeft hem aan de orderpick-app.

// @ts-check

/** Een bestellings- of klant-id (uuid). */
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;

/** Meldingen bij een weigering van de API, per foutcode. */
const REFUSALS = {
  not_dropshipping: 'Dit is geen dropshippingbestelling.',
  slip_locked: 'Deze bestelling is al in behandeling of de pakbon is al afgedrukt; de pakbon kan niet meer worden gewijzigd.',
  slip_size: 'De pakbon is te groot (hoogstens 2 MB).',
  slip_invalid: 'Deze PDF kan niet worden verwerkt.',
  slip_active: 'De pakbon bevat onderdelen die niet zijn toegestaan (scripts, links of bijlagen). Sla hem opnieuw op als gewone PDF.',
  slip_pages: "De pakbon heeft te veel pagina's (hoogstens 10).",
  order_not_found: 'Bestelling niet gevonden.',
};

/**
 * De klant van een bestelling uit de API: de toegang die bij het ophalen onzichtbaar aan de bestelling is gehangen (api-web-orders.js).
 * @param {?object} order De bestelling.
 * @returns {string} Het klant-id, of leeg.
 */
const customerOf = (order) => {
  const access = order && /** @type {any} */ (order).apiAccess;
  return access && UUID.test(String(access.customerId || '')) ? String(access.customerId) : '';
};

/**
 * Maakt de pakbonfuncties van de shop op de API.
 * @param {{ api: { upload: Function, binary: Function } }} deps De verbinding met de API (shop-api.js).
 * @returns {{ save: Function, read: Function }} save(tenantId, orderId, slip, order) en read(tenantId, orderId, order), beide async.
 */
function createApiOrderSlips({ api }) {
  return {
    /**
     * Slaat de (al gecontroleerde en herbouwde) pakbon op bij de API.
     * @param {string} tenantId Id van de omgeving (niet gebruikt: de shopsleutel bepaalt de organisatie).
     * @param {string} orderId Id van de bestelling.
     * @param {{ bytes: Buffer, pages: number }} slip De PDF en het aantal pagina's.
     * @param {?object} order De bestelling zoals de shop hem ophaalde (voor de klant).
     * @returns {Promise<{ ok?: boolean, error?: string, status?: number }>} ok, of een melding met status.
     */
    async save(tenantId, orderId, { bytes, pages }, order) {
      const customerId = customerOf(order);
      if (!UUID.test(String(orderId)) || !customerId) return { error: REFUSALS.order_not_found, status: 404 };
      const { status, data } = await api.upload(`shop/orders/${orderId}/packing-slip?customer_id=${encodeURIComponent(customerId)}&pages=${Math.max(1, Math.floor(Number(pages) || 1))}`, { bytes, contentType: 'application/pdf' });
      if (status === 200) return { ok: true };
      if (data && REFUSALS[data.code]) return { error: REFUSALS[data.code], status: status === 422 ? 400 : status };
      throw new Error(`Pakbon opslaan bij de webshop-API mislukt (status ${status}).`);
    },
    /**
     * Haalt de pakbon op bij de API.
     * @param {string} tenantId Id van de omgeving (niet gebruikt).
     * @param {string} orderId Id van de bestelling.
     * @param {?object} order De bestelling zoals de shop hem ophaalde (voor de klant).
     * @returns {Promise<?{ fileName: string, bytes: Buffer }>} De pakbon, of null zonder.
     */
    async read(tenantId, orderId, order) {
      const customerId = customerOf(order);
      if (!UUID.test(String(orderId)) || !customerId) return null;
      const answer = await api.binary(`shop/orders/${orderId}/packing-slip?customer_id=${encodeURIComponent(customerId)}`);
      if (answer.status === 404) return null;
      if (answer.status !== 200) throw new Error(`Pakbon ophalen bij de webshop-API mislukt (status ${answer.status}).`);
      const named = /filename="([^"]+)"/.exec(answer.disposition);
      return { fileName: named ? named[1] : 'Pakbon.pdf', bytes: answer.body };
    },
  };
}

module.exports = { createApiOrderSlips };
