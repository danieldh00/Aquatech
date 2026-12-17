// View model of the cart page for the Vue page in the new stack (ADR 0154, Melding: TAK-0164): /winkelwagen/.
// Resolves exactly what cartPage() in storefront-order-pages.js decides (which notices, rows, prices as the visitor sees
// them, totals, shipping hint, payment note, which actions) and returns it as plain JSON. Paths are root-less (the Vue
// page adds the relative root), so the same model also serves the /test/ address. The contract is frontend/shop/model.ts.

// @ts-check
const Analytics = require('./shop-analytics');
const { QUOTE_ERRORS, DISCOUNT_LABELS, paymentNote, vatSuffix } = require('./storefront-order-pages');
const { NOTICES } = require('./storefront-project-list-pages');
const { headModelOf, layoutModelOf, shopName } = require('./storefront-vue-model');

/**
 * The lines of the cart as the visitor sees them: prices incl. or excl. VAT per the visitor's choice.
 * @param {Record<string, any>[]} lines The priced lines (web-orders.js, priceCart).
 * @param {boolean} showExcl Whether the lines show prices excl. VAT.
 * @returns {Record<string, any>[]} The row models.
 */
function rowsOf(lines, showExcl) {
  return lines.map((line) => ({
    code: line.code,
    name: line.name,
    problem: !(line.enough && !line.packProblem),
    stockNote: line.enough ? '' : (line.available > 0 ? `Nog maar ${String(line.available)} beschikbaar` : 'Niet meer op voorraad'),
    packProblem: line.packProblem || '',
    unit: showExcl ? line.unitExcl : line.unitIncl,
    discount: line.discountPct > 0 ? { pct: String(line.discountPct), label: DISCOUNT_LABELS[/** @type {keyof typeof DISCOUNT_LABELS} */ (line.discountSource)] || 'groothandelskorting' } : null,
    qty: line.qty,
    total: showExcl ? (line.lineExcl ?? Math.round(line.unitExcl * line.qty * 100) / 100) : line.lineTotal,
  }));
}

/**
 * The shipping hint block: the same decisions as shippingBlock() in storefront-order-pages.js.
 * @param {?Record<string, any>} hint The hint (shippingHint), or null.
 * @returns {?Record<string, any>} The block model, or null without hint.
 */
function shippingOf(hint) {
  if (!hint) return null;
  const bar = hint.remaining > 0 && hint.freeFrom > 0
    ? { kind: 'remaining', remaining: hint.remaining, max: hint.freeFrom, value: Math.round(Math.max(0, Math.min(hint.freeFrom, hint.freeFrom - hint.remaining)) * 100) / 100 }
    : hint.free && hint.freeFrom > 0 ? { kind: 'free' } : { kind: 'none' };
  return { countryName: hint.countryName || '', label: hint.label, free: Boolean(hint.free), price: hint.price, excl: Boolean(hint.excl), leadText: hint.leadText, bar };
}

/**
 * The notices above the cart table, in the order of the old page.
 * @param {Record<string, any>} input The cart page inputs.
 * @returns {Record<string, any>} The notice models.
 */
function noticesOf({ fromPlan, extras, notice, cart }) {
  const { reordered = null, projectListNotice = '', quoteSent = false, quoteError = '' } = extras;
  const listNotice = NOTICES[/** @type {keyof typeof NOTICES} */ (projectListNotice)];
  return {
    reordered: reordered ? { added: reordered.added, notOrderable: reordered.notOrderable } : null,
    projectList: listNotice ? { kind: listNotice[0], text: listNotice[1] } : null,
    quoteSent: Boolean(quoteSent),
    quoteError: QUOTE_ERRORS[/** @type {keyof typeof QUOTE_ERRORS} */ (quoteError)] || '',
    full: notice || '',
    missing: cart.missing,
  };
}

/**
 * The model of the cart page.
 * @param {{ cart: Record<string, any>, groups: Record<string, any>[], notice?: string, fromPlan?: ?Record<string, any>, extras?: Record<string, any>, continuePath?: string, content: { site: Record<string, any>, pages: Record<string, any>[] }, shop: Record<string, any>, plannerOn: boolean }} input The inputs of cartPage() plus the visitor's flags.
 * @returns {Record<string, any>} The view model (frontend/shop/model.ts, CartPageModel).
 */
function cartPageModel({ cart, groups, notice = '', fromPlan = null, extras = {}, continuePath = '', content, shop, plannerOn }) {
  const { shipping = null, paymentOptions = ['rekening'], quoteRequest = false, quoteForm = false, projectList = false } = extras;
  const showExcl = Boolean(shop.exclVat);
  const empty = !cart.lines.length && !cart.missing.length;
  const items = empty ? [] : cart.lines.map((/** @type {any} */ line) => Analytics.itemOf({ id: line.code, name: line.name, price: cart.pricesExcl ? line.unitExcl : line.unitIncl, quantity: line.qty }));
  const events = shop.analytics ? Analytics.eventsJson(Analytics.cartEvents({ items, value: empty ? 0 : cart.totals.total, fromPlanner: fromPlan ? fromPlan.added : 0 })) : '';
  const plan = fromPlan ? { added: fromPlan.added, notOrderable: fromPlan.notOrderable, otherUnit: fromPlan.otherUnit || [] } : null;
  const base = {
    layout: layoutModelOf(content, shop, groups, plannerOn),
    head: { ...headModelOf(shop, { title: `Winkelwagen \u2013 ${shopName}`, description: `Je winkelwagen bij ${shopName}.`, canonicalPath: null, ogImage: '', ogType: 'website', jsonLd: [] }), events },
    canonical: false,
    root: '../',
    scripts: { subItems: false, productCards: false, extra: empty ? '' : 'winkelwagen.js' },
  };
  if (empty) return { ...base, page: { kind: 'cart', empty: true, plan, continuePath } };
  const business = Boolean(cart.pricesExcl);
  const subtotal = cart.totals.byRate.reduce((/** @type {number} */ sum, /** @type {any} */ row) => sum + row.excl, 0);
  return {
    ...base,
    page: {
      kind: 'cart',
      empty: false,
      plan,
      notices: noticesOf({ fromPlan, extras, notice, cart }),
      suffix: vatSuffix(showExcl, business),
      rows: rowsOf(cart.lines, showExcl),
      totals: { business, subtotal, byRate: cart.totals.byRate, total: cart.totals.total },
      shipping: shippingOf(shipping),
      note: { business, showExcl, payment: paymentNote(paymentOptions) },
      continuePath,
      projectList: Boolean(projectList),
      quote: quoteRequest ? (quoteForm ? 'link' : 'form') : '',
      canCheckout: Boolean(cart.ok),
      trust: { leadText: shipping ? `${shipping.leadText.charAt(0).toUpperCase()}${shipping.leadText.slice(1)}` : '', freeFrom: shipping ? shipping.freeFrom : 0, business, online: paymentOptions.includes('online') },
    },
  };
}

module.exports = { cartPageModel };
