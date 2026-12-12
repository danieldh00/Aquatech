// Foto's en PDF's van artikelen voor de shop via de webshop-API van de nieuwe stack (ADR 0060). Zelfde vorm als
// item-images.js (file, thumbFile) en item-documents.js (file), maar asynchroon: de bytes komen bij de API vandaan.
// Een foto-id is `<artikel-id>.<hash>` (uit de catalogus): een nieuwe foto krijgt een nieuwe hash en dus een nieuw adres,
// zodat de browser hem een jaar mag bewaren. De shop houdt recente bestanden in het geheugen.

// @ts-check

/** Een uuid. */
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
/** Een foto-id uit de catalogus: artikel-id en het begin van de hash. */
const IMAGE_ID = /^([0-9a-f-]{36})\.([0-9a-f]{16})$/;
/** Een PDF-id uit de catalogus: artikel-id en document-id. */
const DOCUMENT_ID = /^([0-9a-f-]{36})\.([0-9a-f-]{36})$/;
/** Hoeveel bytes het geheugen voor foto's en PDF's hoogstens vasthoudt. */
const CACHE_BYTES = 64 * 1024 * 1024;
/** Hoe lang (ms) een bewaarde PDF geldt (de naam of zichtbaarheid kan wijzigen). */
const DOCUMENT_TTL_MS = 5 * 60 * 1000;
/** Toegestane soorten foto's. */
const IMAGE_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);

/**
 * Leest de bestandsnaam uit een Content-Disposition-kop (filename* gaat voor).
 * @param {string} header De kop.
 * @returns {string} De naam, of 'document.pdf'.
 */
function fileNameOf(header) {
  const encoded = /filename\*=UTF-8''([^;]+)/i.exec(header || '');
  if (encoded) {
    try { return decodeURIComponent(encoded[1]); } catch { /* val terug op de gewone naam */ }
  }
  const plain = /filename="([^"]+)"/i.exec(header || '');
  return plain ? plain[1] : 'document.pdf';
}

/**
 * Maakt de foto- en PDF-bron voor de shop.
 * @param {{ api: { binary: Function } }} options api = de shop-API (shop-api.js).
 * @returns {{ itemImages: { file: Function, thumbFile: Function }, itemDocuments: { file: Function }, clearCache: Function }} De bronnen.
 */
function createApiMedia({ api }) {
  /** @type {Map<string, { body: Buffer, mime: string, name?: string, until: number }>} */
  const cache = new Map();
  let cachedBytes = 0;

  /**
   * Bewaart een bestand en ruimt het oudste op als het geheugen vol is.
   * @param {string} key De sleutel.
   * @param {{ body: Buffer, mime: string, name?: string, until: number }} entry Het bestand.
   * @returns {void}
   */
  const remember = (key, entry) => {
    if (entry.body.length > CACHE_BYTES / 8) return;
    const previous = cache.get(key);
    if (previous) { cachedBytes -= previous.body.length; cache.delete(key); }
    cache.set(key, entry);
    cachedBytes += entry.body.length;
    for (const [oldKey, oldEntry] of cache) {
      if (cachedBytes <= CACHE_BYTES) break;
      cache.delete(oldKey);
      cachedBytes -= oldEntry.body.length;
    }
  };

  /**
   * Een bewaard bestand dat nog geldt (en markeert het als recent gebruikt).
   * @param {string} key De sleutel.
   * @returns {?{ body: Buffer, mime: string, name?: string, until: number }} Het bestand, of null.
   */
  const recall = (key) => {
    const entry = cache.get(key);
    if (!entry) return null;
    if (entry.until < Date.now()) { cache.delete(key); cachedBytes -= entry.body.length; return null; }
    cache.delete(key);
    cache.set(key, entry);
    return entry;
  };

  /**
   * De foto van een artikel bij een foto-id uit de catalogus.
   * @param {string} _tenantId De omgeving (de shopsleutel bepaalt de organisatie).
   * @param {string} id Het foto-id (`<artikel-id>.<hash>`).
   * @returns {Promise<?{ body: Buffer, mime: string }>} De foto, of null.
   */
  const imageFile = async (_tenantId, id) => {
    const match = IMAGE_ID.exec(String(id || ''));
    if (!match || !UUID.test(match[1])) return null;
    const key = `foto:${id}`;
    const known = recall(key);
    if (known) return known;
    const answer = await api.binary(`shop/articles/${match[1]}/image`);
    const mime = answer.type.split(';')[0].trim().toLowerCase();
    if (answer.status !== 200 || !IMAGE_TYPES.has(mime)) return null;
    // De hash in het adres moet bij de foto horen: een oude link krijgt geen nieuwe foto onder een jaar-cache.
    if (!answer.etag.replace(/"/g, '').startsWith(match[2])) return null;
    const entry = { body: answer.body, mime, until: Number.MAX_SAFE_INTEGER };
    remember(key, entry);
    return entry;
  };

  return {
    itemImages: {
      file: imageFile,
      /**
       * De miniatuur: de API heeft (nog) geen aparte miniatuur, dus de gewone foto (vast adres, mag lang bewaard worden).
       * @param {string} tenantId De omgeving.
       * @param {string} id Het foto-id.
       * @returns {Promise<?{ body: Buffer, mime: string, fallback: boolean }>} De foto, of null.
       */
      async thumbFile(tenantId, id) {
        const file = await imageFile(tenantId, id);
        return file ? { ...file, fallback: false } : null;
      },
    },
    itemDocuments: {
      /**
       * Een openbare PDF van een artikel bij een PDF-id uit de catalogus.
       * @param {string} _tenantId De omgeving.
       * @param {string} id Het PDF-id (`<artikel-id>.<document-id>`).
       * @returns {Promise<?{ body: Buffer, name: string }>} De PDF, of null.
       */
      async file(_tenantId, id) {
        const match = DOCUMENT_ID.exec(String(id || ''));
        if (!match || !UUID.test(match[1]) || !UUID.test(match[2])) return null;
        const key = `pdf:${id}`;
        const known = recall(key);
        if (known) return { body: known.body, name: known.name || 'document.pdf' };
        const answer = await api.binary(`shop/articles/${match[1]}/documents/${match[2]}`);
        if (answer.status !== 200 || !answer.type.toLowerCase().startsWith('application/pdf')) return null;
        const name = fileNameOf(answer.disposition || '');
        remember(key, { body: answer.body, mime: 'application/pdf', name, until: Date.now() + DOCUMENT_TTL_MS });
        return { body: answer.body, name };
      },
    },
    /**
     * Wist het geheugen (tests).
     * @returns {void}
     */
    clearCache() { cache.clear(); cachedBytes = 0; },
  };
}

module.exports = { createApiMedia, fileNameOf };
