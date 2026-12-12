// Offerte aanvragen vanuit de winkelwagen als de shop op de webshop-API draait (ADR 0094): dezelfde functies als quote-requests.js
// (offered, request) die de shop gebruikt. De API beslist of de wagen in aanmerking komt (zakelijke klant, alles bestelbaar, vanaf het
// drempelbedrag, instelling aan) en maakt het concept in Offertes met de prijzen van de API; de shop stuurt alleen codes en aantallen.

// @ts-check

const { sessionOf } = require('./api-shop-accounts');

/**
 * Maakt de offerteaanvragen van de shop op de API.
 * @param {{ api: { request: Function } }} deps De verbinding met de API (shop-api.js).
 * @returns {{ offered: Function, request: Function }} offered(tenantId, cart) en request(tenantId, viewer, profile, cart, req).
 */
function createApiQuoteRequests({ api }) {
  return {
    /**
     * Of de knop Offerte aanvragen bij deze wagen hoort: dat zegt de API bij het prijzen (`quote_request`).
     * @param {string} tenantId Id van de omgeving (niet gebruikt: de shopsleutel bepaalt de organisatie).
     * @param {{ quoteRequest?: boolean }} cart De geprijsde winkelwagen uit api-web-orders.js.
     * @returns {boolean} true als de knop getoond en geaccepteerd wordt.
     */
    offered: (tenantId, cart) => Boolean(cart && cart.quoteRequest),
    /**
     * Vraagt de offerte aan bij de API voor de ingelogde klant (uit de shopsessie, nooit uit het formulier).
     * @param {string} tenantId Id van de omgeving (niet gebruikt).
     * @param {object} viewer De ingelogde klant (niet gebruikt: de API leest de klant uit de sessie).
     * @param {object} profile De bedrijfsgegevens (niet gebruikt: de API neemt ze van de klantkaart).
     * @param {{ lines: { code: string, qty: number }[] }} cart De geprijsde winkelwagen.
     * @param {object} req Het verzoek (met de shopsessie).
     * @returns {Promise<{ quote?: { id: string, number: string }, mailed?: boolean, duplicate?: boolean, audited?: boolean, error?: string, status?: number }>} De offerte (`audited`: de API heeft de aanvraag in zijn auditlog gezet), of een fout.
     */
    async request(tenantId, viewer, profile, cart, req) {
      const session = req && (req.shopSession || sessionOf(req));
      if (!session) return { error: 'Log opnieuw in om een offerte aan te vragen.', status: 401 };
      const lines = (cart.lines || []).map((line) => ({ code: String(line.code), qty: Math.floor(Number(line.qty)) }));
      const { status, data } = await api.request('POST', 'shop/account/quote-requests', { req, session, body: { lines } });
      if ((status === 201 || status === 200) && data.quote) {
        // De API zet de melding aan het bedrijf in de wachtrij; of hij aankomt weet de shop niet.
        return { quote: { id: String(data.quote.id), number: String(data.quote.number) }, mailed: status === 201, duplicate: Boolean(data.duplicate), audited: true };
      }
      // 409 = de wagen komt niet (meer) in aanmerking, 429 = de daglimiet van de API; de shop toont daar een vaste melding bij.
      return { error: (data && data.message) || 'Een offerte aanvragen is niet gelukt.', status: [409, 429].includes(status) ? status : 502 };
    },
  };
}

module.exports = { createApiQuoteRequests };
