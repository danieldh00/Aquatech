// Stuurt het btw-nummer dat een ingelogde particuliere klant bij het afrekenen invult mee naar de webshop-API (TAK-0095), zodat de API
// het bij VIES controleert en met de uitslag op de bestelling bewaart. Staat in de storefront-bestanden, zodat de adapter
// api-web-orders.js ongemoeid blijft.

// @ts-check

const { AsyncLocalStorage } = require('node:async_hooks');

/** Het nummer van de bestelling die nu wordt geplaatst (alleen binnen withVatNumber). */
const current = new AsyncLocalStorage();

/**
 * Voert het plaatsen van een bestelling uit met het ingevulde btw-nummer in de context.
 * @param {?{ number: string }} vatCheck De uitslag van de btw-controle in de shop, of null zonder nummer.
 * @param {Function} work Het plaatsen van de bestelling.
 * @returns {*} Wat work teruggeeft.
 */
function withVatNumber(vatCheck, work) {
  return current.run(vatCheck && vatCheck.number ? String(vatCheck.number) : null, work);
}

/**
 * Wikkelt de webshop-API-client: een POST naar shop/orders krijgt het ingevulde btw-nummer als `vat_number`.
 * @param {{ request: Function }} api De webshop-API-client.
 * @returns {{ request: Function }} Een client met dezelfde functies.
 */
function withVatNumberOnOrders(api) {
  return {
    ...api,
    /**
     * Stuurt het verzoek door en zet bij het plaatsen van een bestelling het btw-nummer in de body.
     * @param {string} method HTTP-methode.
     * @param {string} path Pad van de API.
     * @param {{ body?: object }} [options] Opties van het verzoek.
     * @returns {Promise<*>} Het antwoord van de API.
     */
    request(method, path, options = {}) {
      const number = current.getStore();
      if (method === 'POST' && path === 'shop/orders' && number && options.body) {
        return api.request(method, path, { ...options, body: { ...options.body, vat_number: number } });
      }
      return api.request(method, path, options);
    },
  };
}

module.exports = { withVatNumber, withVatNumberOnOrders };
