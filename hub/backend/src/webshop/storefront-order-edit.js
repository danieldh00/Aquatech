// De klant wijzigt een open bestelling in Mijn account (TAK-0041) als de shop op de webshop-API draait. Alles wat de shop hiervoor
// van de API nodig heeft staat hier (in de storefront-bestanden), zodat de adapter api-web-orders.js ongemoeid blijft.

// @ts-check

/** Een bestellings-id (uuid). */
const ORDER_ID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;

/**
 * Maakt de koppeling met de wijzig-API voor de klant.
 * @param {{ api: { request: Function } }} options De webshop-API-client.
 * @returns {{ details: Function, change: Function }} Functies om de wijzigrechten te lezen en een wijziging te sturen.
 */
function createOrderEdit({ api }) {
  return {
    /**
     * Leest bij de API per regel het regel-id (zelfde volgorde als de regels van de bestelling) en wat de klant nog mag wijzigen.
     * @param {object} req Het verzoek.
     * @param {string} orderId Id van de bestelling.
     * @param {{ id: string }} viewer De ingelogde klant.
     * @returns {Promise<?{ lineIds: string[], edit: { allowed: boolean, paid: boolean, full: boolean } }>} De gegevens, of null als de API ze niet geeft.
     */
    async details(req, orderId, viewer) {
      if (!viewer || !ORDER_ID.test(String(orderId))) return null;
      const { status, data } = await api.request('GET', `shop/orders/${orderId}?customer_id=${encodeURIComponent(viewer.id)}`, { req });
      if (status !== 200 || !data || !data.order || !data.order.edit) return null;
      const edit = data.order.edit;
      return { lineIds: (data.order.lines || []).map((line) => String(line.id || '')), edit: { allowed: Boolean(edit.allowed), paid: Boolean(edit.paid), full: Boolean(edit.full) } };
    },
    /**
     * Stuurt de wijziging naar de API. De API beslist wat mag (open, toegestaan, picken nog niet begonnen; betaald alleen erbij).
     * @param {{ shopSession?: string }} req Het verzoek met de shopsessie.
     * @param {string} orderId Id van de bestelling.
     * @param {{ op: string, line_id?: string, code?: string, qty?: number }[]} changes De wijzigingen.
     * @returns {Promise<{ ok?: boolean, error?: string }>} De uitkomst: ok, of de foutcode van de API.
     */
    async change(req, orderId, changes) {
      const session = req && req.shopSession;
      if (!session || !ORDER_ID.test(String(orderId))) return { error: 'order_not_found' };
      const { status, data } = await api.request('POST', `shop/account/orders/${orderId}/changes`, { req, session, body: { changes } });
      if (status === 200 && data && data.order) return { ok: true };
      return { error: String((data && data.code) || 'change_failed') };
    },
  };
}

module.exports = { createOrderEdit };
