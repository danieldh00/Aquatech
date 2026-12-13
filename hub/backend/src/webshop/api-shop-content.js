// De inhoud van de shop (blokken van de startpagina, menuboom, pagina's en geüploade afbeeldingen) uit de webshop-API van
// de nieuwe stack (ADR 0138), met dezelfde vorm als createShopContentStore in shop-content.js (publicContent, imageFile).
// De API geeft alleen wat gepubliceerd is (met preview het concept); de shop saneert het opnieuw en vult aan met de
// standaard. De inhoud blijft 30 seconden in het geheugen; `ensure` haalt hem op voordat een pagina hem nodig heeft en
// `warm` houdt hem vers. Afbeeldingen veranderen nooit onder hun id en blijven in het geheugen tot het vol is.

// @ts-check
const { normalizeSite, normalizeTree, normalizePage, DEFAULT_SITE } = require('./shop-content');
const { DEFAULT_TREE } = require('./category-tree');

/** Hoe lang (ms) de gepubliceerde inhoud geldt. */
const FRESH_MS = 30 * 1000;
/** Hoe lang (ms) een voorbeeld (het concept) geldt: kort, want de beheerder wil zijn wijziging meteen zien. */
const PREVIEW_FRESH_MS = 2 * 1000;
/** Hoeveel bytes het geheugen voor afbeeldingen hoogstens vasthoudt. */
const IMAGE_CACHE_BYTES = 32 * 1024 * 1024;
/** Toegestane soorten afbeeldingen. */
const IMAGE_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);
/** Een uuid. */
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;

/**
 * Maakt van het antwoord van de API de inhoud zoals de shop hem gebruikt (opnieuw gesaneerd, standaard waar niets is).
 * @param {any} data Het antwoord: { site, menu, pages } (site en menu null zonder gepubliceerde versie).
 * @returns {{ site: object, pages: object[], tree: object[] }} De inhoud.
 */
function contentFrom(data) {
  const site = data && data.site && typeof data.site === 'object' ? normalizeSite(data.site) : DEFAULT_SITE;
  const tree = data && data.menu && typeof data.menu === 'object' ? normalizeTree(data.menu.roots) : DEFAULT_TREE;
  // Elke pagina gaat opnieuw door dezelfde regels als in de eigen opslag; een pagina die daar niet doorheen komt vervalt.
  const pages = (data && Array.isArray(data.pages) ? data.pages : [])
    .filter((page) => page && typeof page === 'object' && typeof page.slug === 'string')
    .map((page) => normalizePage(page.slug, page).page)
    .filter(Boolean);
  return { site, pages, tree };
}

/**
 * Maakt de inhoudsbron voor de shop.
 * @param {{ api: { request: Function, binary: Function } }} options api = de shop-API (shop-api.js).
 * @returns {{ publicContent: Function, ensure: Function, warm: Function, imageFile: Function, clearCache: Function }} De bron.
 */
function createApiShopContent({ api }) {
  /** @type {Map<string, { value: { site: object, pages: object[], tree: object[] }, at: number }>} */
  const cache = new Map();
  /** @type {Map<string, Promise<void>>} */
  const loading = new Map();
  /** @type {Map<string, { body: Buffer, mime: string }>} */
  const images = new Map();
  let imageBytes = 0;

  /**
   * Haalt de inhoud op (één aanroep tegelijk per soort); een fout laat de vorige inhoud staan.
   * @param {boolean} preview Met het concept.
   * @returns {Promise<void>}
   */
  const load = (preview) => {
    const key = preview ? 'preview' : 'published';
    const running = loading.get(key);
    if (running) return running;
    const job = api.request('GET', preview ? 'shop/content?preview=1' : 'shop/content')
      .then((answer) => {
        if (answer.status === 200) cache.set(key, { value: contentFrom(answer.data), at: Date.now() });
      })
      .catch(() => { /* de vorige inhoud (of de standaard) blijft staan */ })
      .finally(() => loading.delete(key));
    loading.set(key, job);
    return job;
  };

  /**
   * Of de bewaarde inhoud nog geldt.
   * @param {boolean} preview Het voorbeeld of de gepubliceerde inhoud.
   * @returns {boolean} true als hij vers genoeg is.
   */
  const fresh = (preview) => {
    const entry = cache.get(preview ? 'preview' : 'published');
    return Boolean(entry) && Date.now() - entry.at < (preview ? PREVIEW_FRESH_MS : FRESH_MS);
  };

  return {
    /**
     * De inhoud uit het geheugen; zonder opgehaalde inhoud de standaard (ensure en warm halen hem op).
     * @param {string} _tenantId De omgeving (de shopsleutel bepaalt de organisatie).
     * @param {{ preview?: boolean }} [options] preview = het concept vóór de gepubliceerde versie.
     * @returns {{ site: object, pages: object[], tree: object[] }} De inhoud.
     */
    publicContent(_tenantId, { preview = false } = {}) {
      const entry = cache.get(preview ? 'preview' : 'published') || (preview ? cache.get('published') : undefined);
      return entry ? entry.value : contentFrom(null);
    },
    /**
     * Zorgt dat de inhoud er is voordat een pagina hem gebruikt: wacht alleen als hij verlopen is.
     * @param {string} _tenantId De omgeving.
     * @param {{ preview?: boolean }} [options] preview = het concept.
     * @returns {Promise<void>}
     */
    async ensure(_tenantId, { preview = false } = {}) {
      if (!fresh(preview)) await load(preview);
    },
    /**
     * Houdt de gepubliceerde inhoud vers, ook zonder bezoekers.
     * @returns {Promise<void>}
     */
    warm() { return load(false); },
    /**
     * Een geüploade afbeelding.
     * @param {string} _tenantId De omgeving.
     * @param {string} id Het id van de afbeelding.
     * @returns {Promise<?{ body: Buffer, mime: string }>} De afbeelding, of null.
     */
    async imageFile(_tenantId, id) {
      if (!UUID.test(String(id || ''))) return null;
      const known = images.get(id);
      if (known) return known;
      const answer = await api.binary(`shop/content/images/${id}`);
      const mime = String(answer.type || '').split(';')[0].trim().toLowerCase();
      if (answer.status !== 200 || !IMAGE_TYPES.has(mime)) return null;
      const entry = { body: answer.body, mime };
      if (entry.body.length <= IMAGE_CACHE_BYTES / 8) {
        images.set(id, entry);
        imageBytes += entry.body.length;
        for (const [oldId, oldEntry] of images) {
          if (imageBytes <= IMAGE_CACHE_BYTES) break;
          images.delete(oldId);
          imageBytes -= oldEntry.body.length;
        }
      }
      return entry;
    },
    /**
     * Wist het geheugen (tests).
     * @returns {void}
     */
    clearCache() { cache.clear(); images.clear(); imageBytes = 0; },
  };
}

module.exports = { createApiShopContent, contentFrom };
