// Gegevenslaag van de webshop als de shop op de nieuwe API draait (ADR 0060): dezelfde functies als storefront-data.js
// (catalogOf, warm, detailsOf, packagingsOf, ...), maar de artikelen, prijzen, voorraad, foto's en PDF's komen uit
// `GET /api/shop/catalogue`. De indeling (categorieboom, slugs, groepen) bouwt de shop zelf met buildCatalog; de prijzen
// rekent hij niet uit maar neemt hij in centen over uit de API. De catalogus staat kort in het geheugen; een verlopen
// catalogus van hoogstens twee minuten mag een pagina nog tonen terwijl hij op de achtergrond ververst.

// @ts-check
const { buildCatalog } = require('./storefront-data');
const { DEFAULT_TREE } = require('./category-tree');
const ItemDetails = require('../artikelen/item-details');

/** Hoe lang (ms) de catalogus uit de API vers is. */
const CACHE_MS = 30 * 1000;
/** Hoe lang (ms) na het verlopen een catalogus nog pagina's mag tonen terwijl hij ververst. */
const STALE_MS = 2 * 60 * 1000;
/** Een artikel- of document-id (uuid). */
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
/** Een foto-hash uit de API (SHA-256, hex); in het adres gaan de eerste 16 tekens mee. */
const IMAGE_HASH = /^[0-9a-f]{16,64}$/;
/** Geen voorraadbeheer: het aantal dat de shop als "genoeg" ziet. */
const UNLIMITED = 9999;

/**
 * Zet centen om naar euro's (twee decimalen).
 * @param {*} cents Het bedrag in centen.
 * @returns {number} Het bedrag in euro's.
 */
const euros = (cents) => Math.round(Number(cents) || 0) / 100;

/**
 * De verzendinstelling uit de API (ADR 0123, bedragen in centen, namen met underscore) in de vorm van de oude instelling
 * `shopShipping` (bedragen in euro's), zodat shipping.js hem gewoon saneert en gebruikt.
 * @param {*} shipping Het veld `shipping` uit de catalogus van de API.
 * @returns {?object} De instelling, of null als de API er (nog) geen meestuurt.
 */
function shippingSettingOf(shipping) {
  if (!shipping || typeof shipping !== 'object' || !shipping.carriers || typeof shipping.carriers !== 'object') return null;
  /**
   * Een methode met levertijd en soort dagen in de oude vorm.
   * @param {object} part De methode uit de API.
   * @returns {object} Levertijd (null = onbekend) en soort dagen.
   */
  const leadOf = (part) => ({ leadDays: part.lead_days ? { min: part.lead_days.min, max: part.lead_days.max } : null, dayType: part.day_type });
  const pickup = shipping.pickup || {};
  const setting = { pickup: { enabled: pickup.enabled !== false, label: pickup.label, note: pickup.note, ...leadOf(pickup) }, defaultWeightGrams: shipping.default_weight_grams };
  for (const [carrier, part] of Object.entries(shipping.carriers)) {
    if (!part || typeof part !== 'object') continue;
    setting[carrier] = {
      enabled: part.enabled === true, label: part.label, ...leadOf(part),
      zones: (Array.isArray(part.zones) ? part.zones : []).map((zone) => ({
        country: zone.country, name: zone.name, freeFrom: euros(zone.free_from_cents),
        tiers: (zone.tiers || []).map((tier) => ({ upToGrams: tier.up_to_grams, price: euros(tier.price_cents) })),
        qtyTiers: (zone.qty_tiers || []).map((tier) => ({ upToQty: tier.up_to_qty, price: euros(tier.price_cents) })),
      })),
    };
  }
  return setting;
}

/**
 * De waarde voor `image` in de catalogus: 'own:<artikel>.<hash>' (de pagina maakt er `artikelfoto/<artikel>.<hash>` van; de hash
 * in het adres maakt het onveranderlijk), of leeg zonder foto.
 * @param {string} id Id van het artikel of de artikelgroep.
 * @param {*} hash De hash van de foto uit de API.
 * @returns {string} De waarde, of ''.
 */
const imageValueOf = (id, hash) => (UUID.test(String(id)) && IMAGE_HASH.test(String(hash || '')) ? `own:${id}.${String(hash).slice(0, 16)}` : '');

/**
 * De categorienamen van een artikel zoals de oude catalogus ze gaf: eigen categorie, ouder, grootouder (de menuboom zoekt daarin).
 * Zonder eigen categorie de webshopcategorie uit de oude app (`legacy_category_names`, alleen weergave, TAK-0005), zoals de oude shop.
 * @param {Map<string, { name: string, parent_id: ?string }>} categories De categorieën uit de API per id.
 * @param {*} categoryId De categorie van het artikel.
 * @param {*} [legacyNames] De oude webshopcategorieën van het artikel (alleen zonder eigen categorie).
 * @returns {?string} De namen als JSON-tekst, of null zonder categorie.
 */
function categoryNamesJson(categories, categoryId, legacyNames) {
  if (!categoryId && Array.isArray(legacyNames)) {
    const legacy = legacyNames.filter((name) => typeof name === 'string' && name.trim());
    if (legacy.length) return JSON.stringify(legacy);
  }
  const names = [];
  let current = categoryId ? categories.get(String(categoryId)) : undefined;
  for (let depth = 0; current && depth < 3; depth++) {
    names.push(current.name);
    current = current.parent_id ? categories.get(String(current.parent_id)) : undefined;
  }
  return names.length ? JSON.stringify(names) : null;
}

/**
 * De staffels van een artikel uit de API in de vorm van de oude opslag (voor het groothandelsvenster, ADR 0092).
 * @param {?{ tiers?: { min_qty: number, discount_bp: number }[] }} wholesale De groothandelsvoorwaarden uit de API.
 * @returns {?string} De staffels als JSON-tekst, of null zonder staffels.
 */
function tiersJson(wholesale) {
  const tiers = wholesale && Array.isArray(wholesale.tiers) ? wholesale.tiers : [];
  return tiers.length ? JSON.stringify(tiers.map((tier) => ({ minQty: Number(tier.min_qty), discountPct: (Number(tier.discount_bp) || 0) / 100 }))) : null;
}

/**
 * Zet de catalogus uit de API om in de rijen waar buildCatalog mee werkt (zonder prijsregels: die komen er daarna overheen).
 * @param {{ categories: object[], groups: object[], articles: object[] }} feed De catalogus uit de API.
 * @returns {object[]} De rijen (artikelen en artikelgroepen).
 */
function rowsOf(feed) {
  const categories = new Map((feed.categories || []).map((category) => [String(category.id), category]));
  const groups = (feed.groups || []).map((group) => ({
    id: group.id, code: group.code, name: group.name, unit: group.unit || 'st', is_group: 1, attributes: JSON.stringify(group.options || []),
    categories: categoryNamesJson(categories, group.category_id), image: '', image_id: null, aliases: (group.aliases || []).join(' '), updated_at: '',
  }));
  const articles = (feed.articles || []).map((article) => ({
    id: article.id, code: article.code, name: article.name, unit: article.unit || 'st', is_group: 0, group_id: article.group_id || null,
    sub_values: JSON.stringify(article.sub_values || {}), sub_sort: Number(article.sub_sort) || 0, stock_managed: article.stock && article.stock.managed ? 1 : 0, on_hand: article.stock ? Number(article.stock.available) || 0 : 0, reserved: 0, shop_in_stock: null,
    sale_price: euros(article.price.excl_cents), business_price: null, promo_kind: null, promo_value: null, promo_from: null, promo_until: null, vat_rate: article.vat_rate,
    image: '', image_id: null, order_pack_size: article.wholesale ? article.wholesale.pack_size : 1, order_min_qty: article.wholesale ? article.wholesale.minimum : 1, price_tiers: tiersJson(article.wholesale),
    stock_display: article.stock && article.stock.display ? article.stock.display : 'auto', stock_display_days: article.stock && article.stock.display_days != null ? article.stock.display_days : null, updated_at: '', categories: categoryNamesJson(categories, article.category_id, article.legacy_category_names), aliases: (article.aliases || []).join(' '),
  }));
  return [...groups, ...articles];
}

/**
 * Zet de prijzen van de API op een product of subartikel van de catalogus (de shop rekent zelf niets uit).
 * @param {object} product Het product, subartikel of de keuze van een artikelgroep.
 * @param {object} article Het artikel uit de API.
 * @returns {void}
 */
function applyPrices(product, article) {
  const price = article.price;
  const business = article.business;
  product.priceExcl = euros(price.excl_cents);
  product.priceIncl = euros(price.incl_cents);
  product.promo = price.regular_incl_cents == null ? null : {
    percent: price.promo_percent, regularIncl: euros(price.regular_incl_cents), saveIncl: euros(price.regular_incl_cents - price.incl_cents),
    regularExcl: euros(price.regular_excl_cents), saveExcl: euros(price.regular_excl_cents - price.excl_cents),
  };
  product.priceBusiness = euros(business.excl_cents);
  product.priceBusinessIncl = euros(business.incl_cents);
  product.priceBusinessList = euros(business.list_excl_cents);
  product.categoryDiscountPct = (Number(business.category_discount_bp) || 0) / 100;
  product.image = imageValueOf(article.id, article.image);
}

/**
 * Bouwt de catalogus uit de API: indeling met buildCatalog, prijzen en foto's uit de API.
 * @param {object} feed De catalogus uit de API.
 * @param {object[]} tree De categorieboom (menu).
 * @returns {object} De catalogus (zie buildCatalog).
 */
function catalogFromFeed(feed, tree) {
  const catalog = buildCatalog(rowsOf(feed), new Map(), tree, {});
  const byCode = new Map((feed.articles || []).map((article) => [String(article.code), article]));
  const groupImage = new Map((feed.groups || []).map((group) => [String(group.code), imageValueOf(group.id, group.image)]));
  for (const product of catalog.subItemProducts) {
    const article = byCode.get(product.code);
    if (article) applyPrices(product, article);
  }
  for (const product of catalog.products) {
    if (!product.subItems) {
      const article = byCode.get(product.code);
      if (article) applyPrices(product, article);
      continue;
    }
    for (const choice of product.subItems) {
      const article = byCode.get(choice.code);
      if (!article) continue;
      applyPrices(choice, article);
      choice.image = choice.image || groupImage.get(product.code) || '';
    }
    // De artikelgroep toont de laagste prijs van zijn subartikelen, net als in buildCatalog.
    const cheapest = product.subItems.reduce((lowest, choice) => (choice.priceIncl < lowest.priceIncl ? choice : lowest), product.subItems[0]);
    const cheapestBusiness = product.subItems.reduce((lowest, choice) => (choice.priceBusiness < lowest.priceBusiness ? choice : lowest), product.subItems[0]);
    Object.assign(product, { priceExcl: cheapest.priceExcl, priceIncl: cheapest.priceIncl, promo: cheapest.promo, priceBusiness: cheapestBusiness.priceBusiness, priceBusinessIncl: cheapestBusiness.priceBusinessIncl });
    product.image = groupImage.get(product.code) || (product.subItems.find((choice) => choice.image) || {}).image || '';
  }
  /** @type {any} */ (catalog).discountByCode = new Map([...catalog.products, ...catalog.subItemProducts].filter((product) => !product.subItems && product.categoryDiscountPct > 0).map((product) => [product.code, product.categoryDiscountPct]));
  return catalog;
}

/**
 * Zet levermethoderegels uit de API ({ method, min_qty, max_qty }) om naar de vorm van delivery-rules.js ({ method, minQty, maxQty }).
 * @param {*} rules De regels uit de API.
 * @returns {{ method: string, minQty: number, maxQty: ?number }[]} De regels.
 */
const rulesFromApi = (rules) => (Array.isArray(rules) ? rules : []).map((rule) => ({ method: String(rule.method), minQty: Number(rule.min_qty) || 1, maxQty: rule.max_qty == null ? null : Number(rule.max_qty) }));

/**
 * De levertijdgegevens van één artikel uit de catalogus van de API in de vorm van leadInfoOf in storefront-data.js.
 * @param {?object} delivery Het blok `delivery` van het artikel (`rules`, `lead_days`, `supplier_lead_days`, `expected_on`).
 * @returns {{ override: ?{ min: number, max: number }, supplierLeadDays: ?number, expectedDate: string, itemRules: object[], groupRules: null }} De gegevens.
 */
function deliveryInfoOf(delivery) {
  const terms = delivery && typeof delivery === 'object' ? delivery : {};
  const lead = terms.lead_days;
  return {
    override: lead && lead.min != null && lead.max != null ? { min: Number(lead.min), max: Number(lead.max) } : null,
    supplierLeadDays: terms.supplier_lead_days == null ? null : Number(terms.supplier_lead_days),
    expectedDate: typeof terms.expected_on === 'string' ? terms.expected_on : '',
    itemRules: rulesFromApi(terms.rules),
    groupRules: null,
  };
}

/**
 * Zet de gerelateerde artikelen uit de catalogus van de API om naar code → { fits, together } (artikelcodes):
 * fits = Past bij (eigen lijst plus de artikelen die dit artikel in hun lijst hebben), together = Vaak samen besteld.
 * @param {{ articles?: Array<object>, groups?: Array<object> }} feed De catalogus van de API (artikelen en artikelgroepen met id, related, fitted_by, bought_together).
 * @returns {Map<string, { fits: string[], together: string[] }>} Per artikelcode de codes; leeg als niets gerelateerd is.
 */
function relatedFromFeed(feed) {
  const articles = Array.isArray(feed.articles) ? feed.articles : [];
  const groups = Array.isArray(feed.groups) ? feed.groups : [];
  // A link may point at a main product (artikelgroep): its id resolves to the group code, which the shop knows as the product code (TAK-0169).
  const codeById = new Map([...articles, ...groups].map((entry) => [String(entry.id), String(entry.code)]));
  /**
   * De artikelcodes bij een lijst artikel-ids, zonder dubbelen en zonder onbekende ids.
   * @param {unknown} ids De ids uit de feed.
   * @returns {string[]} De codes.
   */
  const codesOf = (ids) => {
    const codes = [];
    for (const id of Array.isArray(ids) ? ids : []) {
      const code = codeById.get(String(id));
      if (code && !codes.includes(code)) codes.push(code);
    }
    return codes;
  };
  const result = new Map();
  for (const article of [...articles, ...groups]) {
    const fits = [...new Set([...codesOf(article.related), ...codesOf(article.fitted_by)])];
    const together = codesOf(article.bought_together);
    if (fits.length > 0 || together.length > 0) result.set(String(article.code), { fits, together });
  }
  return result;
}

/**
 * Maakt de gegevenslaag van de webshop op de API.
 * @param {{ api: { request: Function }, treeOf?: Function, relatedWarmOf?: ?Function }} options api = de client (shop-api.js); treeOf(tenantId, preview) = de categorieboom; relatedWarmOf(tenantId) = de gerelateerde artikelen (Past bij, Vaak samen besteld) uit de oude opslag.
 * @returns {object} De functies van storefront-data.js, plus feedOf(tenantId) en packagingPricesOf.
 */
function createApiStorefrontData({ api, treeOf = () => DEFAULT_TREE, relatedWarmOf = null }) {
  /** @type {Map<string, { feed: object, catalog: ?object, tree: *, until: number, byCode: Map<string, object>, groupByCode: Map<string, object>, related?: Map<string, { fits: string[], together: string[] }> }>} */
  const cache = new Map();
  /** @type {Map<string, Promise<void>>} */
  const warming = new Map();
  const relatedCache = new Map();
  let generation = 0;

  /**
   * Haalt de catalogus op bij de API en bewaart hem (één opvraging tegelijk per omgeving).
   * @param {string} tenantId De omgeving.
   * @returns {Promise<void>}
   */
  const fetchFeed = (tenantId) => {
    const running = warming.get(tenantId);
    if (running) return running;
    const started = generation;
    const job = Promise.all([api.request('GET', 'shop/catalogue'), relatedWarmOf ? relatedWarmOf(tenantId).catch(() => null) : null])
      .then(([answer, related]) => {
        if (started !== generation) return;
        if (answer.status !== 200 || !answer.data || !Array.isArray(answer.data.articles)) throw new Error(`Catalogus van de shop-API gaf status ${answer.status}.`);
        if (related) relatedCache.set(tenantId, related);
        const feed = answer.data;
        cache.set(tenantId, {
          feed, catalog: null, tree: null, until: Date.now() + CACHE_MS,
          byCode: new Map(feed.articles.map((article) => [String(article.code), article])),
          groupByCode: new Map((feed.groups || []).map((group) => [String(group.code), group])),
        });
      })
      .finally(() => warming.delete(tenantId));
    warming.set(tenantId, job);
    return job;
  };

  /**
   * De bewaarde stand van een omgeving; zonder stand een lege catalogus (de API was niet bereikbaar).
   * @param {string} tenantId De omgeving.
   * @returns {{ feed: object, catalog: ?object, tree: *, until: number, byCode: Map<string, object>, groupByCode: Map<string, object> }} De stand.
   */
  const entryOf = (tenantId) => cache.get(tenantId) || { feed: { categories: [], groups: [], articles: [], payments: { online: false } }, catalog: null, tree: null, until: 0, byCode: new Map(), groupByCode: new Map() };

  return {
    /**
     * De catalogus van een omgeving uit het geheugen (warm haalt hem op). Een voorbeeld gebruikt het concept van de boom en
     * wordt niet bewaard.
     * @param {string} tenantId De omgeving.
     * @param {{ preview?: boolean }} [options] preview = met het concept van de categorieboom.
     * @returns {object} De catalogus (zie buildCatalog).
     */
    catalogOf(tenantId, { preview = false } = {}) {
      const entry = entryOf(tenantId);
      const tree = treeOf(tenantId, preview);
      if (preview) return catalogFromFeed(entry.feed, tree);
      if (entry.catalog && entry.tree === tree) return entry.catalog;
      const catalog = catalogFromFeed(entry.feed, tree);
      if (cache.has(tenantId)) Object.assign(entry, { catalog, tree });
      return catalog;
    },
    /**
     * Haalt de catalogus bij de API als hij verlopen is. Met allowStale en een catalogus van hoogstens twee minuten over tijd
     * komt het antwoord meteen en ververst hij op de achtergrond. Een fout van de API laat de oude stand staan.
     * @param {string} tenantId De omgeving.
     * @param {{ allowStale?: boolean }} [options] allowStale = een verlopen catalogus mag nog dienen.
     * @returns {Promise<void>}
     */
    warm(tenantId, { allowStale = false } = {}) {
      const entry = cache.get(tenantId);
      if (entry && entry.until > Date.now()) return Promise.resolve();
      const job = fetchFeed(tenantId);
      if (allowStale && entry && entry.until + STALE_MS > Date.now()) {
        job.catch((error) => console.error(`Catalogus van de shop-API verversen mislukt: ${error.message}`));
        return Promise.resolve();
      }
      return job.catch((error) => { console.error(`Catalogus van de shop-API ophalen mislukt: ${error.message}`); });
    },
    /**
     * Of online betalen bij de API nu werkt (uit de laatste catalogus).
     * @param {string} tenantId De omgeving.
     * @returns {boolean} true als online betalen kan.
     */
    onlinePayment(tenantId) {
      const feed = entryOf(tenantId).feed;
      return Boolean(feed.payments && feed.payments.online);
    },
    /**
     * De verzendinstelling uit Beheer van de nieuwe stack (ADR 0123), in de vorm van de oude instelling `shopShipping`.
     * @param {string} tenantId De omgeving.
     * @returns {?object} De instelling, of null als de API er nog geen meestuurt (dan geldt de oude instelling).
     */
    shippingSetting(tenantId) {
      return shippingSettingOf(entryOf(tenantId).feed.shipping);
    },
    /**
     * De vrijgave voor zoekmachines uit Beheer van de nieuwe stack (ADR 0123), in de vorm van de oude instelling `shopSeo`.
     * @param {string} tenantId De omgeving.
     * @returns {?{ indexing: boolean }} De instelling, of null als de API er nog geen meestuurt.
     */
    seoSetting(tenantId) {
      const seo = entryOf(tenantId).feed.seo;
      return seo && typeof seo === 'object' ? { indexing: seo.indexing === true } : null;
    },
    /**
     * Het artikel uit de API bij een artikelcode (voor de inhoud per eenheid bij de winkelwagen).
     * @param {string} tenantId De omgeving.
     * @param {string} code De artikelcode.
     * @returns {?object} Het artikel, of null.
     */
    articleOf(tenantId, code) {
      return entryOf(tenantId).byCode.get(String(code)) || null;
    },
    /**
     * The specification attributes and the webshop filter settings per category from the API (Melding: TAK-0162).
     * @param {string} tenantId The environment.
     * @returns {{ attributes: object[], filters: Record<string, object[]> }} Empty without a feed or on an older API.
     */
    specsOf(tenantId) {
      const specs = entryOf(tenantId).feed.specs;
      return specs && Array.isArray(specs.attributes) ? { attributes: specs.attributes, filters: specs.filters || {} } : { attributes: [], filters: {} };
    },
    /**
     * Omschrijving, specificaties en openbare PDF's per artikelcode (een subartikel valt terug op zijn artikelgroep).
     * @param {string} tenantId De omgeving.
     * @param {string[]|null} [codes] Alleen deze codes; null = alles (de feed).
     * @returns {Map<string, object>} Per code wat de shop toont.
     */
    detailsOf(tenantId, codes = null) {
      const entry = entryOf(tenantId);
      const groupsById = new Map((entry.feed.groups || []).map((group) => [String(group.id), group]));
      /**
       * De PDF's van een artikel of artikelgroep, met het artikel-id in het id (de shop haalt ze per artikel bij de API op).
       * @param {object} owner Het artikel of de artikelgroep uit de API.
       * @returns {{ id: string, name: string, pages: null, size: number }[]} De documenten.
       */
      const documentsOf = (owner) => (owner.documents || []).map((document) => ({ id: `${owner.id}.${document.id}`, name: String(document.name), pages: null, size: Number(document.size_bytes) || 0 }));
      /**
       * De getoonde gegevens van een artikel of artikelgroep.
       * @param {object} owner Het artikel of de artikelgroep uit de API.
       * @param {?object} articleGroup De getoonde gegevens van de artikelgroep (terugval), of null.
       * @returns {object} De gegevens.
       */
      const shownOf = (owner, articleGroup) => ItemDetails.shownDetails(/** @type {any} */ ({ description: owner.description || '', specifications: JSON.stringify(owner.specifications || []), ean: owner.ean || '' }), articleGroup);
      const groupDetails = new Map();
      for (const group of entry.feed.groups || []) groupDetails.set(String(group.id), { ...shownOf(group, null), documents: documentsOf(group) });
      const wanted = codes ? new Set(codes.map(String)) : null;
      const details = new Map();
      for (const article of entry.feed.articles || []) {
        if (wanted && !wanted.has(String(article.code))) continue;
        const groupShown = article.group_id ? groupDetails.get(String(article.group_id)) || null : null;
        details.set(String(article.code), { ...shownOf(article, groupShown), documents: [...documentsOf(article), ...(groupShown ? groupShown.documents : [])] });
      }
      for (const [id, group] of groupsById) {
        if (!wanted || wanted.has(String(group.code))) details.set(String(group.code), groupDetails.get(id));
      }
      return details;
    },
    /**
     * De verpakkingen per artikelcode (kleinste eerst), voor de keuze op de productpagina.
     * @param {string} tenantId De omgeving.
     * @param {string[]} codes Artikelcodes.
     * @returns {Map<string, { code: string, name: string, factor: number, audience: string }[]>} Per artikelcode.
     */
    packagingsOf(tenantId, codes) {
      const entry = entryOf(tenantId);
      const result = new Map();
      for (const code of codes) {
        const article = entry.byCode.get(String(code));
        const packagings = article ? [...(article.packagings || [])].sort((left, right) => left.factor - right.factor || String(left.code).localeCompare(String(right.code))) : [];
        if (packagings.length) result.set(String(code), packagings.map((packaging) => ({ code: packaging.code, name: packaging.name, factor: Number(packaging.factor), audience: packaging.audience })));
      }
      return result;
    },
    /**
     * De verpakkingen voor iedereen per artikelcode (sitemap).
     * @param {string} tenantId De omgeving.
     * @returns {Map<string, { code: string }[]>} Per artikelcode.
     */
    publicPackagingsOf(tenantId) {
      const result = new Map();
      for (const article of entryOf(tenantId).feed.articles || []) {
        const open = (article.packagings || []).filter((packaging) => packaging.audience === 'iedereen').map((packaging) => ({ code: packaging.code }));
        if (open.length) result.set(String(article.code), open);
      }
      return result;
    },
    /**
     * De prijzen van artikelen en verpakkingen voor de keuze op lijst- en productpagina's, zoals een gast of een zakelijke klant
     * ze ziet (uit de catalogus van de API; de winkelwagen rekent per klant bij de API). Zelfde vorm als priceCart.
     * @param {string} tenantId De omgeving.
     * @param {{ code: string }[]} wanted Wagencodes (CODE of CODE@VERPAKKING).
     * @param {{ group?: string }} options De klantgroep ('zakelijk' of leeg).
     * @returns {{ lines: object[], pricesExcl: boolean }} Per bekende code de prijs per stuk en de voorraad.
     */
    packagingPricesOf(tenantId, wanted, { group = '' } = {}) {
      const entry = entryOf(tenantId);
      const business = group === 'zakelijk';
      const lines = [];
      for (const { code } of wanted) {
        const [baseCode, packCode] = String(code).split('@');
        const article = entry.byCode.get(baseCode);
        if (!article) continue;
        const available = article.stock && article.stock.managed ? Number(article.stock.available) || 0 : UNLIMITED;
        if (!packCode) {
          const price = business ? article.business : article.price;
          lines.push({ code: article.code, unitExcl: euros(price.excl_cents), unitIncl: euros(price.incl_cents), available });
          continue;
        }
        const packaging = (article.packagings || []).find((candidate) => String(candidate.code).toUpperCase() === packCode.toUpperCase());
        const price = packaging ? (business ? packaging.business : packaging.price) : null;
        if (!packaging || !price) continue;
        lines.push({ code: `${article.code}@${packaging.code}`, unitExcl: euros(price.excl_cents), unitIncl: euros(price.incl_cents), available: available === UNLIMITED ? UNLIMITED : Math.floor(available / Number(packaging.factor)) });
      }
      return { lines, pricesExcl: business };
    },
    /**
     * De levertijdgegevens per artikelcode uit de catalogus van de API (ADR 0093): de eigen levertijd, die van de leverancier,
     * de verwachte datum van een openstaande inkooporder en de levermethoderegels die gelden (artikel > artikelgroep > categorie,
     * al uitgerekend door de API; daarom staan ze als regels van het artikel en zonder regels van de artikelgroep).
     * @param {string} tenantId De omgeving.
     * @param {string[]} codes Artikelcodes.
     * @returns {Map<string, { override: ?{ min: number, max: number }, supplierLeadDays: ?number, expectedDate: string, itemRules: object[], groupRules: null }>} Per bekende artikelcode.
     */
    leadInfoOf(tenantId, codes) {
      const entry = entryOf(tenantId);
      const info = new Map();
      for (const code of codes) {
        const article = entry.byCode.get(String(code));
        if (!article) continue;
        info.set(String(code), deliveryInfoOf(article.delivery));
      }
      return info;
    },
    /**
     * De gerelateerde artikelen uit het geheugen (gevuld door warm).
     * @param {string} tenantId De omgeving.
     * @returns {Map<string, { fits: string[], together: string[] }>} Per artikelgroepcode.
     */
    relatedFor(tenantId) {
      const entry = cache.get(tenantId);
      if (entry) {
        if (!entry.related) entry.related = relatedFromFeed(entry.feed);
        if (entry.related.size > 0) return entry.related;
      }
      return relatedCache.get(tenantId) || new Map();
    },
    /**
     * Wist het geheugen (tests).
     * @returns {void}
     */
    clearCache() { generation++; cache.clear(); relatedCache.clear(); },
  };
}

module.exports = { shippingSettingOf, createApiStorefrontData, catalogFromFeed, imageValueOf, rulesFromApi, CACHE_MS };
