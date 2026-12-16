// Projectlijsten van een zakelijke klant in de eigen webshop (TAK-0044): opslaan vanuit de winkelwagen, bekijken in Mijn account en
// terug in de winkelwagen zetten. Alles wat de shop hiervoor van de webshop-API nodig heeft staat hier (in de storefront-bestanden),
// zodat de adapter api-web-orders.js ongemoeid blijft. De API beslist wie een lijst mag hebben (alleen zakelijk) en rekent de prijzen.

// @ts-check

const { sessionOf } = require('./api-shop-accounts');
const { createShopQuotes } = require('./storefront-shop-quotes');

/** Een lijst-id (uuid). */
const LIST_ID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;

/**
 * Maakt de koppeling met de projectlijst-API.
 * @param {{ api: { request: Function } }} options De webshop-API-client.
 * @returns {{ overview: Function, show: Function, save: Function, remove: Function, requestQuote: Function, quotes: { overview: Function, show: Function, accept: Function } }} Functies om lijsten te lezen, op te slaan en te verwijderen, een offerte aan te vragen met projectgegevens en (`quotes`) de offertes van Mijn account te lezen en te accepteren.
 */
function createProjectLists({ api }) {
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
    // De offertes van Mijn account delen deze verbinding, zodat server.js niets extra hoeft door te geven.
    quotes: createShopQuotes({ api }),
    /**
     * Leest de lijsten van de klant.
     * @param {object} req Het verzoek met de shopsessie.
     * @returns {Promise<{ lists?: object[], error?: string }>} De lijsten (nieuwste wijziging eerst), of een foutcode.
     */
    async overview(req) {
      const { status, data } = await call(req, 'GET', 'shop/account/project-lists');
      if (status === 200 && data && Array.isArray(data.data)) return { lists: data.data };
      return { error: status === 403 ? 'business_only' : 'failed' };
    },
    /**
     * Leest één lijst met de prijzen van nu.
     * @param {object} req Het verzoek met de shopsessie.
     * @param {string} id Id van de lijst.
     * @returns {Promise<{ list?: object, error?: string }>} De lijst, of een foutcode (`not_found`, `business_only`, `failed`).
     */
    async show(req, id) {
      if (!LIST_ID.test(String(id))) return { error: 'not_found' };
      const { status, data } = await call(req, 'GET', `shop/account/project-lists/${id}`);
      if (status === 200 && data && data.list) return { list: data.list };
      return { error: status === 404 ? 'not_found' : status === 403 ? 'business_only' : 'failed' };
    },
    /**
     * Slaat een winkelwagen op als nieuwe lijst.
     * @param {object} req Het verzoek met de shopsessie.
     * @param {{ name: string, note: string, lines: { code: string, qty: number }[] }} input Naam, notitie en regels.
     * @returns {Promise<{ id?: string, error?: string }>} Het id van de nieuwe lijst, of een foutcode (`limit`, `business_only`, `invalid`, `failed`).
     */
    async save(req, { name, note, lines }) {
      const body = { name, lines: lines.map((line) => ({ code: String(line.code), qty: Math.floor(Number(line.qty)) })) };
      if (note) body.note = note;
      const { status, data } = await call(req, 'POST', 'shop/account/project-lists', body);
      if (status === 201 && data && data.list) return { id: String(data.list.id) };
      if (status === 403) return { error: 'business_only' };
      if (status === 422) return { error: 'invalid' };
      return { error: data && data.code === 'project_list_limit' ? 'limit' : 'failed' };
    },
    /**
     * Verwijdert een lijst van de klant.
     * @param {object} req Het verzoek met de shopsessie.
     * @param {string} id Id van de lijst.
     * @returns {Promise<{ ok?: boolean, error?: string }>} ok, of een foutcode.
     */
    async remove(req, id) {
      if (!LIST_ID.test(String(id))) return { error: 'not_found' };
      const { status } = await call(req, 'DELETE', `shop/account/project-lists/${id}`);
      if (status === 200) return { ok: true };
      return { error: status === 404 ? 'not_found' : 'failed' };
    },
    /**
     * Vraagt een offerte aan voor de winkelwagen met de projectgegevens (naam, gewenste leverdatum, adres, contact, opmerking, OFA-nummer
     * en eventueel de projectlijst waar het vandaan komt). De API beslist of de wagen in aanmerking komt en maakt het concept in Offertes.
     * @param {object} req Het verzoek met de shopsessie.
     * @param {{ lines: { code: string, qty: number }[], project: Record<string, string> }} input Regels en projectgegevens (lege velden worden weggelaten).
     * @returns {Promise<{ quote?: { id: string, number: string }, duplicate?: boolean, error?: string }>} De offerte, of een foutcode (`not_possible`, `limit`, `invalid`, `not_found`, `failed`).
     */
    async requestQuote(req, { lines, project }) {
      const clean = {};
      for (const [key, value] of Object.entries(project || {})) {
        if (typeof value === 'string' && value.trim() !== '') clean[key] = value.trim();
      }
      const body = { lines: lines.map((line) => ({ code: String(line.code), qty: Math.floor(Number(line.qty)) })), project: clean };
      const { status, data } = await call(req, 'POST', 'shop/account/quote-requests', body);
      if ((status === 201 || status === 200) && data && data.quote) return { quote: { id: String(data.quote.id), number: String(data.quote.number) }, duplicate: Boolean(data.duplicate) };
      if (status === 409) return { error: 'not_possible' };
      if (status === 429) return { error: 'limit' };
      if (status === 422) return { error: 'invalid' };
      return { error: status === 404 ? 'not_found' : 'failed' };
    },
  };
}

module.exports = { createProjectLists, LIST_ID };
