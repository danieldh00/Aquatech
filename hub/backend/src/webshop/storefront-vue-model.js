// View model of the product page for the Vue page in the new stack (ADR 0154, Melding: TAK-0151).
// Resolves exactly what the old productPage() in storefront-pages.js decides for one request (chosen subartikel,
// packaging, stock text, prices, SEO head data, analytics items) and returns it as plain JSON. No HTML: the Vue
// components in frontend/shop/ draw the page from this, so the markup lives in one place. Money, stock rules,
// JSON-LD and analytics items are computed here (ADR 0016: no money calculation in the frontend).
// The contract is frontend/shop/model.ts; a field added here goes there too.

// @ts-check
const path = require('path');
const { version: SHOP_VERSION } = require('../../package.json');
const { LEGAL_SLUGS, LEGAL_TITLES } = require('./legal-pages');
const Knowledge = require('./storefront-knowledge-core');
const { FOOTER_METHODS } = require('./mollie');
const PackPrice = require('./pack-price');
const Seo = require('./seo');
const Analytics = require('./shop-analytics');
const StockDisplay = require('./stock-display');
const { specQuery } = require('./storefront-spec-filters');
const { formatPrice, MAX_SEARCH_RESULTS, phoneLink, PAGE_SIZE, SORTS, chainTo, productCount, isIrrigationGroup, packagingsOfShown, stockLabelOf } = require('./storefront-pages');
const { FRONTEND_DIR } = require('../paths');
const DescriptionFormat = require(path.join(FRONTEND_DIR, 'shared', 'description-format.js'));

/** Shop name in titles and JSON-LD (the same constant as in storefront-pages.js). */
const SHOP_NAME = 'Aquatechshop.nl';

/** The fields of a catalog product or subartikel that a product card or the page reads. */
/** Item fields that only a business customer may see. */
const BUSINESS_FIELDS = ['priceBusiness', 'priceBusinessIncl'];
const ITEM_FIELDS = ['code', 'name', 'label', 'meta', 'slug', 'unit', 'image', 'inStock', 'priceIncl', 'priceExcl', 'priceBusiness', 'priceBusinessIncl', 'vatRate', 'promo', 'itemId', 'categoryName', 'categorySlug', 'attributeName'];

/**
 * Copies the fields of a catalog item that the page uses (a missing field stays missing).
 * The business price fields only go along for a business customer: any other visitor never gets them in the model, so a page can never show or leak them.
 * @param {Record<string, any>} item A product or subartikel from the catalog.
 * @param {boolean} business Whether the visitor is a business customer.
 * @returns {Record<string, any>} The item with only the page fields and its stockLabel (subItems included, one level deep).
 */
function pickItem(item, business) {
  /** @type {Record<string, any>} */
  const picked = {};
  for (const field of ITEM_FIELDS) {
    if (!business && BUSINESS_FIELDS.includes(field)) continue;
    if (item[field] !== undefined) picked[field] = item[field];
  }
  // The stock line of a card (TAK-0156): resolved here like the old card does, so both show the same text.
  if (item.inStock !== undefined) picked.stockLabel = stockLabelOf(item);
  if (Array.isArray(item.subItems)) picked.subItems = item.subItems.map((subItem) => pickItem(subItem, business));
  return picked;
}

/**
 * The menu tree (categories with children) without counts or images: only what the menu draws.
 * @param {Record<string, any>[]} categories The categories of one level.
 * @returns {{ slug: string, name: string, hidden: boolean, children: any[] }[]} The tree.
 */
function menuTreeOf(categories) {
  return (categories || []).map((category) => ({ slug: category.slug, name: category.name, hidden: Boolean(category.hidden), children: menuTreeOf(category.children || []) }));
}

/**
 * The price the visitor sees (shownPrice in storefront-pages.js): business price for a business customer, incl. or excl. VAT by choice.
 * @param {Record<string, any>} shop The shop flags of this visitor.
 * @param {Record<string, any>} item A product or subartikel.
 * @returns {number} The price.
 */
function shownPriceOf(shop, item) {
  if (shop.business) return shop.exclVat ? item.priceBusiness : item.priceBusinessIncl;
  return shop.exclVat ? item.priceExcl : item.priceIncl;
}

/**
 * The price for analytics (analyticsPrice in storefront-pages.js): as usual for the customer group.
 * @param {Record<string, any>} shop The shop flags of this visitor.
 * @param {Record<string, any>} item A product or subartikel.
 * @returns {number} The price.
 */
function analyticsPriceOf(shop, item) {
  return shop.business ? item.priceBusiness : item.priceIncl;
}

/**
 * Shortens a text to whole words with an ellipsis (shortText in storefront-pages.js).
 * @param {string} text The text.
 * @param {number} maxLength The maximum length.
 * @returns {string} The short text.
 */
function shortText(text, maxLength) {
  const flat = String(text || '').replace(/\s+/g, ' ').trim();
  if (flat.length <= maxLength) return flat;
  const cut = flat.slice(0, maxLength - 1);
  const space = cut.lastIndexOf(' ');
  return `${(space > maxLength * 0.6 ? cut.slice(0, space) : cut).trim()}…`;
}

/**
 * The layout part of the view model: header, menu and footer of every shop page for this visitor.
 * @param {{ site: Record<string, any>, pages: Record<string, any>[] }} content The published content (shop-content.js publicContent).
 * @param {Record<string, any>} shop The shop flags of this visitor (the object sendPage gives to renderWith).
 * @param {Record<string, any>[]} groups The main categories of the catalog.
 * @param {boolean} plannerOn Whether the planner link is shown in the menu.
 * @returns {Record<string, any>} The layout model.
 */
function layoutModelOf(content, shop, groups, plannerOn) {
  const { site, pages } = content;
  const names = new Map(/** @type {[string, string][]} */ (FOOTER_METHODS));
  const keys = shop.footerMethods;
  return {
    version: SHOP_VERSION,
    year: new Date().getFullYear(),
    plannerOn: Boolean(plannerOn),
    // What this visitor may do or see, decided here from the session (never in the browser): pages only hide or show by these keys, and restricted data is never put in the model at all.
    can: { beheer: Boolean(shop.staff), stock: Boolean(shop.canStock), businessPrices: Boolean(shop.business), wholesale: Boolean(shop.wholesale) },
    shop: {
      ordering: Boolean(shop.ordering), cartCount: Number(shop.cartCount) || 0, business: Boolean(shop.business),
      exclVat: Boolean(shop.exclVat), staff: Boolean(shop.staff), canStock: Boolean(shop.canStock), wholesale: Boolean(shop.wholesale),
      analytics: String(shop.analytics || ''), clarity: String(shop.clarity || ''), captcha: String(shop.captcha || ''),
    },
    // null = the fixed picture of payment methods (nothing set); otherwise the chosen methods with their names.
    payments: Array.isArray(keys) ? keys.filter((key) => names.has(key)).map((key) => ({ key, name: names.get(key) })) : null,
    site: {
      notice: { enabled: Boolean(site.notice && site.notice.enabled), text: String((site.notice && site.notice.text) || ''), color: String((site.notice && site.notice.color) || '') },
      contact: { phone: String(site.contact.phone || ''), kvk: String(site.contact.kvk || ''), address: String(site.contact.address || ''), email: String(site.contact.email || '') },
      footer: { about: String((site.footer && site.footer.about) || '') },
    },
    menuPages: pages.filter((page) => page.menu && page.slug !== 'over-ons').map((page) => ({ slug: page.slug, title: page.title })),
    footerColumns: Knowledge.footerColumns(pages, Knowledge.todayOf()),
    legalLinks: LEGAL_SLUGS.map((slug) => { const own = pages.find((page) => page.slug === slug); return { slug, title: own ? own.title : LEGAL_TITLES[slug] }; }),
    groups: groups.map((group) => ({ slug: group.slug, name: group.name, categories: menuTreeOf(group.categories) })),
  };
}

/**
 * The head data of a page (seoHead in storefront-pages.js): title, description, noindex and, once the shop is open for
 * search engines, canonical, OpenGraph and JSON-LD.
 * @param {Record<string, any>} shop The shop flags of this visitor.
 * @param {{ title: string, description: string, canonicalPath: ?string, ogImage: string, ogType: string, jsonLd: object[] }} input The page data.
 * @returns {Record<string, any>} The head model.
 */
function headModelOf(shop, { title, description, canonicalPath, ogImage, ogType, jsonLd }) {
  const noindex = canonicalPath == null || !shop.indexing;
  if (!shop.baseUrl || noindex) return { title, description, noindex, seo: null };
  const url = Seo.absoluteUrl(shop.baseUrl, canonicalPath);
  const image = ogImage || Seo.absoluteUrl(shop.baseUrl, `assets/aquatechshop-logo.png?v=${SHOP_VERSION}`);
  const block = Seo.jsonLdBlock(jsonLd);
  const json = block ? block.slice('<script type="application/ld+json">'.length, block.lastIndexOf('</script>')) : '';
  return { title, description, noindex, seo: { url, ogType, image, twitterCard: ogImage ? 'summary_large_image' : 'summary', jsonLd: json } };
}

/**
 * A related product as a card: the product with, when analytics is on, the GA4 item of its preselected subartikel for add_to_cart.
 * @param {Record<string, any>} entry A product from the catalog.
 * @param {Record<string, any>} shop The shop flags of this visitor.
 * @returns {Record<string, any>} The card model.
 */
function cardModelOf(entry, shop) {
  const subItems = entry.subItems || [];
  const selected = subItems.length ? (subItems.find((/** @type {any} */ subItem) => subItem.inStock) || subItems[0]) : entry;
  // `subItem` (not `subartikel`) is what the old page passes; kept so both pages send the same GA4 item.
  const item = Analytics.itemOfProduct({ code: selected.code, name: entry.name, categoryName: entry.categoryName }, analyticsPriceOf(shop, selected), /** @type {any} */ ({ subItem: subItems.length ? selected.label : '' }));
  return { ...pickItem(entry, Boolean(shop.business)), analyticsItem: shop.analytics ? JSON.stringify(item) : '' };
}

/**
 * Whether a product (or at least one of its subartikelen) can be delivered; the same rule as productAvailable in storefront-pages.js.
 * @param {Record<string, any>} product A product from the catalog.
 * @returns {boolean} true when in stock.
 */
const productAvailable = (product) => ((product.subItems || []).length ? product.subItems.some((/** @type {any} */ subItem) => subItem.inStock) : Boolean(product.inStock));

/**
 * The related items as the old relatedSections() picks them: available, in the catalog, no duplicates, not the item itself.
 * @param {{ catalog: Record<string, any>, fits: string[], together: string[], mainCode: string }} related The catalog and the codes.
 * @param {Record<string, any>} product The product of the page.
 * @param {Record<string, any>} shown The shown item (the chosen subartikel or the product), for the bundle button.
 * @param {Record<string, any>} shop The shop flags of this visitor (ordering, business, exclVat, analytics).
 * @returns {{ fits: Record<string, any>[], together: Record<string, any>[], bundle: ?{ codes: string[], names: string[], total: number } }} The cards (fits at most 8, together at most 4) and the "Alles in winkelwagen" bundle.
 */
function relatedModelOf(related, product, shown, shop) {
  // The same lookup as lookupsOf() in storefront-pages.js: a subartikel code gives its artikelgroep.
  const byCode = new Map(related.catalog.products.map((/** @type {any} */ entry) => [entry.code, entry]));
  const bySlug = new Map(related.catalog.products.map((/** @type {any} */ entry) => [entry.slug, entry]));
  for (const subItem of related.catalog.subItemProducts || []) {
    if (!byCode.has(subItem.code) && bySlug.has(subItem.articleGroupSlug)) byCode.set(subItem.code, bySlug.get(subItem.articleGroupSlug));
  }
  const seen = new Set([related.mainCode, product.code]);
  /**
   * Picks the available products for a list of codes.
   * @param {string[]} codes The codes.
   * @param {number} limit The maximum.
   * @returns {Record<string, any>[]} The products.
   */
  const pick = (codes, limit) => {
    const picked = [];
    for (const code of codes) {
      const candidate = /** @type {any} */ (byCode.get(code));
      if (!candidate || seen.has(candidate.code) || !productAvailable(candidate)) continue;
      seen.add(candidate.code);
      picked.push(candidate);
      if (picked.length >= limit) break;
    }
    return picked;
  };
  const fits = pick(related.fits, 8);
  const together = pick(related.together, 4);
  const partners = together.filter((entry) => !(entry.subItems || []).length).slice(0, 2);
  const bundleItems = shop.ordering && shown.inStock && partners.length ? [shown, ...partners] : [];
  const bundle = bundleItems.length ? { codes: bundleItems.map((entry) => entry.code), names: bundleItems.map((entry, index) => (index ? entry.name : product.name)), total: bundleItems.reduce((total, entry) => total + shownPriceOf(shop, entry), 0) } : null;
  return { fits: fits.map((entry) => cardModelOf(entry, shop)), together: together.map((entry) => cardModelOf(entry, shop)), bundle };
}

/**
 * The view model of the product page: what productPage(product, groups, chosenCode, details, options) in storefront-pages.js
 * shows for this request, resolved.
 * @param {{ product: Record<string, any>, groups: Record<string, any>[], chosenCode: string, details: Map<string, any>, options: Record<string, any>, content: { site: Record<string, any>, pages: Record<string, any>[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of the old page.
 * @returns {Record<string, any>} The view model (frontend/shop/model.ts, ProductPageModel).
 */
function productPageModel({ product, groups, chosenCode, details, options, content, shop, plannerOn }) {
  const { packagingsFor = () => [], packCode = '', packPage = false, leadTextFor = () => '', deliveryNoteFor = () => '', trust = {}, stockAlert = null, related = null } = options;
  const root = packPage ? '../../../' : '../../';
  const subItems = product.subItems || [];
  const chosen = subItems.length ? (subItems.find((/** @type {any} */ subItem) => subItem.code === chosenCode) || subItems.find((/** @type {any} */ subItem) => subItem.inStock) || subItems[0]) : null;
  const shown = chosen || product;
  const imageUrl = (chosen && chosen.image) || product.image || '';
  const group = groups.find((candidate) => candidate.slug === product.groupSlug) || null;
  const packagings = packagingsFor(shown.code);
  // A staff-only choice (TAK-0135) is shown but never chosen: the cart would refuse it.
  const pack = packagings.find((/** @type {any} */ packaging) => !packaging.staffOnly && packaging.packCode.toUpperCase() === String(packCode || '').toUpperCase()) || null;
  const variantName = chosen ? (chosen.name || `${product.name} ${chosen.label}`) : product.name;
  const shownName = `${variantName}${pack ? ` \u2013 ${pack.name}` : ''}`;
  /**
   * The address of a packaging (or of the item itself for null); a chosen subartikel of an artikelgroep is kept.
   * @param {?{ packCode: string }} packaging The packaging, or null for the item per unit.
   * @returns {string} The address relative to the page.
   */
  const packHref = (packaging) => `${root}product/${product.slug}/${packaging ? `${Seo.packSegmentOf(packaging.packCode)}/` : ''}${chosen && !product.articleGroupSlug ? `?v=${encodeURIComponent(chosen.code)}` : ''}`;
  const packNote = pack ? PackPrice.noteOf({ unitPrice: pack.unitPrice, packPrice: pack.price, factor: pack.factor }, product.unit, formatPrice) : null;
  const shownDetails = details.get(shown.code) || details.get(product.code) || { description: '', specifications: [], seoTitle: '', seoDescription: '', brand: '', ean: '' };
  const ownStock = pack ? null : StockDisplay.displayOf(shown.stockDisplay, shown.stockDisplayDays, shown.stockQty === undefined ? null : shown.stockQty);
  const inStock = Boolean(pack ? pack.inStock : shown.inStock);
  // `subItem` (not `subartikel`) is what the old page passes; kept so both pages send the same GA4 item.
  const viewed = Analytics.itemOfProduct({ code: pack ? pack.cartCode : shown.code, name: product.name, categoryName: product.categoryName }, pack ? pack.price : analyticsPriceOf(shop, shown), /** @type {any} */ ({ subItem: chosen ? chosen.label : '' }));
  const viewedItem = shop.analytics ? viewed : null;
  const leadText = ownStock && ownStock.ownLead ? '' : leadTextFor(shown.code, inStock) || '';
  const today = Knowledge.todayOf();
  const codes = [product.code, ...subItems.map((/** @type {any} */ subItem) => subItem.code)];
  const readMore = [...new Map(codes.flatMap((code) => Knowledge.articlesAbout(content.pages, code, today)).map((page) => [page.slug, page])).values()].slice(0, 6).map((page) => ({ path: Knowledge.pagePathOf(page), title: page.title }));
  // Head: the same title, description, canonical and JSON-LD as productPage().
  const productPath = pack ? `product/${product.slug}/${Seo.packSegmentOf(pack.packCode)}/` : `product/${product.slug}/`;
  const packLabel = pack ? `${pack.name} (${pack.factor} ${product.unit})` : '';
  const subItemProduct = product.articleGroupSlug ? { ...product, subItems: [] } : product;
  const jsonProduct = pack ? { ...subItemProduct, name: `${variantName} – ${packLabel}`, code: pack.cartCode, priceIncl: pack.priceIncl, inStock: pack.inStock, subItems: [] } : subItemProduct;
  const productDescription = shownDetails.description ? shortText(DescriptionFormat.toPlain(shownDetails.description), 500) : `${product.name}, artikelnummer ${product.code}${product.categoryName ? `, uit de categorie ${product.categoryName}` : ''} bij ${SHOP_NAME}.`;
  const breadcrumbSteps = [{ name: 'Shop', path: '' }, ...(group ? [{ name: group.name, path: `groep/${group.slug}/` }] : []), { name: product.categoryName, path: `categorie/${product.categorySlug}/` }, { name: variantName, path: `product/${product.slug}/` }, ...(pack ? [{ name: pack.name, path: productPath }] : [])];
  const vatWord = shop.exclVat ? 'excl.' : 'incl.';
  const title = pack ? `${shownName} (${pack.factor} ${product.unit}) – ${SHOP_NAME}` : Seo.pageTitleOf(shownDetails.seoTitle, `${shownName} – ${SHOP_NAME}`);
  const description = pack ? `${product.name} per ${packLabel}: ${formatPrice(pack.price)} ${vatWord} btw bij ${SHOP_NAME}.` : shownDetails.seoDescription || (shownDetails.description ? shortText(DescriptionFormat.toPlain(shownDetails.description), 155) : `${product.name} (${formatPrice(shownPriceOf(shop, shown))} ${vatWord} btw) bij AquaTech Service.`);
  const jsonLd = [Seo.productJsonLd({ product: jsonProduct, baseUrl: shop.baseUrl, canonicalPath: productPath, shopName: SHOP_NAME, description: productDescription, brand: shownDetails.brand, ean: shownDetails.ean, specifications: shownDetails.specifications }), Seo.breadcrumbJsonLd(breadcrumbSteps, shop.baseUrl)];
  const events = viewedItem ? Analytics.viewItemEvents(viewedItem, { inStock }) : [];
  return {
    layout: layoutModelOf(content, shop, groups, plannerOn),
    head: { ...headModelOf(shop, { title, description, canonicalPath: productPath, ogImage: Seo.imageUrlOf(shop.baseUrl, imageUrl), ogType: 'product', jsonLd }), events: shop.analytics ? Analytics.eventsJson(events) : '' },
    root,
    product: { code: product.code, name: product.name, slug: product.slug, unit: product.unit, attributeName: String(product.attributeName || ''), categoryName: product.categoryName, categorySlug: product.categorySlug, articleGroupSlug: String(product.articleGroupSlug || ''), parentName: String(product.parentName || '') },
    group: group ? { slug: group.slug, name: group.name } : null,
    image: imageUrl,
    shownName,
    subItems: subItems.map((/** @type {any} */ subItem) => ({ code: subItem.code, label: subItem.label })),
    chosen: chosen ? { code: chosen.code, meta: String(chosen.meta || '') } : null,
    shown: pickItem({ ...shown, subItems: undefined }, Boolean(shop.business)),
    stockQty: shown.stockQty === undefined ? null : shown.stockQty,
    packagings: packagings.map((/** @type {any} */ packaging) => ({ packCode: packaging.packCode, name: packaging.name, factor: packaging.factor, price: packaging.price, staffOnly: Boolean(packaging.staffOnly), href: packHref(packaging) })),
    unitHref: packHref(null),
    pack: pack ? { packCode: pack.packCode, cartCode: pack.cartCode, name: pack.name, factor: pack.factor, price: pack.price, priceIncl: pack.priceIncl, inStock: Boolean(pack.inStock) } : null,
    packNote,
    ownStock,
    leadText,
    deliveryNote: deliveryNoteFor(shown.code) || '',
    viewedItem: viewedItem ? JSON.stringify(viewedItem) : '',
    trust: { freeFrom: Number(trust.freeFrom) || 0, online: Boolean(trust.online) },
    stockAlert: stockAlert ? { status: String(stockAlert.status || '') } : null,
    details: { description: String(shownDetails.description || ''), specifications: (shownDetails.specifications || []).map((/** @type {any} */ spec) => ({ name: String(spec.name), value: String(spec.value) })), documents: (shownDetails.documents || []).map((/** @type {any} */ doc) => ({ id: String(doc.id), name: String(doc.name), size: Number(doc.size) || 0 })) },
    related: related ? relatedModelOf(related, product, shown, shop) : null,
    readMore,
  };
}

/**
 * A product card in a list with, for an article without subartikelen, its packagings (the card's Verpakking choice).
 * @param {Record<string, any>} entry A product from the catalog.
 * @param {Record<string, any>} shop The shop flags of this visitor.
 * @param {Record<string, any>[]} packagings The packagings this visitor may choose for the product (packagingsForMany).
 * @returns {Record<string, any>} The card model (cardModelOf plus `packagings`).
 */
function listCardOf(entry, shop, packagings) {
  const card = entry.subItemsTotal ? { ...cardModelOf(entry, shop), subItemsTotal: entry.subItemsTotal } : cardModelOf(entry, shop);
  if (!packagings.length) return card;
  return {
    ...card,
    packagings: packagings.map((/** @type {any} */ packaging) => ({
      packCode: packaging.packCode, cartCode: packaging.cartCode, name: packaging.name, factor: packaging.factor, price: packaging.price,
      inStock: Boolean(packaging.inStock), staffOnly: Boolean(packaging.staffOnly),
      note: PackPrice.noteOf({ unitPrice: packaging.unitPrice, packPrice: packaging.price, factor: packaging.factor }, entry.unit, formatPrice),
    })),
  };
}

/**
 * The side tree of categories: hidden ones left out, subcategories only along the path to the current page.
 * @param {Record<string, any>[]} categories The categories of one level.
 * @param {Set<string>} open Slugs whose subcategories are shown.
 * @param {string} current Slug of the current category (empty on a main category page).
 * @returns {{ slug: string, name: string, current: boolean, children: any[] }[]} The tree.
 */
function sideTreeOf(categories, open, current) {
  return categories.filter((category) => !category.hidden).map((category) => {
    const children = category.children.filter((/** @type {any} */ child) => !child.hidden);
    return { slug: category.slug, name: category.name, current: category.slug === current, children: children.length && open.has(category.slug) ? sideTreeOf(children, open, current) : [] };
  });
}

/**
 * The file reference of a Beheer image as the page needs it ('asset:<file>' or 'media:<id>').
 * @param {string} reference The reference.
 * @returns {{ kind: string, name: string } | null} The parts, or null without an image.
 */
function imageRefOf(reference) {
  const [kind, name] = String(reference || '').split(':');
  return (kind === 'asset' || kind === 'media') && name ? { kind, name } : null;
}

/**
 * The specification filters as the Vue page shows them (TAK-0162): the blocks for the side bar, the chips of the active
 * filters with their remove links, "Wis filters" and the result count for the mobile button.
 * @param {{ params: [string, string][], model: Record<string, any> }} spec The outcome of applySpecFilters.
 * @param {(changes: Record<string, any>, withoutSpecs?: [string, string][]) => string} link The link builder of the page.
 * @param {{ name: string, value: string }[]} hidden The other filters to keep when the form is sent.
 * @returns {Record<string, any>} The model (frontend/shop/model.ts, SpecFiltersModel).
 */
function specFiltersModelOf(spec, link, hidden) {
  return {
    groups: spec.model.groups,
    hidden,
    params: spec.params.map(([name, value]) => ({ name, value })),
    chips: spec.model.chips.map((/** @type {any} */ chip) => ({ label: chip.label, href: link({}, chip.remove) })),
    clearHref: spec.params.length ? link({}, spec.params) : '',
    resultCount: spec.model.resultCount,
  };
}

/**
 * The view model of a main category or category page: what browsePage() in storefront-pages.js shows for this request,
 * resolved (filter, sort, paging, links, side tree, head and analytics events).
 * @param {{ group: Record<string, any>, category?: ?Record<string, any>, products?: Record<string, any>[], groups: Record<string, any>[], options?: Record<string, any>, content: { site: Record<string, any>, pages: Record<string, any>[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of the old page (options as in browsePage, with packagingsForMany).
 * @returns {Record<string, any>} The view model (frontend/shop/model.ts, BrowsePageModel).
 */
function browsePageModel({ group, category = null, products = [], groups, options = {}, content, shop, plannerOn }) {
  const { onlyInStock = false, min = null, max = null, sort = '', preview = false } = options;
  const subject = category || group;
  const children = (category ? category.children : group.categories).filter((/** @type {any} */ child) => !child.hidden);
  const chain = category ? chainTo(group.categories, category.slug) || [category] : [];
  const open = new Set(chain.map((/** @type {any} */ item) => item.slug));
  const narrowed = products.filter((product) => (!onlyInStock || product.inStock) && (min == null || shownPriceOf(shop, product) >= min) && (max == null || shownPriceOf(shop, product) <= max));
  // Filters on specifications (TAK-0162), new shop only: storefront.js passes them for the view model, never for the old page.
  const spec = options.specFilter ? options.specFilter(narrowed) : { products: narrowed, params: [], model: null };
  /**
   * The address with the chosen filters, with some changes.
   * @param {Record<string, ?(string|number)>} changes Values that differ from now (empty or null = left out).
   * @param {[string, string][]} [withoutSpecs] Specification filter pairs to leave out.
   * @returns {string} A relative address, "./" without filters.
   */
  const link = (changes, withoutSpecs = []) => {
    const values = { voorraad: onlyInStock ? '1' : '', min: min ?? '', max: max ?? '', sorteer: sort, pagina: '', voorbeeld: preview ? '1' : '', ...changes };
    const query = [Object.entries(values).filter(([, value]) => value !== '' && value != null).map(([key, value]) => `${key}=${encodeURIComponent(value)}`).join('&'), specQuery(spec.params, withoutSpecs)].filter(Boolean).join('&');
    return `./${query ? `?${query}` : ''}`;
  };
  const filtered = spec.products;
  const ordered = sort === 'prijs-laag' ? [...filtered].sort((left, right) => shownPriceOf(shop, left) - shownPriceOf(shop, right))
    : sort === 'prijs-hoog' ? [...filtered].sort((left, right) => shownPriceOf(shop, right) - shownPriceOf(shop, left)) : filtered;
  const pageCount = Math.max(1, Math.ceil(ordered.length / PAGE_SIZE));
  const page = Math.min(Math.max(1, Number(options.page) || 1), pageCount);
  const shown = ordered.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE);
  const packagingsOf = packagingsOfShown(options.packagingsForMany, shown);
  const browsePath = `${category ? `categorie/${category.slug}` : `groep/${group.slug}`}/${page > 1 ? `?pagina=${page}` : ''}`;
  const breadcrumbSteps = [{ name: 'Shop', path: '' }, { name: group.name, path: `groep/${group.slug}/` }, ...chain.map((/** @type {any} */ item) => ({ name: item.name, path: `categorie/${item.slug}/` }))];
  const jsonLd = [Seo.breadcrumbJsonLd(breadcrumbSteps, shop.baseUrl)];
  const title = Seo.pageTitleOf(subject.seoTitle, `${subject.name} \u2013 ${SHOP_NAME}`);
  const description = subject.seoDescription || `${subject.name} van AquaTech Service: ${productCount(subject.count)}.`;
  const items = shown.map((product, index) => Analytics.itemOfProduct(product, analyticsPriceOf(shop, (product.subItems && product.subItems[0]) || product), /** @type {any} */ ({ listName: subject.name, index: index + 1 })));
  const events = shop.analytics ? Analytics.eventsJson(Analytics.listEvents({ listName: subject.name, items })) : '';
  return {
    layout: layoutModelOf(content, shop, groups, plannerOn),
    head: { ...headModelOf(shop, { title, description, canonicalPath: browsePath, ogImage: '', ogType: 'website', jsonLd }), events },
    root: '../../',
    scripts: { subItems: shown.some((product) => product.subItems) || packagingsOf.size > 0, productCards: shown.length > 0 },
    group: { slug: group.slug, name: group.name },
    chain: chain.map((/** @type {any} */ item) => ({ slug: item.slug, name: item.name })),
    hasCategory: Boolean(category),
    subject: { name: subject.name, intro: String(subject.intro || '').split(/\n\s*\n/).map((part) => part.trim()).filter(Boolean).map((part) => (part.startsWith('## ') ? { heading: true, text: part.slice(3) } : { heading: false, text: part })) },
    sideTree: sideTreeOf(group.categories, open, category ? category.slug : ''),
    plannerPromo: isIrrigationGroup(group),
    blocks: children.map((/** @type {any} */ child) => ({ slug: child.slug, name: child.name, image: imageRefOf(child.image), countText: productCount(child.count) })),
    priceForm: products.length ? { min: min == null ? '' : String(min), max: max == null ? '' : String(max), hidden: [...(onlyInStock ? [{ name: 'voorraad', value: '1' }] : []), ...(sort ? [{ name: 'sorteer', value: sort }] : []), ...(preview ? [{ name: 'voorbeeld', value: '1' }] : []), ...spec.params.map(([name, value]) => ({ name, value }))], clearHref: min != null || max != null ? link({ min: '', max: '' }) : '' } : null,
    specFilters: spec.model ? specFiltersModelOf(spec, link, [...(onlyInStock ? [{ name: 'voorraad', value: '1' }] : []), ...(min != null ? [{ name: 'min', value: String(min) }] : []), ...(max != null ? [{ name: 'max', value: String(max) }] : []), ...(sort ? [{ name: 'sorteer', value: sort }] : []), ...(preview ? [{ name: 'voorbeeld', value: '1' }] : [])]) : null,
    list: products.length ? {
      resultText: ordered.length ? `Resultaat ${(page - 1) * PAGE_SIZE + 1}\u2013${(page - 1) * PAGE_SIZE + shown.length} van de ${ordered.length} ${ordered.length === 1 ? 'resultaat' : 'resultaten'}` : 'Geen resultaten',
      onlyInStock: Boolean(onlyInStock),
      allHref: link({ voorraad: '' }),
      stockHref: link({ voorraad: '1' }),
      sorts: SORTS.map((item) => ({ label: item.label, href: link({ sorteer: item.key }), current: item.key === sort })),
      empty: ordered.length === 0,
      cards: shown.map((product) => listCardOf(product, shop, packagingsOf.get(product.code) || [])),
      pages: pageCount > 1 ? { links: Array.from({ length: pageCount }, (_, index) => ({ number: index + 1, href: link({ pagina: index === 0 ? '' : index + 1 }), current: index + 1 === page })), nextHref: page < pageCount ? link({ pagina: page + 1 }) : '' } : null,
    } : null,
  };
}

/**
 * The view model of the search page: what searchPage() in storefront-pages.js shows for this request, resolved
 * (result line, stock filter links, no-results block, head and analytics events).
 * @param {{ query: string, products: Record<string, any>[], groups: Record<string, any>[], onlyInStock?: boolean, preview?: boolean, widened?: boolean, packagingsForMany?: ?Function, specFilter?: ?Function, content: { site: Record<string, any>, pages: Record<string, any>[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of the old searchPage (products = the matches).
 * @returns {Record<string, any>} The view model (frontend/shop/model.ts, SearchPageModel).
 */
function searchPageModel({ query, products: found, groups, onlyInStock = false, preview = false, widened = false, packagingsForMany = null, specFilter = null, content, shop, plannerOn }) {
  // Filters on specifications (TAK-0162), new shop only: storefront.js passes them for the view model.
  const spec = specFilter && query ? specFilter(found) : { products: found, params: [], model: null };
  const products = spec.products;
  const shown = products.slice(0, MAX_SEARCH_RESULTS);
  const packagingsOf = packagingsOfShown(packagingsForMany, shown);
  const encoded = encodeURIComponent(query);
  const previewQuery = preview ? '&voorbeeld=1' : '';
  const specPart = spec.params.length ? `&${specQuery(spec.params)}` : '';
  const phone = String(content.site.contact.phone || '');
  const items = shown.map((product, index) => Analytics.itemOfProduct(product, analyticsPriceOf(shop, (product.subItems && product.subItems[0]) || product), /** @type {any} */ ({ listName: 'Zoekresultaten', index: index + 1 })));
  const events = shop.analytics && query ? Analytics.eventsJson(Analytics.listEvents(/** @type {any} */ ({ listName: 'Zoekresultaten', items, searchTerm: query, resultCount: products.length }))) : '';
  return {
    layout: layoutModelOf(content, shop, groups, plannerOn),
    head: { ...headModelOf(shop, { title: `Zoeken \u2013 ${SHOP_NAME}`, description: 'Zoek een product in de webshop van AquaTech Service.', canonicalPath: null, ogImage: '', ogType: 'website', jsonLd: [] }), events },
    root: '../',
    scripts: { subItems: shown.some((product) => product.subItems) || packagingsOf.size > 0, productCards: shown.length > 0 },
    query,
    summary: query ? { countText: productCount(products.length), truncated: products.length > shown.length ? shown.length : 0 } : null,
    widened: Boolean(query && widened && products.length),
    stockFilter: query ? { onlyInStock: Boolean(onlyInStock), allHref: `./?q=${encoded}${previewQuery}${specPart}`, stockHref: `./?q=${encoded}&voorraad=1${previewQuery}${specPart}` } : null,
    specFilters: spec.model ? specFiltersModelOf(spec, /**
     * The search address with the chosen filters, minus some specification filters.
     * @param {Record<string, any>} _ Unused (the search page has no other changes).
     * @param {[string, string][]} [withoutSpecs] Specification filter pairs to leave out.
     * @returns {string} The relative address.
     */ (_, withoutSpecs = []) => {
      const rest = specQuery(spec.params, withoutSpecs);
      return `./?q=${encoded}${onlyInStock ? '&voorraad=1' : ''}${previewQuery}${rest ? `&${rest}` : ''}`;
    }, [{ name: 'q', value: query }, ...(onlyInStock ? [{ name: 'voorraad', value: '1' }] : []), ...(preview ? [{ name: 'voorbeeld', value: '1' }] : [])]) : null,
    noResults: query && !found.length ? { groups: groups.map((group) => ({ slug: group.slug, name: group.name })), phone, phoneHref: phone ? phoneLink(phone) : '' } : null,
    cards: shown.map((product) => listCardOf(product, shop, packagingsOf.get(product.code) || [])),
  };
}

module.exports = { productPageModel, browsePageModel, searchPageModel, layoutModelOf, headModelOf, listCardOf, pickItem, shopName: SHOP_NAME };
