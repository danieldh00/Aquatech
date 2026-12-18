// Zoektermen zonder resultaat, koopfunnel-stappen en voorraadmeldingen als de shop op de webshop-API draait (Melding: TAK-0130):
// ze gaan naar de API in plaats van naar de oude database, zodat Beheer > Zoektermen en Funnel in de nieuwe app ze tonen
// en de API de voorraadmelding mailt. De aanroepen zijn "fire and forget": een fout stoort de pagina nooit.

// @ts-check

/** De stappen die de shop zelf meldt; bestelling, betaling en account telt de API zelf. */
const SHOP_STEPS = new Set(['product', 'cart_add', 'cart', 'checkout', 'checkout_login']);

/**
 * Maakt de drie onderdelen met dezelfde vorm als search-misses.js, funnel.js en stock-alerts.js, maar tegen de API.
 * @param {{ api: { request: Function } }} deps De verbinding met de API (shop-api.js).
 * @returns {{ searchMisses: { record: Function }, funnel: { count: Function }, stockAlerts: { viaApi: true, subscribe: Function } }} De onderdelen voor createStorefront.
 */
function createApiInsights({ api }) {
  /**
   * Stuurt een teller naar de API zonder erop te wachten; een fout wordt alleen gelogd.
   * @param {string} path Het pad na /api/.
   * @param {object} body De body.
   * @returns {void}
   */
  const fireAndForget = (path, body) => {
    Promise.resolve(api.request('POST', path, { body })).catch((error) => console.error(`Telling naar de API (${path}) mislukt: ${error.message}`));
  };
  return {
    searchMisses: {
      /**
       * Meldt een zoekterm zonder resultaat.
       * @param {string} _tenantId Id van de omgeving (niet gebruikt: de shopsleutel bepaalt de organisatie).
       * @param {string} term De zoekterm.
       * @returns {void}
       */
      record(_tenantId, term) { fireAndForget('shop/search-misses', { term: String(term).slice(0, 200) }); },
    },
    funnel: {
      /**
       * Meldt een funnelstap; stappen die de API zelf telt worden overgeslagen.
       * @param {string} _tenantId Id van de omgeving (niet gebruikt).
       * @param {string} step De stap.
       * @returns {void}
       */
      count(_tenantId, step) { if (SHOP_STEPS.has(step)) fireAndForget('shop/events', { step }); },
    },
    stockAlerts: {
      viaApi: true,
      /**
       * Legt een voorraadmelding vast in de API, die later de mail verstuurt.
       * @param {string} _tenantId Id van de omgeving (niet gebruikt).
       * @param {{ code: string, email: string }} request Het artikel en het adres.
       * @returns {Promise<{ ok: true }|{ error: string, status: number }>} Gelukt, of een fout met statuscode.
       */
      async subscribe(_tenantId, { code, email }) {
        try {
          const { status } = await api.request('POST', 'shop/stock-alerts', { body: { code: String(code), email: String(email || '').trim() } });
          if (status === 204) return { ok: true };
          return { error: 'De voorraadmelding is niet gelukt.', status };
        } catch (error) {
          console.error(`Voorraadmelding naar de API mislukt: ${/** @type {Error} */ (error).message}`);
          return { error: 'De voorraadmelding is niet gelukt.', status: 502 };
        }
      },
    },
  };
}

module.exports = { createApiInsights, SHOP_STEPS };
