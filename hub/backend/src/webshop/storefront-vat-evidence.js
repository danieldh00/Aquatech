// Passes the VAT number a logged-in private customer types at checkout to the webshop API (TAK-0095), so the API checks it with
// VIES and stores the result on the order. Lives in the storefront files so the api-web-orders.js adapter stays untouched.

// @ts-check

const { AsyncLocalStorage } = require('node:async_hooks');

/** The VAT number of the order being placed (only set inside withVatNumber). */
/** @type {AsyncLocalStorage<?string>} */
const current = new AsyncLocalStorage();

/**
 * Runs the placing of an order with the typed VAT number in the context.
 * @param {?{ number: string }} vatCheck The VAT check result in the shop, or null without a number.
 * @param {() => *} work The code that places the order.
 * @returns {*} What work returns.
 */
function withVatNumber(vatCheck, work) {
  return current.run(vatCheck && vatCheck.number ? String(vatCheck.number) : null, work);
}

/**
 * Wraps the webshop API client: a POST to shop/orders gets the typed VAT number as `vat_number`.
 * @param {{ request: Function }} api The webshop API client.
 * @returns {{ request: Function }} A client with the same functions.
 */
function withVatNumberOnOrders(api) {
  return {
    ...api,
    /**
     * Forwards the request and, when an order is placed, puts the VAT number in the body.
     * @param {string} method HTTP method.
     * @param {string} path API path.
     * @param {{ body?: object }} [options] Request options.
     * @returns {Promise<*>} The API response.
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
