// Test: de optie `refund` van de rate limiter laat geslaagde verzoeken niet meetellen (FU-27).
const test = require('node:test');
const assert = require('node:assert');
const { createRateLimiter } = require('../src/beveiliging/rate-limit');

/** Nagebootst antwoord: bewaart de statuscode en de luisteraars voor 'finish'. */
class FakeResponse {
  /**
   * Maakt het antwoord.
   * @param {Function[]} listeners Lijst waarin luisteraars terechtkomen.
   */
  constructor(listeners) {
    this.statusCode = 200;
    this.locals = {};
    this.listeners = listeners;
  }

  /** Kopregel zetten (niet nodig in deze test). */
  setHeader() {}

  /**
   * Luisteraar bewaren.
   * @param {string} _event De gebeurtenis.
   * @param {Function} listener De luisteraar.
   */
  on(_event, listener) { this.listeners.push(listener); }

  /**
   * Statuscode zetten.
   * @param {number} code De code.
   * @returns {FakeResponse} Dit antwoord.
   */
  status(code) { this.statusCode = code; return this; }

  /**
   * Inhoud versturen (niet nodig in deze test).
   * @returns {FakeResponse} Dit antwoord.
   */
  json() { return this; }
}

/**
 * Doet één verzoek door de limiter en geeft de statuscode terug.
 * @param {Function} limiter De middleware.
 * @param {number} outcome De statuscode die het verzoek zelf zou geven.
 * @returns {number} 429 als de limiter het verzoek afwees, anders `outcome`.
 */
function hit(limiter, outcome) {
  const listeners = [];
  const res = new FakeResponse(listeners);
  let passed = false;
  limiter({}, res, () => { passed = true; });
  if (!passed) return res.statusCode;
  res.statusCode = outcome;
  for (const listener of listeners) listener();
  return outcome;
}

test('geslaagde verzoeken tellen niet mee, mislukte wel', () => {
  const limiter = createRateLimiter({ windowMs: 60000, max: 3, keyFn: () => 'ip', refund: (_req, res) => res.statusCode < 400 });
  for (let i = 0; i < 20; i += 1) assert.strictEqual(hit(limiter, 200), 200);
  assert.strictEqual(hit(limiter, 401), 401);
  assert.strictEqual(hit(limiter, 401), 401);
  assert.strictEqual(hit(limiter, 401), 401);
  assert.strictEqual(hit(limiter, 401), 429, 'na drie mislukte pogingen is het adres dicht');
});
