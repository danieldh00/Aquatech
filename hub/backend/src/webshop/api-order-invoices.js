// De factuur bij een bestelling in de webshop via de webshop-API van de nieuwe stack (ADR 0081): dezelfde functies die de shop
// van web-order-invoices.js gebruikt (invoiceFor, pdfFor), maar de factuur komt uit de API. Alleen een definitieve of betaalde
// factuur, nooit een concept. De toegang (eigen klant of gasttoken) komt van de bestelling uit accessOf (api-web-orders.js).

// @ts-check

/**
 * Leest de bestandsnaam uit een Content-Disposition-kop.
 * @param {string} disposition De kop.
 * @returns {string} De bestandsnaam, of 'factuur.pdf'.
 */
const fileNameOf = (disposition) => {
  const match = /filename="([^"]+)"/.exec(String(disposition || ''));
  return match ? match[1] : 'factuur.pdf';
};

/**
 * De factuurfuncties van de shop op de API (vervangt web-order-invoices.js in de shop).
 * @param {{ api: { request: Function, binary: Function } }} deps De verbinding met de webshop-API (shop-api.js).
 * @returns {{ invoiceFor: Function, pdfFor: Function }} De functies.
 */
function createApiOrderInvoices({ api }) {
  /**
   * Pad-achtervoegsel en gasttoken van de toegang van een bestelling.
   * @param {object} order De bestelling (met apiAccess, zie api-web-orders.js).
   * @returns {{ query: string, guestToken: ?string }} De query en het gasttoken.
   */
  const accessOf = (order) => {
    const access = (order && order.apiAccess) || {};
    return { query: access.customerId ? `?customer_id=${encodeURIComponent(access.customerId)}` : '', guestToken: access.guestToken || null };
  };

  return {
    /**
     * De definitieve factuur van een bestelling.
     * @param {string} tenantId Id van de omgeving (niet gebruikt: de API kent één organisatie).
     * @param {string} orderId Id van de bestelling.
     * @param {object} order De bestelling met toegang (uit accessOf).
     * @returns {Promise<?{ number: string, date: string, status: string, total: number }>} De factuur, of null als er (nog) geen is of de API niet antwoordt.
     */
    async invoiceFor(tenantId, orderId, order) {
      if (!order || !order.apiAccess || order.id !== orderId) return null;
      const access = accessOf(order);
      const { status, data } = await api.request('GET', `shop/orders/${order.id}/invoice${access.query}`, { guestToken: access.guestToken || undefined });
      if (status === 404) return null;
      // Een storing laat de bestelpagina staan, alleen zonder factuurlink.
      if (status !== 200 || !data.invoice) { console.error(`Factuur ophalen bij de webshop-API mislukt (status ${status}).`); return null; }
      const invoice = data.invoice;
      return { number: String(invoice.number), date: String(invoice.date || ''), status: String(invoice.status), total: Math.round(Number(invoice.total_cents) || 0) / 100 };
    },
    /**
     * De PDF van de definitieve factuur van een bestelling.
     * @param {string} tenantId Id van de omgeving.
     * @param {string} orderId Id van de bestelling.
     * @param {object} order De bestelling met toegang.
     * @returns {Promise<?{ name: string, body: Buffer }>} Bestandsnaam en inhoud, of null zonder factuur (of bij een storing).
     */
    async pdfFor(tenantId, orderId, order) {
      if (!order || !order.apiAccess || order.id !== orderId) return null;
      const access = accessOf(order);
      const file = await api.binary(`shop/orders/${order.id}/invoice.pdf${access.query}`, { guestToken: access.guestToken || undefined });
      if (file.status === 404) return null;
      if (file.status !== 200 || !file.type.startsWith('application/pdf')) { console.error(`Factuur-PDF ophalen bij de webshop-API mislukt (status ${file.status}).`); return null; }
      return { name: fileNameOf(file.disposition), body: file.body };
    },
  };
}

module.exports = { createApiOrderInvoices };
