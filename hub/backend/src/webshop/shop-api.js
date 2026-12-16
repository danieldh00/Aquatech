// Verbinding van de webshop met de webshop-API van de nieuwe stack (ADR 0015, 0045, 0046, 0048, 0060).
// De shop praat van server naar server met een shopsleutel (shp_…); de bezoeker praat nooit rechtstreeks met de API.
// Elke aanroep draagt de kop X-Shop-Visitor (een vingerafdruk van de bezoeker, voor de limieten per bezoeker in de API),
// en waar nodig X-Shop-Session (ingelogde klant) of X-Guest-Token (gastbestelling).
// @ts-check
const crypto = require('crypto');
const fs = require('fs');
const { AsyncLocalStorage } = require('async_hooks');
const { clientKey } = require('../beveiliging/auth');

/** Hoe lang (ms) de shop op een antwoord van de API wacht. */
const DEFAULT_TIMEOUT_MS = 8000;
/**
 * Het verzoek van de bezoeker waarvoor de shop nu werkt (gezet door de shop-router, zie storefront.js), zodat elke aanroep naar de
 * API de kop X-Shop-Visitor krijgt zonder dat het verzoek door alle functies heen hoeft.
 */
const requestScope = new AsyncLocalStorage();
/** Een shopsleutel uit de app: shp_ gevolgd door letters en cijfers. */
const KEY_PATTERN = /^shp_[A-Za-z0-9]{20,100}$/;

/**
 * Een fout van de verbinding met de API (onbereikbaar, time-out of een onleesbaar antwoord). Een antwoord met een
 * foutstatus is geen ShopApiError: dat komt terug als `{ status, data }`.
 */
class ShopApiError extends Error {
  /**
   * Maakt de fout met zijn oorzaak.
   * @param {string} message De melding.
   * @param {unknown} [cause] De oorzaak.
   */
  constructor(message, cause) {
    super(message, { cause });
    this.name = 'ShopApiError';
  }
}

/**
 * Leest de schakelaar uit de omgeving: met `SHOP_API_URL` en een shopsleutel (`SHOP_API_KEY_FILE`, anders `SHOP_API_KEY`)
 * praat de shop met de API; zonder die twee blijft alles zoals het was.
 * @param {Record<string, string|undefined>} env De omgevingsvariabelen.
 * @returns {?{ url: string, key: string }} Het adres (met / achteraan) en de sleutel, of null als de schakelaar uit staat.
 */
function shopApiConfig(env) {
  const url = String(env.SHOP_API_URL || '').trim();
  if (!url) return null;
  let key = String(env.SHOP_API_KEY || '').trim();
  if (env.SHOP_API_KEY_FILE) {
    try { key = fs.readFileSync(String(env.SHOP_API_KEY_FILE), 'utf8').trim(); } catch (error) { throw new Error(`SHOP_API_KEY_FILE is niet te lezen: ${/** @type {Error} */ (error).message}`, { cause: error }); }
  }
  if (!/^https?:\/\/[^\s]+$/i.test(url)) throw new Error('SHOP_API_URL moet een http(s)-adres zijn.');
  if (!KEY_PATTERN.test(key)) throw new Error('SHOP_API_URL staat aan, maar de shopsleutel (SHOP_API_KEY_FILE of SHOP_API_KEY) ontbreekt of is ongeldig.');
  return { url: url.endsWith('/') ? url : `${url}/`, key };
}

/**
 * De vingerafdruk van een bezoeker voor de kop X-Shop-Visitor: een hash van zijn adres (IPv4, of het IPv6-/64-netwerk),
 * zodat de API per bezoeker kan tellen zonder het adres zelf te zien.
 * @param {object} req Het verzoek van de bezoeker.
 * @returns {string} 32 hexadecimale tekens.
 */
function visitorOf(req) {
  return crypto.createHash('sha256').update(`aquatech-shop-bezoeker:${clientKey(req)}`).digest('hex').slice(0, 32);
}

/**
 * Maakt de verbinding met de webshop-API.
 * @param {{ url: string, key: string, fetchImpl?: typeof fetch, timeoutMs?: number }} options Adres en shopsleutel (zie shopApiConfig); fetchImpl voor tests.
 * @returns {{ request: (method: string, path: string, options?: { req?: object, body?: unknown, session?: string, guestToken?: string, cookie?: string }) => Promise<{ status: number, data: any }>, upload: (path: string, options: { req?: object, bytes: Buffer, contentType: string }) => Promise<{ status: number, data: any }>, binary: (path: string, options?: { req?: object, etag?: string, guestToken?: string }) => Promise<{ status: number, body: Buffer, type: string, etag: string, disposition: string }> }} request = JSON-aanroep, upload = bestand versturen (pakbon), binary = bestand ophalen (foto of PDF).
 */
function createShopApi({ url, key, fetchImpl = fetch, timeoutMs = DEFAULT_TIMEOUT_MS }) {
  /**
   * De koppen van een aanroep.
   * @param {{ req?: object, session?: string, guestToken?: string, cookie?: string }} options De bezoeker (zonder: het verzoek uit requestScope), zijn shopsessie, zijn gasttoken en (alleen voor de controle op medewerkers) zijn cookies.
   * @returns {Record<string, string>} De koppen.
   */
  const headersOf = ({ req, session, guestToken, cookie }) => {
    const visitor = req || requestScope.getStore();
    return {
      Authorization: `Bearer ${key}`,
      Accept: 'application/json',
      ...(visitor ? { 'X-Shop-Visitor': visitorOf(visitor) } : {}),
      ...(session ? { 'X-Shop-Session': session } : {}),
      ...(guestToken ? { 'X-Guest-Token': guestToken } : {}),
      ...(cookie ? { Cookie: cookie } : {}),
    };
  };

  /**
   * Doet één aanroep met een tijdslimiet.
   * @param {string} method GET, POST of PUT.
   * @param {string} path Het pad na /api/ (zonder slash vooraan).
   * @param {Record<string, string>} headers De koppen.
   * @param {BodyInit|undefined} body De body (JSON-tekst of de bytes van een bestand) of niets.
   * @returns {Promise<Response>} Het antwoord.
   */
  const call = async (method, path, headers, body) => {
    try {
      return await fetchImpl(`${url}${path}`, { method, headers, body, signal: AbortSignal.timeout(timeoutMs) });
    } catch (error) {
      throw new ShopApiError(`De webshop-API is niet bereikbaar (${method} ${path.split('?')[0]}).`, error);
    }
  };

  return {
    /**
     * Een JSON-aanroep. Een foutstatus (4xx, 5xx) komt gewoon terug; alleen een verbindingsfout gooit een ShopApiError.
     * @param {string} method GET of POST.
     * @param {string} path Het pad na /api/, bijvoorbeeld 'shop/catalogue'.
     * @param {{ req?: object, body?: unknown, session?: string, guestToken?: string, idempotencyKey?: string, cookie?: string }} [options] De bezoeker (voor X-Shop-Visitor), de body, de shopsessie, het gasttoken, de Idempotency-Key en (alleen voor de controle op medewerkers) de cookies.
     * @returns {Promise<{ status: number, data: any }>} Status en het gelezen antwoord (leeg object als er geen JSON kwam).
     */
    async request(method, path, { req, body, session, guestToken, idempotencyKey, cookie } = {}) {
      const headers = headersOf({ req, session, guestToken, cookie });
      if (idempotencyKey) headers['Idempotency-Key'] = idempotencyKey;
      if (body !== undefined) headers['Content-Type'] = 'application/json';
      const response = await call(method, path, headers, body === undefined ? undefined : JSON.stringify(body));
      const text = await response.text();
      let data = {};
      if (text) {
        try { data = JSON.parse(text); } catch (error) { throw new ShopApiError(`Onleesbaar antwoord van de webshop-API (${method} ${path.split('?')[0]}, status ${response.status}).`, error); }
      }
      return { status: response.status, data };
    },
    /**
     * Stuurt een bestand (de pakbon van een klant, ADR 0093) met PUT als inhoud van het verzoek; het antwoord is JSON.
     * @param {string} path Het pad na /api/ (met de klant in de query).
     * @param {{ req?: object, bytes: Buffer, contentType: string }} options De bezoeker, de bytes en het soort bestand.
     * @returns {Promise<{ status: number, data: any }>} Status en het gelezen antwoord.
     */
    async upload(path, { req, bytes, contentType }) {
      const headers = headersOf({ req });
      headers['Content-Type'] = contentType;
      const response = await call('PUT', path, headers, new Uint8Array(bytes));
      const text = await response.text();
      let data = {};
      if (text) {
        try { data = JSON.parse(text); } catch (error) { throw new ShopApiError(`Onleesbaar antwoord van de webshop-API (PUT ${path.split('?')[0]}, status ${response.status}).`, error); }
      }
      return { status: response.status, data };
    },
    /**
     * Haalt een bestand op (foto of PDF). Met een ETag geeft de API 304 als het bestand niet veranderde.
     * @param {string} path Het pad na /api/.
     * @param {{ req?: object, etag?: string, guestToken?: string }} [options] De bezoeker, de bekende ETag en het gasttoken (factuur van een gastbestelling).
     * @returns {Promise<{ status: number, body: Buffer, type: string, etag: string, disposition: string }>} Status, inhoud, Content-Type, ETag en Content-Disposition (bestandsnaam).
     */
    async binary(path, { req, etag, guestToken } = {}) {
      const headers = headersOf({ req, guestToken });
      headers.Accept = '*/*';
      if (etag) headers['If-None-Match'] = etag;
      const response = await call('GET', path, headers, undefined);
      const body = Buffer.from(await response.arrayBuffer());
      return { status: response.status, body, type: String(response.headers.get('content-type') || ''), etag: String(response.headers.get('etag') || ''), disposition: String(response.headers.get('content-disposition') || '') };
    },
  };
}

module.exports = { shopApiConfig, createShopApi, visitorOf, requestScope, ShopApiError, DEFAULT_TIMEOUT_MS };
