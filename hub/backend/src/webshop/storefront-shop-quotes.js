// Offertes van een zakelijke klant in de eigen webshop (TAK-0044): lijst in Mijn account, één offerte bekijken en "Akkoord, bestellen".
// Alles wat de shop hiervoor van de webshop-API nodig heeft staat hier (in de storefront-bestanden), zodat de adapter api-web-orders.js
// ongemoeid blijft. De API beslist wie een offerte mag zien (alleen de eigen, alleen zakelijk) en legt het akkoord vast.

// @ts-check

const { sessionOf } = require('./api-shop-accounts');

/** Een offerte-id (uuid). */
const QUOTE_ID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;

/**
 * Maakt de koppeling met de offerte-API van Mijn account.
 * @param {{ api: { request: Function } }} options De webshop-API-client.
 * @returns {{ overview: Function, show: Function, accept: Function }} Functies om offertes te lezen en te accepteren.
 */
function createShopQuotes({ api }) {
  /**
   * Stuurt een verzoek met de shopsessie van de klant.
   * @param {object} req Het verzoek.
   * @param {string} method HTTP-methode.
   * @param {string} path Pad bij de API.
   * @param {object} [body] Inhoud van het verzoek.
   * @returns {Promise<{ status: number, data: any }>} De uitkomst; status 401 zonder sessie.
   */
  async function call(req, method, path, body) {
    const session = req && (req.shopSession || sessionOf(req));
    if (!session) return { status: 401, data: null };
    return api.request(method, path, { req, session, body });
  }
  return {
    /**
     * Leest de offertes van de klant.
     * @param {object} req Het verzoek met de shopsessie.
     * @returns {Promise<{ quotes?: object[], error?: string }>} De offertes (nieuwste eerst), of een foutcode (`business_only`, `failed`).
     */
    async overview(req) {
      const { status, data } = await call(req, 'GET', 'shop/account/quotes');
      if (status === 200 && data && Array.isArray(data.data)) return { quotes: data.data };
      return { error: status === 403 || status === 404 ? 'business_only' : 'failed' };
    },
    /**
     * Leest één offerte zoals de klant hem ziet.
     * @param {object} req Het verzoek met de shopsessie.
     * @param {string} id Id van de offerte.
     * @returns {Promise<{ quote?: object, error?: string }>} De offerte, of een foutcode (`not_found`, `business_only`, `failed`).
     */
    async show(req, id) {
      if (!QUOTE_ID.test(String(id))) return { error: 'not_found' };
      const { status, data } = await call(req, 'GET', `shop/account/quotes/${id}`);
      if (status === 200 && data && data.quote) return { quote: data.quote };
      return { error: status === 404 ? 'not_found' : status === 403 ? 'business_only' : 'failed' };
    },
    /**
     * Accepteert de offerte ("Akkoord, bestellen"); de API maakt daarna de bestelling tegen de offerteprijzen.
     * @param {object} req Het verzoek met de shopsessie.
     * @param {string} id Id van de offerte.
     * @param {{ version: string, terms: boolean, deliveryAddress: string, projectNote: string }} input De versie die de klant zag, een ander afleveradres en een projectnaam of notitie (beide mogen leeg zijn).
     * @returns {Promise<{ ok?: boolean, error?: string }>} ok, of een foutcode (`changed`, `expired`, `answered`, `invalid`, `not_found`, `failed`).
     */
    async accept(req, id, { version, terms, deliveryAddress, projectNote }) {
      if (!QUOTE_ID.test(String(id))) return { error: 'not_found' };
      if (terms !== true) return { error: 'invalid' };
      const body = { version, terms: true };
      if (deliveryAddress) body.delivery_address = deliveryAddress;
      if (projectNote) body.project_note = projectNote;
      const { status, data } = await call(req, 'POST', `shop/account/quotes/${id}/accept`, body);
      if (status === 200) return { ok: true };
      if (status === 404) return { error: 'not_found' };
      if (status === 422) return { error: 'invalid' };
      const code = data && data.code;
      return { error: ['changed', 'expired', 'answered'].includes(code) ? code : 'failed' };
    },
  };
}

module.exports = { createShopQuotes };
