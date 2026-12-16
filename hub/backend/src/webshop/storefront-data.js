// Gegevens voor de eigen webshop (storefront.js): de publiceerbare artikelen
// uit de voorraad van een omgeving, met categorie en afbeelding uit de
// opgehaalde webshopproducten (shop_products). Alleen lezen; interne velden
// (inkoopprijs, locatie, notities, aantallen) komen er nooit in.

const crypto = require('crypto');
const { decodeHtmlEntities } = require('./html-entities');
const Wholesale = require('./wholesale');
const { DEFAULT_TREE, placeIn } = require('./category-tree');
const { resolverFor } = require('./category-discounts');
const ItemDetails = require('../artikelen/item-details');
const ItemPromo = require('../artikelen/item-promo');

/** Hoe lang (ms) een opgebouwde catalogus per omgeving wordt hergebruikt. */
const CACHE_MS = 30 * 1000;
/** Hoelang een verlopen catalogus nog mag dienen voor het tonen van pagina's (stale-while-revalidate); afrekenen rekent altijd vers. */
const STALE_MS = 2 * 60 * 1000;
/** Hoogstens zoveel productpagina's met omschrijving in de cache. */
const DETAILS_CACHE_MAX = 2000;
/** Categorie voor artikelen zonder categorie in de webshop. */
const FALLBACK_CATEGORY = 'Overig';
/** Aantal uitgelichte producten op de startpagina. */
const FEATURED_COUNT = 8;
/**
 * Hoofdcategorieën van de shop, zoals het menu van aquatechshop.nl. De
 * webshop levert alleen platte categorienamen; een categorie komt in de eerste
 * groep waarvan het patroon op de naam past (volgorde telt), anders in Overig.
 */
const GROUPS = [
  { slug: 'beregening', name: 'Beregening', pattern: /sproei|druppel|driptape|beregening|regensensor|computer|verdeler|manifold|magneetklep|kleppenput/i },
  { slug: 'elektra', name: 'Elektra', pattern: /^elektra/i },
  { slug: 'pomp-techniek', name: 'Pomp & techniek', pattern: /pomp|bronkop|expansievat|aansluitkast|kabel|waterbehandeling|filter|^techniek/i },
  { slug: 'leidingen-toebehoren', name: 'Leidingen & toebehoren', pattern: /tyleen|draadfitting|kraan|kranen|koppeling|pvc|leiding|slang|fitting|unidelta|muurplaat/i },
];
/** Hoofdcategorie voor wat nergens in past. */
const OTHER_GROUP = { slug: 'overig', name: 'Overig' };

/**
 * Maakt van een tekst een url-vriendelijke naam: kleine letters, cijfers en
 * streepjes, zonder accenten.
 * @param {*} text De tekst (bijv. een productnaam).
 * @returns {string} De slug, leeg als er niets bruikbaars overblijft.
 */
function slugify(text) {
  return String(text ?? '')
    .normalize('NFD').replace(/[̀-ͯ]/g, '')
    .toLowerCase().replace(/&/g, ' en ')
    .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '')
    .slice(0, 80).replace(/-+$/g, '');
}

/**
 * Leest de eerste categorienaam uit het JSON-veld `categories` van een webshopproduct.
 * @param {*} categoriesJson De opgeslagen tekst, bijv. '["Sproeiers"]'.
 * @returns {string} De categorienaam, of de standaardcategorie.
 */
function categoryNameOf(categoriesJson) {
  let names = [];
  try { names = JSON.parse(categoriesJson || '[]'); } catch { names = []; }
  const first = Array.isArray(names) ? names.map((name) => decodeHtmlEntities(name).trim()).find(Boolean) : '';
  return first || FALLBACK_CATEGORY;
}

/**
 * Leest alle categorienamen uit het JSON-veld `categories` van een webshopproduct.
 * @param {*} categoriesJson De opgeslagen tekst, bijv. '["Sproeiers","Pop-up sproeiers"]'.
 * @returns {string[]} De namen (ontdaan van html-tekens), leeg bij ongeldige invoer.
 */
function categoryNamesOf(categoriesJson) {
  let names = [];
  try { names = JSON.parse(categoriesJson || '[]'); } catch { names = []; }
  return Array.isArray(names) ? names.map((name) => decodeHtmlEntities(name).trim()).filter(Boolean) : [];
}

/**
 * Bepaalt de hoofdcategorie van een categorie op haar naam.
 * @param {string} categoryName De categorienaam.
 * @returns {{ slug: string, name: string }} De hoofdcategorie (zie GROUPS), of Overig.
 */
function groupOf(categoryName) {
  return GROUPS.find((group) => group.pattern.test(categoryName)) || OTHER_GROUP;
}

/**
 * Kiest de uitgelichte producten voor de startpagina: producten met foto die
 * bij voorkeur op voorraad, om en om uit elke hoofdcategorie zodat de selectie breed is (zonder genoeg voorraad vult ze aan met producten met foto).
 * @param {object[]} products De producten (op naam gesorteerd, met groupSlug, image en inStock).
 * @returns {object[]} Maximaal FEATURED_COUNT producten.
 */
function pickFeatured(products) {
  /**
   * Kiest om en om uit elke hoofdcategorie producten met foto.
   * @param {object[]} candidates De producten om uit te kiezen.
   * @returns {object[]} Maximaal FEATURED_COUNT producten.
   */
  function interleave(candidates) {
    const queues = new Map();
    for (const product of candidates) {
      if (!queues.has(product.groupSlug)) queues.set(product.groupSlug, []);
      queues.get(product.groupSlug).push(product);
    }
    const picked = [];
    const lists = [...queues.values()];
    for (let round = 0; picked.length < FEATURED_COUNT && lists.some((list) => round < list.length); round += 1) {
      for (const list of lists) if (round < list.length && picked.length < FEATURED_COUNT) picked.push(list[round]);
    }
    return picked;
  }
  const withImage = products.filter((product) => product.image);
  const featured = interleave(withImage.filter((product) => product.inStock));
  // Te weinig op voorraad: vul aan met producten met foto, zodat de startpagina nooit leeg blijft.
  if (featured.length < FEATURED_COUNT) {
    const chosen = new Set(featured);
    featured.push(...interleave(withImage.filter((product) => !chosen.has(product))).slice(0, FEATURED_COUNT - featured.length));
  }
  return featured;
}

/**
 * Geeft alleen een https-adres terug (afbeeldingen van de webshop); alles
 * anders (data:, javascript:, http:) wordt leeg.
 * @param {*} url Het adres.
 * @returns {string} Het https-adres, of ''.
 */
function safeImageUrl(url) {
  const text = String(url || '').trim();
  return /^https:\/\/[^\s"'<>]+$/i.test(text) ? text : '';
}

/**
 * De afbeelding van een artikel: de eigen afbeelding (als 'own:<id>'; de pagina
 * maakt er het adres van `artikelfoto/<id>` van) of anders het https-adres van
 * het gekoppelde webshopproduct.
 * @param {{ image_id?: string|null, image?: string|null }} row De artikelrij (image_id = eigen afbeelding, image = adres bij het webshopproduct).
 * @returns {string} 'own:<id>', een https-adres of ''.
 */
function imageOf(row) {
  return row.image_id && /^[0-9a-f-]{36}$/.test(String(row.image_id)) ? `own:${row.image_id}` : safeImageUrl(row.image);
}

/**
 * Geeft elke categorie een slug die alleen van haar eigen naam afhangt: de
 * slug van de naam plus een korte vingerafdruk van de naam. Zo blijft de url
 * gelijk als er categorieën bijkomen, ook bij namen waarvan de slug samenvalt
 * (bijv. "Tuin & huis" en "Tuin en huis"), en doet de volgorde van de producten
 * er niet toe.
 * @param {Map<string, object>} categories Categorieën per naam (kleine letters); krijgen een `slug`.
 * @returns {void}
 */
function assignCategorySlugs(categories) {
  const bySlug = new Map();
  for (const category of categories.values()) {
    const base = slugify(category.name) || 'overig';
    bySlug.set(base, [...(bySlug.get(base) || []), category]);
  }
  for (const [base, group] of bySlug) {
    for (const category of group) {
      category.slug = `${base}-${crypto.createHash('sha256').update(category.key).digest('hex').slice(0, 6)}`;
      delete category.key;
    }
  }
}

/**
 * Deelt de producten in categorieën in en bouwt de boom: categorieën uit de boom (met telling
 * inclusief subcategorieën, leeg = weggelaten) en losse categorieën voor wat niet in de boom
 * staat. Zet `categorySlug` op elk product en haalt de tijdelijke velden `categoryKey` en
 * `treeSlug` weg.
 * @param {object[]} products De producten (met categoryKey, categoryName, groupSlug en eventueel treeSlug).
 * @param {object[]} subItemProducts De subartikelen als product (zelfde velden als hun artikelgroep).
 * @param {object[]} tree De categorieboom.
 * @returns {{ categoryList: object[], groups: object[] }} Alle categorieën plat (op naam) en de hoofdcategorieën met hun bovenste categorieën.
 */
function arrangeCategories(products, subItemProducts, tree) {
  const flat = new Map();
  const ownCounts = new Map();
  for (const product of products) {
    if (product.treeSlug) { ownCounts.set(product.treeSlug, (ownCounts.get(product.treeSlug) || 0) + 1); continue; }
    const category = flat.get(product.categoryKey) || { key: product.categoryKey, name: product.categoryName, count: 0, groupSlug: product.groupSlug };
    category.count += 1;
    flat.set(product.categoryKey, category);
  }
  assignCategorySlugs(flat);
  for (const product of [...products, ...subItemProducts]) {
    product.categorySlug = product.treeSlug || flat.get(product.categoryKey).slug;
    delete product.categoryKey;
    delete product.treeSlug;
  }
  const entries = [];
  /**
   * Bouwt de categorie van een knoop en (eerst) haar subcategorieën.
   * @param {object} node De knoop uit de boom.
   * @param {number} depth Diepte (1 = bovenste categorie in een hoofdcategorie).
   * @param {string} groupSlug De hoofdcategorie.
   * @param {string} parentSlug De bovenliggende categorie (leeg = de hoofdcategorie zelf).
   * @returns {?object} De categorie, of null als er geen producten in zitten.
   */
  const build = (node, depth, groupSlug, parentSlug) => {
    const children = (node.children || []).map((child) => build(child, depth + 1, groupSlug, node.slug)).filter(Boolean);
    const ownCount = ownCounts.get(node.slug) || 0;
    const count = ownCount + children.reduce((total, child) => total + child.count, 0);
    if (!count) return null;
    const entry = { slug: node.slug, name: node.name, count, ownCount, groupSlug, parentSlug, depth, intro: node.intro || '', seoTitle: node.seoTitle || '', seoDescription: node.seoDescription || '', image: node.image || '', hidden: Boolean(node.hidden), loose: false, children };
    entries.push(entry);
    return entry;
  };
  const topOf = new Map();
  const rootOf = new Map();
  for (const root of tree) {
    rootOf.set(root.group, root);
    topOf.set(root.group, (root.children || []).map((child) => build(child, 1, root.group, '')).filter(Boolean));
  }
  for (const category of flat.values()) {
    const entry = { slug: category.slug, name: category.name, count: category.count, ownCount: category.count, groupSlug: category.groupSlug, parentSlug: '', depth: 1, intro: '', seoTitle: '', seoDescription: '', image: '', hidden: false, loose: true, children: [] };
    entries.push(entry);
    topOf.set(category.groupSlug, [...(topOf.get(category.groupSlug) || []), entry]);
  }
  const groups = [...GROUPS, OTHER_GROUP].map((group) => {
    // De volgorde uit de boom (Beheer) blijft staan; losse categorieën uit de webshop komen er alfabetisch achter.
    const inTree = (topOf.get(group.slug) || []).filter((category) => !category.loose);
    const loose = (topOf.get(group.slug) || []).filter((category) => category.loose).sort((left, right) => left.name.localeCompare(right.name, 'nl'));
    const members = [...inTree, ...loose];
    const root = rootOf.get(group.slug);
    return { slug: group.slug, name: root && root.name || group.name, categories: members, count: members.reduce((total, category) => total + category.count, 0), intro: root && root.intro || '', seoTitle: root && root.seoTitle || '', seoDescription: root && root.seoDescription || '', image: root && root.image || '' };
  }).filter((group) => group.categories.length);
  return { categoryList: entries.sort((left, right) => left.name.localeCompare(right.name, 'nl')), groups };
}

/**
 * Leest de waarden van een subartikel (bijv. { Maat: '25 mm' }) uit het JSON-veld.
 * @param {*} valuesJson De opgeslagen tekst.
 * @returns {Object<string, string>} Kenmerknaam → waarde, leeg bij ongeldige invoer.
 */
function subItemValuesOf(valuesJson) {
  try {
    const values = JSON.parse(valuesJson || '{}');
    return values && typeof values === 'object' && !Array.isArray(values) ? values : {};
  } catch { return {}; }
}

/** De acties in het schrijflogboek (item_specs.textLog) waarbij de eigen omschrijving van het artikel door de AI is geschreven. */
const AI_TEXT_ACTIONS = ['nieuw', 'overschreven'];

/**
 * Leest de kenmerken van een artikelgroep uit het JSON-veld en geeft de namen.
 * @param {*} attributesJson De opgeslagen tekst, bijv. '[{"name":"Maat","values":["16 mm"]}]'.
 * @returns {string[]} De kenmerknamen.
 */
function attributeNamesOf(attributesJson) {
  try {
    const attributes = JSON.parse(attributesJson || '[]');
    return Array.isArray(attributes) ? attributes.map((attribute) => String(attribute && attribute.name || '').trim()).filter(Boolean) : [];
  } catch { return []; }
}

/** The new app names the stock display choices op_voorraad and met_aantal; the shop pages know them as voorraad and aantal (TAK-0139). */
const STOCK_DISPLAY_NAMES = { op_voorraad: 'voorraad', met_aantal: 'aantal' };

/**
 * The stock display of an article in the words of the shop pages.
 * @param {*} value The stored choice (old or new name; empty = auto).
 * @returns {string} The choice as the shop pages know it.
 */
function shopStockDisplay(value) {
  const name = String(value || 'auto');
  return STOCK_DISPLAY_NAMES[name] || name;
}

/**
 * Writes every diameter + thread size in a text as "<diameter> x <thread>" ("16 mm 1/2" and `16 mm * 1/2 "` become "16 x 1/2", TAK-0141).
 * Three-dimension sizes ("63 × 32 × 63 mm") and other numbers stay as they are. Mirrors SizeFormat in the new app.
 * @param {*} text The text (name or value of a sub-article).
 * @returns {string} The text with the sizes in the fixed notation.
 */
function sizeFormat(text) {
  return String(text == null ? '' : text).replace(/(?<![\d/.,])(\d{1,3})(?:\s*mm)?\s*(?:[*xX×]\s*)?((?:\d+\s+)?\d+\/\d+|\d+(?=\s*["”″]))(?:\s*["”″])?(?![\d/]|\s*(?:cm|mtr|m|l|kg|kw|bar|mm)\b)/gu, (match, diameter, thread) => (/mm|[*xX×]/u.test(match) || /^\d+$/.test(thread) ? `${diameter} x ${thread.replace(/\s+/g, ' ').trim()}` : match));
}

/**
 * The choice text of a sub-article: values joined with " / "; a diameter with a thread size reads "<diameter> x <thread>".
 * @param {object} values The values of the sub-article (e.g. { Diameter: '16', Draadmaat: '1/2' }).
 * @returns {string} The text (empty without values).
 */
function subItemLabel(values) {
  const entries = Object.entries(values);
  const diameter = entries.find(([name]) => /^diameter$/i.test(name));
  const thread = entries.find(([name]) => /^draadmaat$/i.test(name));
  if (diameter && thread && String(diameter[1]).trim() && String(thread[1]).trim()) {
    const rest = entries.filter((entry) => entry !== diameter && entry !== thread).map(([, value]) => sizeFormat(value));
    return [`${String(diameter[1]).replace(/\s*mm$/i, '').trim()} x ${String(thread[1]).replace(/\s*["”″]$/, '').trim()}`, ...rest].join(' / ');
  }
  return entries.map(([, value]) => sizeFormat(value)).join(' / ');
}

/**
 * Bouwt de catalogus uit rijen van de database: unieke slugs voor producten
 * en categorieën, categorie-indeling en prijs inclusief btw. Subartikelen van een
 * artikelgroep (group_id) komen als één regel in `products`, met hun keuzes
 * in `subartikelen`; elk subartikel blijft los bereikbaar via `subItemProducts`.
 * @param {object[]} rows Rijen met id, code, name, unit, on_hand, updated_at, sale_price, business_price, vat_rate, categories en image (en optioneel order_pack_size, order_min_qty en price_tiers: de groothandelsvoorwaarden); bij subartikelen group_id en sub_values, bij artikelgroepen is_group=1 en attributes.
 * @param {Map<string, number>} [soldByCode] Het verkochte aantal per artikelcode (webshopverkopen), voor de meest verkochte producten.
 * @param {object[]} [tree] De categorieboom (standaard die van Aquatechshop.nl); producten waarvan een categorienaam in de boom staat komen in de diepste passende categorie.
 * @param {{ rules?: object[] }} [discountConfig] De instelling categoryDiscounts: korting per categorie voor zakelijke klanten. Een artikel met een eigen zakelijke prijs krijgt geen categoriekorting; `priceBusiness` is de prijs na korting, `priceBusinessList` die ervoor en `categoryDiscountPct` de korting.
 * @returns {{ products: object[], subItemProducts: object[], categories: object[], groups: object[], featured: object[], bestsellers: object[] }} products (slug, code, name, unit, categorySlug, categoryName, groupSlug, priceExcl, priceIncl, vatRate, inStock, image; bij een artikelgroep met subartikelen ook `subartikelen` [{ slug, code, label, meta, priceIncl, inStock, image }] en `attributeName`, met de laagste prijs en op voorraad als een subartikel dat is) en categories (alle categorieën plat: slug, name, count = producten inclusief subcategorieën, ownCount, groupSlug, parentSlug, depth, intro, image, hidden en children = de subcategorieën als objecten) op naam gesorteerd; subItemProducts = de subartikelen als gewoon product (met parentSlug en groupName); groups = hoofdcategorieën met hun bovenste categorieën (slug, name, categories, count, intro, image); featured = uitgelichte producten; bestsellers = de meest verkochte producten met foto (leeg zonder verkopen).
 */
function buildCatalog(rows, soldByCode = new Map(), tree = DEFAULT_TREE, discountConfig = {}) {
  const categoryDiscountOf = resolverFor(tree, discountConfig);
  const today = ItemPromo.todayOf();
  /**
   * Sorteert op naam, bij gelijke namen op artikelcode.
   * @param {object} left Het eerste product of de eerste rij.
   * @param {object} right Het tweede product of de tweede rij.
   * @returns {number} Negatief, nul of positief.
   */
  const compareByName = (left, right) => String(left.name).localeCompare(String(right.name), 'nl') || String(left.code).localeCompare(String(right.code), 'nl');
  const groupRows = new Map(rows.filter((row) => Number(row.is_group)).map((row) => [row.id, row]));
  const itemRows = rows.filter((row) => !Number(row.is_group)).sort(compareByName);
  const usedSlugs = new Set();
  /**
   * Geeft een unieke slug die volgt uit naam én artikelcode (de code is uniek en
   * blijft gelijk), zodat de url van een artikel niet verandert als er artikelen
   * bijkomen. De code blijft volledig buiten de afkapping; alleen de naam wordt ingekort.
   * @param {string} name De naam.
   * @param {string} code De artikelcode.
   * @returns {string} De slug.
   */
  const uniqueSlug = (name, code) => {
    const codeSlug = slugify(code);
    const namePart = slugify(name).slice(0, Math.max(0, 80 - codeSlug.length - 1)).replace(/-+$/g, '');
    const base = [namePart, codeSlug].filter(Boolean).join('-') || 'artikel';
    let slug = base;
    for (let counter = 2; usedSlugs.has(slug); counter += 1) slug = `${base}-${counter}`;
    usedSlugs.add(slug);
    return slug;
  };
  /**
   * Hoeveel stuks er te bestellen zijn (voorraad min reserveringen, naar beneden afgerond): alleen met voorraadbeheer, anders onbekend.
   * @param {object} row Artikelrij met on_hand, reserved en stock_managed.
   * @returns {?number} Het aantal (nooit negatief), of null zonder voorraadbeheer.
   */
  const stockQtyOf = (row) => (Number(row.stock_managed) === 0 ? null : Math.max(0, Math.floor(Math.round((Number(row.on_hand) - Number(row.reserved || 0)) * 1000) / 1000)));
  /**
   * Of een artikel op voorraad is: met voorraadbeheer stand min gereserveerd boven nul; zonder
   * voorraadbeheer (stock_managed = 0, bijvoorbeeld uit de webshop overgenomen zonder aantal) de
   * status uit het gekoppelde webshopproduct (zonder koppeling: op voorraad).
   * @param {object} row Artikelrij met on_hand, reserved, stock_managed en shop_in_stock.
   * @returns {boolean} true als te bestellen.
   */
  const stockOf = (row) => (Number(row.stock_managed) === 0
    ? row.shop_in_stock == null || Boolean(Number(row.shop_in_stock))
    : Math.round((Number(row.on_hand) - Number(row.reserved || 0)) * 1000) / 1000 > 0);

  /**
   * Bepaalt de plek van een product in de indeling: de diepste categorie uit de boom waarvan de
   * naam bij de categorieën van het webshopproduct past; anders de eerste categorienaam als losse
   * categorie in de hoofdcategorie die bij haar naam past. Staat alleen een hoofdcategorie genoemd,
   * dan komt het product in "Overig" van die hoofdcategorie.
   * @param {*} categoriesJson Het JSON-veld met categorienamen.
   * @returns {{ categoryKey: string, categoryName: string, groupSlug: string, treeSlug?: string }} De plek (categoryKey is voor het tellen en wordt later vervangen door categorySlug).
   */
  const placementOf = (categoriesJson) => {
    const names = categoryNamesOf(categoriesJson);
    const place = placeIn(tree, names);
    if (place && !place.root) return { categoryKey: `boom:${place.node.slug}`, categoryName: place.node.name, groupSlug: place.group, treeSlug: place.node.slug };
    if (place) return { categoryKey: `overig:${place.group}`, categoryName: FALLBACK_CATEGORY, groupSlug: place.group };
    const categoryName = names[0] || FALLBACK_CATEGORY;
    return { categoryKey: categoryName.toLowerCase(), categoryName, groupSlug: groupOf(categoryName).slug };
  };

  /**
   * Zet een rij van de database om in een product (zonder categorie-indeling).
   * @param {object} row De rij.
   * @returns {object} Het product.
   */
  const toProduct = (row) => {
    const regularExcl = Number(row.sale_price);
    const vatRate = Number(row.vat_rate ?? 21);
    // Tijdelijke prijsaanpassing (TAK-0013): de particuliere prijs volgt de aanpassing, de brutoprijs blijft de basis voor de zakelijke prijs.
    const applied = ItemPromo.applyTo(regularExcl, ItemPromo.fromRow(row), today);
    const priceExcl = applied.priceExcl;
    // De prijs voor een zakelijke klant (excl. btw): de zakelijke prijs van het artikel, anders de brutoprijs (nooit de actieprijs).
    const priceBusiness = Math.round((row.business_price != null ? Number(row.business_price) : regularExcl) * 100) / 100;
    const regularIncl = Math.round(regularExcl * (1 + vatRate / 100) * 100) / 100;
    const priceIncl = Math.round(priceExcl * (1 + vatRate / 100) * 100) / 100;
    return {
      // Alleen een verlaging toont de bezoeker als aanbieding (doorgestreepte prijs, percentage en bedrag incl. btw); een verhoging is onzichtbaar.
      promo: applied.lowered ? { percent: applied.percent, regularIncl, saveIncl: Math.round((regularIncl - priceIncl) * 100) / 100, regularExcl: Math.round(regularExcl * 100) / 100, saveExcl: Math.round((regularExcl - priceExcl) * 100) / 100 } : null,
      promoCapExcl: applied.lowered ? applied.priceExcl : null,
      slug: uniqueSlug(row.name, row.code), itemId: String(row.id), code: String(row.code), aliases: String(row.aliases || ''), name: sizeFormat(decodeHtmlEntities(row.name)), unit: String(row.unit || 'st'),
      ...placementOf(row.categories), priceExcl, vatRate,
      priceIncl,
      priceBusiness, priceBusinessIncl: Math.round(priceBusiness * (1 + vatRate / 100) * 100) / 100,
      explicitBusinessPrice: row.business_price != null,
      // Alleen "Niet leverbaar" haalt de beschikbaarheid naar beneden (pagina, feed, knop); de andere weergaves veranderen alleen de tekst, de echte voorraad blijft bestellen bepalen.
      inStock: row.stock_display === 'niet_leverbaar' ? false : stockOf(row), stockQty: stockQtyOf(row), stockDisplay: shopStockDisplay(row.stock_display), stockDisplayDays: row.stock_display_days == null ? null : Number(row.stock_display_days), image: imageOf(row), updatedAt: String(row.updated_at || '').slice(0, 10),
      // Groothandelsvoorwaarden (alleen gebruikt op de groothandelspagina's): verpakkingseenheid, minimale afname en staffels.
      packSize: Number(row.order_pack_size) || 1, minimum: Wholesale.minimumOf({ packSize: row.order_pack_size, orderMinQty: row.order_min_qty }), tiers: Wholesale.tiersOf(row.price_tiers),
    };
  };
  /**
   * Past de categoriekorting voor zakelijke klanten toe op een product of subartikel (na het bepalen van de categorie):
   * zet `priceBusinessList` (de prijs ervoor), `categoryDiscountPct` en verlaagt `priceBusiness`. Een artikel met een
   * eigen zakelijke prijs blijft ongemoeid.
   * @param {object} product Het product (met treeSlug, priceBusiness en explicitBusinessPrice).
   * @returns {void}
   */
  const applyCategoryDiscount = (product) => {
    const pct = product.explicitBusinessPrice ? 0 : categoryDiscountOf(product.treeSlug);
    product.priceBusinessList = product.priceBusiness;
    product.categoryDiscountPct = pct;
    if (pct > 0) product.priceBusiness = Math.round(product.priceBusiness * (1 - pct / 100) * 100) / 100;
    // Vangnet bij een actie: een zakelijke klant betaalt nooit meer dan de particuliere actieprijs.
    if (product.promoCapExcl != null) product.priceBusiness = Math.min(product.priceBusiness, Math.round(product.promoCapExcl * 100) / 100);
    if (pct <= 0 && product.promoCapExcl == null) return;
    product.priceBusinessIncl = Math.round(product.priceBusiness * (1 + product.vatRate / 100) * 100) / 100;
  };
  const standalone = [];
  const subItemsOfGroup = new Map();
  const subItemProducts = [];
  for (const row of itemRows) {
    const product = toProduct(row);
    const articleGroup = row.group_id ? groupRows.get(row.group_id) : null;
    if (!articleGroup) { applyCategoryDiscount(product); standalone.push(product); continue; }
    product.values = subItemValuesOf(row.sub_values);
    product.groupName = decodeHtmlEntities(articleGroup.name);
    subItemProducts.push(product);
    subItemsOfGroup.set(articleGroup.id, [...(subItemsOfGroup.get(articleGroup.id) || []), product]);
  }
  const listing = [...standalone];
  for (const [groupId, subItems] of subItemsOfGroup) {
    const articleGroup = groupRows.get(groupId);
    subItems.sort((left, right) => Object.values(left.values).join(' ').localeCompare(Object.values(right.values).join(' '), 'nl', { numeric: true }) || compareByName(left, right));
    const attributeNames = attributeNamesOf(articleGroup.attributes);
    const placement = articleGroup.categories ? placementOf(articleGroup.categories) : { categoryKey: subItems[0].categoryKey, categoryName: subItems[0].categoryName, groupSlug: subItems[0].groupSlug, treeSlug: subItems[0].treeSlug };
    // Een subartikel ligt in de categorie van zijn artikelgroep: pas daarmee de categoriekorting toe, vóór de laagste prijs wordt bepaald.
    for (const subItem of subItems) { subItem.treeSlug = placement.treeSlug; applyCategoryDiscount(subItem); }
    const cheapest = subItems.reduce((lowest, subItem) => (subItem.priceIncl < lowest.priceIncl ? subItem : lowest), subItems[0]);
    const cheapestBusiness = subItems.reduce((lowest, subItem) => (subItem.priceBusiness < lowest.priceBusiness ? subItem : lowest), subItems[0]);
    const group = {
      slug: uniqueSlug(articleGroup.name, articleGroup.code), itemId: String(articleGroup.id), code: String(articleGroup.code), aliases: String(articleGroup.aliases || ''), name: sizeFormat(decodeHtmlEntities(articleGroup.name)), unit: String(articleGroup.unit || subItems[0].unit),
      ...placement,
      priceExcl: cheapest.priceExcl, vatRate: cheapest.vatRate, priceIncl: cheapest.priceIncl, promo: cheapest.promo,
      priceBusiness: cheapestBusiness.priceBusiness, priceBusinessIncl: cheapestBusiness.priceBusinessIncl,
      updatedAt: [String(articleGroup.updated_at || '').slice(0, 10), ...subItems.map((subItem) => subItem.updatedAt)].sort().pop(),
      inStock: subItems.some((subItem) => subItem.inStock), image: imageOf(articleGroup) || (subItems.find((subItem) => subItem.image) || {}).image || '',
      attributeName: attributeNames.length === 1 ? attributeNames[0] : 'Uitvoeringen',
      subItems: subItems.map((subItem) => ({
        slug: subItem.slug, itemId: subItem.itemId, code: subItem.code, name: subItem.name, aliases: subItem.aliases, label: subItemLabel(subItem.values) || subItem.code,
        meta: Object.entries(subItem.values).map(([name, value]) => `${name}: ${sizeFormat(value)}`).join(' | '),
        priceIncl: subItem.priceIncl, priceExcl: subItem.priceExcl, promo: subItem.promo, priceBusiness: subItem.priceBusiness, priceBusinessIncl: subItem.priceBusinessIncl, vatRate: subItem.vatRate, inStock: subItem.inStock, stockQty: subItem.stockQty, stockDisplay: subItem.stockDisplay, stockDisplayDays: subItem.stockDisplayDays, image: subItem.image || imageOf(articleGroup),
      })),
    };
    for (const subItem of subItems) {
      subItem.articleGroupSlug = group.slug;
      subItem.categoryKey = group.categoryKey; subItem.categoryName = group.categoryName; subItem.groupSlug = group.groupSlug; subItem.treeSlug = group.treeSlug;
    }
    listing.push(group);
  }
  const products = listing.sort(compareByName);
  const { categoryList, groups } = arrangeCategories(products, subItemProducts, tree);
  /**
   * Het verkochte aantal van een product (bij een artikelgroep de subartikelen samen).
   * @param {object} product Een product van de catalogus.
   * @returns {number} Het aantal.
   */
  const soldOf = (product) => (product.subItems ? product.subItems.reduce((total, subItem) => total + (soldByCode.get(subItem.code) || 0), 0) : soldByCode.get(product.code) || 0);
  const bestsellers = products.filter((product) => product.image && soldOf(product) > 0)
    .sort((left, right) => soldOf(right) - soldOf(left) || compareByName(left, right)).slice(0, FEATURED_COUNT);
  // Per artikelcode de categoriekorting voor zakelijke klanten (voor de winkelwagen, zie web-orders.js priceCart).
  const discountByCode = new Map([...standalone, ...subItemProducts].filter((product) => product.categoryDiscountPct > 0).map((product) => [product.code, product.categoryDiscountPct]));
  return { products, subItemProducts, categories: categoryList, groups, featured: pickFeatured(products), bestsellers, discountByCode };
}

// De catalogus van een omgeving (parameters: tenant, tenant): niet-gearchiveerde artikelen met verkoopprijs die naar de
// webshop mogen, met reservering, categorie en afbeelding van het gekoppelde webshopproduct.
// Staat een artikel in een eigen categorie (hoofd, tweede en derde, TAK-0005 en TAK-0017), dan bepaalt die de plek in de webshop en niet de categorie uit het webshopproduct.
const CATALOG_SQL = `SELECT i.id, i.code, i.name, i.unit, i.on_hand, i.stock_managed, p.in_stock AS shop_in_stock, i.group_id, i.is_group, i.attributes, i.sub_values, COALESCE(r.qty, 0) AS reserved, i.sale_price, i.business_price, i.promo_kind, i.promo_value, i.promo_from, i.promo_until, i.vat_rate, i.image_id, i.order_pack_size, i.order_min_qty, i.price_tiers, i.stock_display, i.stock_display_days, i.updated_at, CASE WHEN ic.id IS NOT NULL THEN to_jsonb(array_remove(ARRAY[ic.name, icm.name, icg.name], NULL))::text WHEN p.categories IS NULL OR p.categories IN ('', '[]') THEN i.shop_categories ELSE p.categories END AS categories, p.image,
        (SELECT string_agg(a.alias, ' ') FROM item_aliases a WHERE a.tenant_id = i.tenant_id AND a.item_id = i.id) AS aliases
        FROM stock_items i
        LEFT JOIN (SELECT item_id, SUM(qty) AS qty FROM stock_reservations WHERE tenant_id = ? GROUP BY item_id) r ON r.item_id = i.id
        LEFT JOIN shop_products p ON p.tenant_id = i.tenant_id AND p.id = i.shop_product_id
        LEFT JOIN item_categories ic ON ic.tenant_id = i.tenant_id AND ic.id = i.category_id
        LEFT JOIN item_categories icm ON icm.tenant_id = ic.tenant_id AND icm.id = ic.parent_id
        LEFT JOIN item_categories icg ON icg.tenant_id = icm.tenant_id AND icg.id = icm.parent_id
        WHERE i.tenant_id = ? AND i.archived = 0 AND ((i.shop_sync = 1 AND i.is_group = 0 AND i.sale_price IS NOT NULL) OR i.is_group = 1)`;
// Meest verkocht (parameters: tenant, vanaf): afboekingen van webshopverkopen (eigen bestellingen en de oude webshop).
const SOLD_SQL = `SELECT i.code, SUM(-m.qty) AS qty FROM stock_movements m JOIN stock_items i ON i.tenant_id = m.tenant_id AND i.id = m.item_id
        WHERE m.tenant_id = ? AND m.created_at >= ? AND m.kind = 'afboeking' AND m.qty < 0 AND (m.source = 'webshop' OR m.source LIKE 'bestelling:%')
        GROUP BY i.code`;

/**
 * Vanaf wanneer verkopen meetellen voor *meest verkocht*: de laatste 180 dagen.
 * @returns {string} Het moment als ISO-tekst.
 */
const soldSince = () => new Date(Date.now() - 180 * 24 * 3600 * 1000).toISOString();

/**
 * Maakt de gegevenslaag van de webshop, met een korte cache per omgeving
 * (de pagina's zijn openbaar: niet bij elk bezoek een databasequery).
 * @param {object} db De database.
 * @param {{ treeOf?: Function, discountsOf?: Function, relatedOf?: ?Function, relatedWarmOf?: ?Function }} [options] treeOf(tenantId, preview) = de categorieboom van een omgeving (uit Beheer; zonder de standaardboom); discountsOf(tenantId) = de instelling categoryDiscounts (korting per categorie voor zakelijke klanten).
 * @returns {{ catalogOf: Function, warm: Function, leadInfoOf: Function, detailsOf: Function, packagingsOf: Function, publicPackagingsOf: Function, clearCache: Function }} catalogOf(tenantId, { preview }), warm(tenantId), detailsOf, packagingsOf en clearCache().
 */
function createStorefrontData(db, { treeOf = () => DEFAULT_TREE, discountsOf = () => ({}), relatedOf = null, relatedWarmOf = null } = {}) {
  const cache = new Map();
  // Omschrijvingen per productpagina (en de hele feed) met dezelfde bewaartijd als de catalogus, zodat een
  // productpagina met een warme cache geen query kost (1 uit de audit van 1.7.3). Begrensd in aantal.
  const detailsCache = new Map();
  // Verpakkingen per productpagina (zelfde bewaartijd en begrenzing).
  const packagingCache = new Map();
  // Levertijdgegevens per productpagina (zelfde bewaartijd en begrenzing).
  const leadCache = new Map();
  // Gerelateerde artikelen per omgeving (zelfde bewaartijd): code → { fits, together } (artikelcodes), zie relatedFor.
  const relatedCache = new Map();
  // Lopende opvragingen van warm per omgeving (één tegelijk).
  const warming = new Map();
  // Telt elke clearCache: een opvraging die begon vóór het wissen, vult de cache daarna niet met oude gegevens.
  let generation = 0;
  return {
    /**
     * De catalogus van een omgeving: niet-gearchiveerde voorraadartikelen met
     * verkoopprijs die naar de webshop mogen (shop_sync), met categorie en
     * afbeelding van het gekoppelde webshopproduct. Eén query.
     * @param {string} tenantId De omgeving.
     * @param {{ preview?: boolean, stale?: boolean }} [options] preview = met het concept van de categorieboom (niet onthouden); stale = een verlopen catalogus van hoogstens twee minuten oud is goed (alleen voor het tonen van pagina's; de verversing loopt op de achtergrond via warm).
     * @returns {{ products: object[], categories: object[], groups: object[], featured: object[], bestsellers: object[] }} Zie buildCatalog.
     */
    catalogOf(tenantId, { preview = false, stale = false } = {}) {
      const tree = treeOf(tenantId, preview);
      const discounts = discountsOf(tenantId);
      const discountKey = JSON.stringify(discounts);
      const cached = !preview && cache.get(tenantId);
      // Een andere boom (na publiceren) of andere kortingen geven een nieuwe catalogus, ook binnen de cachetijd.
      if (cached && cached.until > Date.now() && cached.tree === tree && cached.discountKey === discountKey) return cached.catalog;
      if (stale && db.async && cached && cached.until + STALE_MS > Date.now() && cached.tree === tree && cached.discountKey === discountKey) return cached.catalog;
      const rows = db.prepare(CATALOG_SQL).all(tenantId, tenantId);
      const sold = db.prepare(SOLD_SQL).all(tenantId, soldSince());
      const catalog = buildCatalog(rows, new Map(sold.map((row) => [String(row.code), Number(row.qty)])), tree, discounts);
      if (!preview) cache.set(tenantId, { catalog, tree, discountKey, until: Date.now() + CACHE_MS });
      return catalog;
    },
    /**
     * Vult de cache van de gepubliceerde catalogus alvast via db.async (met PostgreSQL de pool, beide queries tegelijk),
     * zodat een shop-pagina daarna catalogOf zonder query uit het geheugen haalt en de hoofdthread niet stilstaat. Doet
     * niets als de cache nog geldig is; gelijktijdige verzoeken wachten op dezelfde opvraging. Met allowStale en een
     * verlopen catalogus van hoogstens twee minuten oud komt het antwoord meteen en loopt de verversing op de achtergrond.
     * @param {string} tenantId De omgeving.
     * @param {{ allowStale?: boolean }} [options] allowStale = een verlopen catalogus mag nog dienen (alleen om pagina's te tonen).
     * @returns {Promise<void>}
     */
    warm(tenantId, { allowStale = false } = {}) {
      if (!db.async) return Promise.resolve();
      const tree = treeOf(tenantId, false);
      const discounts = discountsOf(tenantId);
      const discountKey = JSON.stringify(discounts);
      const cached = cache.get(tenantId);
      if (cached && cached.until > Date.now() && cached.tree === tree && cached.discountKey === discountKey) return Promise.resolve();
      const running = warming.get(tenantId);
      const usable = allowStale && cached && cached.until + STALE_MS > Date.now() && cached.tree === tree && cached.discountKey === discountKey;
      if (running) return usable ? Promise.resolve() : running;
      const started = generation;
      const job = Promise.all([db.async.all(CATALOG_SQL, tenantId, tenantId), db.async.all(SOLD_SQL, tenantId, soldSince()), relatedWarmOf ? relatedWarmOf(tenantId).catch(() => null) : null])
        .then(([rows, sold, related]) => {
          if (started !== generation) return;
          if (related) relatedCache.set(tenantId, { related, until: Date.now() + CACHE_MS });
          const catalog = buildCatalog(rows, new Map(sold.map((row) => [String(row.code), Number(row.qty)])), tree, discounts);
          cache.set(tenantId, { catalog, tree, discountKey, until: Date.now() + CACHE_MS });
        })
        .finally(() => warming.delete(tenantId));
      warming.set(tenantId, job);
      if (usable) {
        job.catch(() => {});
        return Promise.resolve();
      }
      return job;
    },
    /**
     * Omschrijving en specificaties per artikelcode voor de productpagina of de feed (12): eigen tekst, anders die van
     * het webshopproduct, anders die van de artikelgroep. Eén query (niet in de catalogus, want die staat in het geheugen).
     * @param {string} tenantId De omgeving.
     * @param {string[]|null} [codes] Alleen deze codes (de productpagina: het artikel en zijn subartikelen); null = alle artikelen (de feed).
     * @returns {Map<string, { description: string, specifications: object[] }>} Per code wat de shop toont.
     */
    detailsOf(tenantId, codes = null) {
      const wanted = Array.isArray(codes) ? [...new Set(codes.map(String))].slice(0, 500) : null;
      if (wanted && !wanted.length) return new Map();
      const cacheKey = `${tenantId}|${wanted ? wanted.join('|') : '*'}`;
      const hit = detailsCache.get(cacheKey);
      if (hit && hit.until > Date.now()) return hit.details;
      const details = readDetails(tenantId, wanted);
      if (detailsCache.size >= DETAILS_CACHE_MAX) detailsCache.delete(detailsCache.keys().next().value);
      detailsCache.set(cacheKey, { details, until: Date.now() + CACHE_MS });
      return details;
    },
    /**
     * De verpakkingen die voor iedereen zijn, per artikelcode (voor de sitemap: elke verpakking heeft een eigen pagina).
     * @param {string} tenantId De omgeving.
     * @returns {Map<string, { code: string }[]>} Per artikelcode de verpakkingen met doelgroep iedereen (artikelen zonder verpakking ontbreken).
     */
    publicPackagingsOf(tenantId) {
      const rows = db.prepare(`SELECT i.code AS item_code, p.code FROM item_packagings p
        JOIN stock_items i ON i.tenant_id = p.tenant_id AND i.id = p.item_id
        WHERE p.tenant_id = ? AND p.active = 1 AND p.audience = 'iedereen' AND i.archived = 0 ORDER BY i.code, p.factor, p.code`).all(tenantId);
      const packagings = new Map();
      for (const row of rows) packagings.set(row.item_code, [...(packagings.get(row.item_code) || []), { code: row.code }]);
      return packagings;
    },
    /**
     * De actieve verpakkingen (doos, pallet) van artikelen, voor de keuze op de productpagina. Eén query per
     * productpagina, daarna uit het geheugen. Welke verpakking een bezoeker mag zien bepaalt de aanroeper (doelgroep).
     * @param {string} tenantId De omgeving.
     * @param {string[]} codes Artikelcodes (het artikel of zijn subartikelen).
     * @returns {Map<string, { code: string, name: string, factor: number, audience: string }[]>} Per artikelcode de verpakkingen, kleinste eerst (artikelen zonder verpakking ontbreken).
     */
    packagingsOf(tenantId, codes) {
      const wanted = [...new Set(codes.map(String))].slice(0, 500);
      if (!wanted.length) return new Map();
      const cacheKey = `${tenantId}|${wanted.join('|')}`;
      const hit = packagingCache.get(cacheKey);
      if (hit && hit.until > Date.now()) return hit.packagings;
      const rows = db.prepare(`SELECT i.code AS item_code, p.code, p.name, p.factor, p.audience FROM item_packagings p
        JOIN stock_items i ON i.tenant_id = p.tenant_id AND i.id = p.item_id
        WHERE p.tenant_id = ? AND p.active = 1 AND i.archived = 0 AND i.code IN (${wanted.map(() => '?').join(',')}) ORDER BY p.factor, p.code`).all(tenantId, ...wanted);
      const packagings = new Map();
      for (const row of rows) packagings.set(row.item_code, [...(packagings.get(row.item_code) || []), { code: row.code, name: row.name, factor: Number(row.factor), audience: row.audience }]);
      if (packagingCache.size >= DETAILS_CACHE_MAX) packagingCache.delete(packagingCache.keys().next().value);
      packagingCache.set(cacheKey, { packagings, until: Date.now() + CACHE_MS });
      return packagings;
    },
    /**
     * De gegevens waaruit de levertijd van een artikel volgt als de standaard van de bezorgmethode niet geldt: de eigen levertijd van het
     * artikel, de levertijd van de voorkeursleverancier en de vroegste verwachte datum van een openstaande inkooporder. Eén query per
     * productpagina, daarna uit het geheugen.
     * @param {string} tenantId De omgeving.
     * @param {string[]} codes Artikelcodes (het artikel of zijn subartikelen).
     * @param {{ fresh?: boolean }} [options] `fresh` slaat het geheugen over (Beheer wil direct zien wat net is opgeslagen).
     * @returns {Map<string, { override: ?{ min: number, max: number }, supplierLeadDays: ?number, expectedDate: string, itemRules: *, groupRules: * }>} Per artikelcode (een artikel zonder gegevens ontbreekt niet: de waarden zijn dan leeg).
     */
    leadInfoOf(tenantId, codes, { fresh = false } = {}) {
      const wanted = [...new Set(codes.map(String))].slice(0, 500);
      if (!wanted.length) return new Map();
      const cacheKey = `${tenantId}|${wanted.join('|')}`;
      const hit = leadCache.get(cacheKey);
      if (!fresh && hit && hit.until > Date.now()) return hit.info;
      const rows = db.prepare(`SELECT i.code, i.lead_days_min, i.lead_days_max, i.delivery_rules, (SELECT p.delivery_rules FROM stock_items p WHERE p.tenant_id = i.tenant_id AND p.id = i.group_id) AS parent_delivery_rules,
          (SELECT l.lead_days FROM item_suppliers l WHERE l.tenant_id = i.tenant_id AND l.item_id = i.id AND l.lead_days IS NOT NULL ORDER BY l.preferred DESC, l.lead_days LIMIT 1) AS supplier_lead_days,
          (SELECT MIN(p.expected_date) FROM purchase_order_lines l JOIN purchase_orders p ON p.tenant_id = l.tenant_id AND p.id = l.order_id
            WHERE l.tenant_id = i.tenant_id AND l.item_id = i.id AND p.status IN ('besteld', 'deels_ontvangen') AND l.received_qty < l.qty AND p.expected_date <> '') AS expected_date
        FROM stock_items i WHERE i.tenant_id = ? AND i.code IN (${wanted.map(() => '?').join(',')})`).all(tenantId, ...wanted);
      const info = new Map(rows.map((row) => [row.code, {
        override: row.lead_days_min == null ? null : { min: Number(row.lead_days_min), max: Number(row.lead_days_max) },
        supplierLeadDays: row.supplier_lead_days == null ? null : Number(row.supplier_lead_days), expectedDate: String(row.expected_date || ''),
        itemRules: row.delivery_rules, groupRules: row.parent_delivery_rules,
      }]));
      if (leadCache.size >= DETAILS_CACHE_MAX) leadCache.delete(leadCache.keys().next().value);
      leadCache.set(cacheKey, { info, until: Date.now() + CACHE_MS });
      return info;
    },
    /**
     * De gerelateerde artikelen (Past bij en Vaak samen besteld) van een omgeving als artikelcodes, uit het geheugen (gevuld door warm; zonder stand een lege lijst). Wat zichtbaar en leverbaar is bepaalt de aanroeper met de catalogus.
     * @param {string} tenantId De omgeving.
     * @returns {Map<string, { fits: string[], together: string[] }>} Per artikelgroepcode; leeg zonder deze functie.
     */
    relatedFor(tenantId) {
      if (!relatedOf) return new Map();
      // Alleen het geheugen: de async warm-taak ververst het, zodat de productpagina nooit zelf queries doet (ook niet bij een verlopen of ontbrekende stand).
      const hit = relatedCache.get(tenantId);
      return hit ? hit.related : new Map();
    },
    /**
     * Wist de cache (tests).
     * @returns {void}
     */
    clearCache() { generation++; cache.clear(); detailsCache.clear(); packagingCache.clear(); leadCache.clear(); relatedCache.clear(); },
  };

  /**
   * Leest de omschrijving en specificaties uit de database (zie detailsOf).
   * @param {string} tenantId De omgeving.
   * @param {string[]|null} wanted De codes, of null voor alle artikelen.
   * @returns {Map<string, { description: string, specifications: object[] }>} Per code wat de shop toont.
   */
  function readDetails(tenantId, wanted) {
    const filter = wanted ? ` AND (i.code IN (${wanted.map(() => '?').join(',')}) OR i.id IN (SELECT v.group_id FROM stock_items v WHERE v.tenant_id = ? AND v.code IN (${wanted.map(() => '?').join(',')})))` : '';
    const rows = db.prepare(`SELECT i.id, i.code, i.group_id, i.description, i.specifications, i.seo_title, i.seo_description, i.brand, i.ean, p.description AS shop_description, p.attributes AS shop_attributes,
        (SELECT CASE WHEN s.specs LIKE '%"textLog":{"action":"nieuw"%' THEN 'nieuw' WHEN s.specs LIKE '%"textLog":{"action":"overschreven"%' THEN 'overschreven' END FROM item_specs s WHERE s.tenant_id = i.tenant_id AND s.item_id = i.id) AS text_action,
        (SELECT SUBSTRING(s.specs FROM '"textHash":"([0-9a-f]{16})"') FROM item_specs s WHERE s.tenant_id = i.tenant_id AND s.item_id = i.id) AS text_hash
      FROM stock_items i LEFT JOIN shop_products p ON p.tenant_id = i.tenant_id AND p.id = i.shop_product_id
      WHERE i.tenant_id = ? AND i.archived = 0${filter}`).all(tenantId, ...(wanted ? [...wanted, tenantId, ...wanted] : []));
    // Een door de AI geschreven omschrijving (bulkrun, Teksten) toont de shop niet meer (zolang ze nog gelijk is aan wat de AI schreef: een handmatig aangepaste tekst blijft staan; oudere logregels zonder vingerafdruk gelden als AI-tekst): de winkel laat alleen de specificaties zien. De tekst blijft in de database (terugzetten kan); een webshoptekst die ervoor stond komt weer tevoorschijn.
    /**
     * De rij zoals de shop haar toont: zonder de eigen omschrijving als de AI die schreef.
     * @param {object} row De rij van het artikel.
     * @returns {object} De rij.
     */
    const shown = (row) => (AI_TEXT_ACTIONS.includes(row.text_action) && (!row.text_hash || row.text_hash === ItemDetails.textHash(row.description)) ? { ...row, description: '' } : row);
    const documents = publicDocumentsOf(tenantId, rows.map((row) => row.id));
    const articleGroups = new Map(rows.filter((row) => !row.group_id).map((row) => [row.id, { ...ItemDetails.shownDetails(shown(row)), documents: documents.get(row.id) || [] }]));
    return new Map(rows.map((row) => [row.code, row.group_id
      ? { ...ItemDetails.shownDetails(shown(row), articleGroups.get(row.group_id) || null), documents: [...(documents.get(row.id) || []), ...(documents.get(row.group_id) || [])] }
      : articleGroups.get(row.id)]));
  }

  /**
   * De PDF's die op de productpagina getoond mogen worden (zonder inhoud), per artikel-id.
   * @param {string} tenantId De omgeving.
   * @param {string[]} itemIds De artikel-id's.
   * @returns {Map<string, { id: string, name: string, pages: number, size: number }[]>} Per artikel de openbare PDF's, oudste eerst.
   */
  function publicDocumentsOf(tenantId, itemIds) {
    if (!itemIds.length) return new Map();
    const rows = db.prepare('SELECT id, item_id, name, pages, size FROM item_documents WHERE tenant_id = ? AND public = 1 AND item_id = ANY(?::uuid[]) ORDER BY created_at, id').all(tenantId, itemIds);
    const byItem = new Map();
    for (const row of rows) byItem.set(row.item_id, [...(byItem.get(row.item_id) || []), { id: row.id, name: row.name, pages: Number(row.pages), size: Number(row.size) }]);
    return byItem;
  }
}

const GROUP_SLUGS = [...GROUPS.map((group) => group.slug), OTHER_GROUP.slug];
/** Naam per hoofdcategorie (slug → naam), voor de keuzelijst in Beheer. */
const GROUP_NAMES = Object.fromEntries([...GROUPS, OTHER_GROUP].map((group) => [group.slug, group.name]));

module.exports = { sizeFormat, shopStockDisplay, GROUP_SLUGS, GROUP_NAMES, createStorefrontData, buildCatalog, slugify, categoryNameOf, categoryNamesOf, groupOf, safeImageUrl, imageOf, CACHE_MS };
