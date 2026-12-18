// View model of the wholesale window for the Vue page in the new stack (ADR 0154, Melding: TAK-0171): /groothandel/.
// Resolves what wholesalePage() in storefront-wholesale-pages.js decides (which articles, the price at the minimum
// quantity and at every tier, the terms, the stock label, the last orders) and returns it as plain JSON. Paths are
// root-less (the Vue page adds the relative root), so the same model also serves the /test/ address. The contract is
// frontend/shop/model.ts (WholesalePageModel).

// @ts-check
const Wholesale = require('./wholesale');
const { orderableProducts } = require('./storefront-wholesale-pages');
const { headModelOf, layoutModelOf, shopName } = require('./storefront-vue-model');

/**
 * The price at a quantity for this customer, capped at the consumer promo price (priceCell in storefront-wholesale-pages.js).
 * @param {any} product The article.
 * @param {number} quantity The quantity.
 * @param {number} customerDiscount The fixed discount (%) of the customer.
 * @returns {number} The unit price excl. VAT.
 */
function priceAt(product, quantity, customerDiscount) {
  const priced = Wholesale.wholesalePrice(product.priceBusinessList, quantity, product.tiers, customerDiscount, product.categoryDiscountPct);
  return product.promoCapExcl == null ? priced.unitExcl : Math.min(priced.unitExcl, Math.round(product.promoCapExcl * 100) / 100);
}

/**
 * The terms of an article as short text ("per 25, min. 50").
 * @param {{ packSize: number, minimum: number }} product The article.
 * @returns {string} The text, empty without special terms.
 */
function termsOf(product) {
  const parts = [];
  if (product.packSize > 1) parts.push(`per ${product.packSize}`);
  if (product.minimum > 1) parts.push(`min. ${product.minimum}`);
  return parts.join(', ');
}

/**
 * One line of the quick order list.
 * @param {any} product The article from the catalog.
 * @param {number} customerDiscount The fixed discount (%) of the customer.
 * @returns {Record<string, any>} The row model.
 */
function rowOf(product, customerDiscount) {
  return {
    code: product.code,
    name: product.name,
    meta: product.values ? Object.entries(product.values).map(([name, value]) => `${name}: ${value}`).join(' | ') : '',
    search: `${product.code} ${product.name} ${product.categoryName || ''}`.toLowerCase(),
    category: product.categorySlug,
    price: priceAt(product, product.minimum, customerDiscount),
    unit: product.unit,
    tiers: product.tiers.filter((/** @type {any} */ tier) => tier.minQty > product.minimum).map((/** @type {any} */ tier) => ({ minQty: tier.minQty, price: priceAt(product, tier.minQty, customerDiscount) })),
    terms: termsOf(product),
    inStock: Boolean(product.inStock),
    packSize: product.packSize,
    minimum: product.minimum,
  };
}

/**
 * The model of the wholesale window.
 * @param {{ catalog: any, viewer: { wholesaleDiscount?: number }, recent: { id: string, number: string, createdAt: string, total: number }[], groups: Record<string, any>[], content: { site: Record<string, any>, pages: Record<string, any>[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of wholesalePage() plus the visitor's flags (a GET shows no notice and no pasted text).
 * @returns {Record<string, any>} The view model (frontend/shop/model.ts, WholesalePageModel).
 */
function wholesalePageModel({ catalog, viewer, recent, groups, content, shop, plannerOn }) {
  const discount = viewer.wholesaleDiscount || 0;
  return {
    layout: layoutModelOf(content, shop, groups, plannerOn),
    head: { ...headModelOf(shop, { title: `Groothandel \u2013 ${shopName}`, description: `Bestel in bulk bij ${shopName}.`, canonicalPath: null, ogImage: '', ogType: 'website', jsonLd: [] }), events: '' },
    canonical: false,
    root: '../',
    scripts: { subItems: false, productCards: false, extra: 'groothandel.js' },
    page: {
      kind: 'wholesale',
      discount,
      categories: catalog.categories.map((/** @type {any} */ category) => ({ slug: category.slug, name: category.name })),
      recent: recent.map((order) => ({ id: order.id, number: order.number, date: String(order.createdAt).slice(0, 10).split('-').reverse().join('-'), total: order.total })),
      rows: orderableProducts(catalog).map((product) => rowOf(product, discount)),
    },
  };
}

module.exports = { wholesalePageModel };
