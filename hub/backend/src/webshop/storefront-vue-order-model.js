// View models of the checkout and order pages for the Vue pages in the new stack (ADR 0154, Melding: TAK-0179):
// /afrekenen/ (the form, the login wall and every re-render after a POST) and /bestelling/<id>/ (thank-you page, order
// detail, guest pages). Resolves exactly what checkoutPage(), checkoutLoginPage(), orderPage(), guestNoAccessPage() and
// guestLinkInvalidPage() in storefront-order-pages.js and returnsBlock() in storefront-return-pages.js decide for one
// request (which blocks, fields, texts, formatted prices and dates) and returns it as plain JSON. These pages are
// personal: always noindex, never a canonical address. The contract is frontend/shop/model.ts (OrderPageModel).

// @ts-check
const crypto = require('crypto');
const Analytics = require('./shop-analytics');
const DeliveryTimes = require('./delivery-times');
const { formatPrice } = require('./storefront-pages');
const { deliverySameOf } = require('./web-orders');
const { REASONS, RETURN_DAYS } = require('./web-returns');
const { formatDateTime } = require('./storefront-return-pages');
const OrderPages = require('./storefront-order-pages');
const { headModelOf, layoutModelOf, shopName } = require('./storefront-vue-model');

/**
 * @typedef {{ content: { site: Record<string, any>, pages: any[] }, shop: Record<string, any>, groups: Record<string, any>[], plannerOn: boolean }} PageState
 * The shared inputs of every page: the site content, the visitor's shop flags, the menu groups and the planner switch.
 */

/**
 * The common part of every model: layout, head (always noindex) with the analytics events, root and the page scripts.
 * @param {PageState} state The shared inputs.
 * @param {{ root: string, title: string, description: string, scripts?: string[], events?: object[], refresh?: string }} page The relative root, title, description, page scripts, analytics events and the address of an automatic redirect.
 * @returns {Record<string, any>} The model without the `page` part.
 */
function baseOf({ content, shop, groups, plannerOn }, { root, title, description, scripts = [], events = [], refresh = '' }) {
  return {
    layout: layoutModelOf(content, shop, groups, plannerOn),
    head: { ...headModelOf(shop, { title, description, canonicalPath: null, ogImage: '', ogType: 'website', jsonLd: [] }), events: shop.analytics ? Analytics.eventsJson(events) : '' },
    canonical: false,
    root,
    scripts,
    refresh,
  };
}

/**
 * The capitalised lead time of a shipping option.
 * @param {Record<string, any>} option The option (web-orders.js, shippingQuote).
 * @returns {string} For example "Levertijd ca. 1-2 dagen".
 */
function leadOf(option) {
  const phrase = OrderPages.leadPhrase(/** @type {any} */ (option));
  return phrase[0].toUpperCase() + phrase.slice(1);
}

/**
 * The shipping part of the checkout form (shippingChoice).
 * @param {Record<string, any>} quote The shipping options.
 * @param {string} country The chosen country.
 * @param {string} method The chosen method.
 * @param {Record<string, any>} summaries The totals per available method.
 * @param {boolean} business Whether the amounts are excl. VAT.
 * @returns {Record<string, any>} The shipping model.
 */
function shippingOf(quote, country, method, summaries, business) {
  const chosen = quote.options.find((/** @type {any} */ option) => option.method === method && option.available);
  const options = quote.options.map((/** @type {any} */ option) => {
    const businessPrice = option.available && business && summaries[option.method] ? summaries[option.method].shipping.priceExcl : undefined;
    const displayPrice = businessPrice !== undefined ? businessPrice : option.price;
    const price = !option.available ? '' : option.free && option.method !== 'ophalen' ? 'Gratis' : displayPrice > 0 ? formatPrice(displayPrice) : 'Gratis';
    return {
      method: option.method,
      label: option.label,
      available: Boolean(option.available),
      checked: option.method === method,
      price: option.available ? price : 'Niet beschikbaar',
      lead: option.available && option.leadText ? leadOf(option) : '',
      reason: !option.available && option.reason ? option.reason : '',
      note: option.available ? option.note : '',
      data: OrderPages.summaryAttributes(option, summaries[option.method], business),
    };
  });
  return {
    countries: quote.countries.length > 1 ? quote.countries.map((/** @type {any} */ entry) => ({ code: entry.code, name: entry.name })) : null,
    country,
    options,
    chosenNote: chosen && chosen.note ? chosen.note : '',
  };
}

/**
 * One address block of the checkout form (addressBlock).
 * @param {Record<string, any>} value The filled-in values.
 * @param {boolean} delivery Whether this is the delivery address (field names with prefix `delivery`).
 * @returns {Record<string, any>} The block model.
 */
function addressOf(value, delivery) {
  /**
   * The field name of this block.
   * @param {string} field The base name.
   * @returns {string} The field name.
   */
  const name = (field) => (delivery ? `delivery${field[0].toUpperCase()}${field.slice(1)}` : field);
  return {
    postcode: String(value[name('postcode')] || ''),
    street: String(value[name('street')] || ''),
    city: String(value[name('city')] || ''),
    manual: value[delivery ? 'deliveryAddressManual' : 'addressManual'] === 'ja',
  };
}

/**
 * A text field value from the form input (strings only; a repeated field arrives as a list and counts as its text).
 * @param {*} value The value.
 * @returns {string} The text.
 */
function textOf(value) {
  return value === undefined || value === null ? '' : String(value);
}

/**
 * The checkout page (checkoutPage).
 * @param {PageState & { cart: Record<string, any>, quote: Record<string, any>, country: string, method: string, summary?: ?Record<string, any>, summaries?: Record<string, any>, values?: Record<string, any>, error?: string, viewer: Record<string, any>, paymentOptions?: string[], guest?: boolean }} input The inputs of checkoutPage() plus the shared inputs.
 * @returns {Record<string, any>} The view model.
 */
function checkoutModel({ cart, quote, country, method, summary = null, summaries = {}, values = {}, error = '', viewer, paymentOptions = ['rekening'], guest = false, ...state }) {
  const profile = viewer.profile || {};
  /** @type {Record<string, any>} */
  const value = { name: viewer.displayName, email: viewer.email, company: profile.companyName || '', vatNumber: profile.vatNumber || '', ...values };
  const chosen = quote.options.find((/** @type {any} */ option) => option.method === method && option.available);
  const business = Boolean(cart.pricesExcl);
  const deliverySame = deliverySameOf(values);
  const total = summary ? summary.totals.total : cart.totals.total;
  const shippingShown = summary ? (business ? summary.shipping.priceExcl : summary.shipping.price) : 0;
  const onlineOnly = paymentOptions.length === 1 && paymentOptions[0] === 'online';
  const events = Analytics.checkoutEvents({ items: OrderPages.analyticsItems(cart.lines, business), value: total, loggedIn: !guest, guestForm: guest, error });
  const orderKey = OrderPages.ORDER_KEY_PATTERN.test(textOf(value.orderKey)) ? textOf(value.orderKey) : crypto.randomUUID();
  return {
    ...baseOf(state, { root: '../', title: `Afrekenen \u2013 ${shopName}`, description: `Reken je bestelling af bij ${shopName}.`, scripts: ['adres.js', 'afrekenen.js'], events }),
    page: {
      kind: 'checkout',
      error,
      expectedTotal: String(total),
      orderKey,
      guest,
      business,
      name: textOf(value.name),
      company: textOf(value.company),
      vat: !business && !guest ? 'private' : business ? 'business' : '',
      vatNumber: textOf(value.vatNumber),
      accountEmail: viewer.email ? String(viewer.email) : '',
      email: textOf(value.email),
      phone: textOf(value.phone),
      shipping: shippingOf(quote, country, method, summaries, business),
      deliverySame,
      billing: { ...addressOf(value, false), countries: quote.countries.length > 1 ? quote.countries.map((/** @type {any} */ entry) => ({ code: entry.code, name: entry.name })) : null, country: textOf(value.billingCountry || 'NL') },
      delivery: addressOf(value, true),
      note: textOf(value.note),
      dropship: guest || !business ? null : { on: value.dropshipping === 'ja', proofEmail: textOf(value.dropshipProofEmail) },
      payment: { options: paymentOptions, selected: paymentOptions.includes(value.paymentMethod) ? value.paymentMethod : paymentOptions[0] || '' },
      terms: value.terms === 'ja',
      opened: String(Date.now()),
      submit: onlineOnly ? 'Bestellen en betalen' : 'Bestelling plaatsen',
      summary: {
        items: (summary ? summary.lines : cart.lines).map((/** @type {any} */ line) => ({ text: `${line.qty} \u00d7 ${line.name}`, price: formatPrice(business ? line.lineExcl : line.lineTotal) })),
        ship: chosen ? { label: OrderPages.shippingCaption(chosen.label, chosen.price > 0, business), price: chosen.price > 0 ? formatPrice(shippingShown) : 'Gratis' } : null,
        totalCaption: OrderPages.totalCaption(business, Boolean(summary && summary.shifted)),
        total: formatPrice(total),
        vatNote: OrderPages.vatNoteText(business, Boolean(summary && summary.shifted), Boolean(summary && summary.otherNumber)),
        trust: { leadText: chosen && chosen.leadText ? leadOf(chosen) : '', freeFrom: 0, business, online: paymentOptions.includes('online') },
      },
    },
  };
}

/**
 * The checkout login wall (checkoutLoginPage).
 * @param {PageState & { cart: Record<string, any>, guestAllowed?: boolean }} input The priced cart and whether ordering without account is possible.
 * @returns {Record<string, any>} The view model.
 */
function checkoutLoginModel({ cart, guestAllowed = false, ...state }) {
  const events = Analytics.checkoutEvents({ items: OrderPages.analyticsItems(cart.lines, cart.pricesExcl), value: cart.totals.total, loggedIn: false });
  return { ...baseOf(state, { root: '../', title: `Afrekenen \u2013 ${shopName}`, description: `Log in om af te rekenen bij ${shopName}.`, events }), page: { kind: 'checkout-login', guestAllowed } };
}

/**
 * The address lines of the delivery block (deliveryBlock).
 * @param {Record<string, any>} order The order.
 * @returns {Record<string, any>} The delivery model.
 */
function deliveryOf(order) {
  if (order.shipping && order.shipping.method === 'ophalen') return { pickup: true };
  /**
   * The printed lines of one address.
   * @param {any} address The address.
   * @returns {string[]} Company, name, street and postcode + city.
   */
  const lines = (address) => [order.customer.company, order.customer.name, address.street, `${address.postcode} ${address.city}`].filter(Boolean).map(String);
  const tracking = order.shipping && order.shipping.tracking ? { url: order.shipping.tracking.url, code: order.shipping.tracking.code } : null;
  const billing = order.deliverySame === false && order.billingAddress && order.billingAddress.street ? lines(order.billingAddress) : null;
  const eta = order.shipping && order.shipping.method !== 'ophalen' ? DeliveryTimes.etaPhrase(order.shipping.eta) : '';
  return { pickup: false, address: lines(order.address), billing, eta: eta && !tracking && order.status === 'nieuw' ? eta[0].toUpperCase() + eta.slice(1) : '', tracking };
}

/**
 * The payment block of an online order (paymentBlock).
 * @param {Record<string, any>} order The online order.
 * @param {{ payError: string, waiting: boolean }} state The pay error and whether the order still waits for payment.
 * @returns {Record<string, any>} The payment model.
 */
function paymentOf(order, { payError, waiting }) {
  const pay = order.pay;
  if (pay.status === 'betaald') {
    const method = OrderPages.PAYMENT_METHODS[/** @type {keyof typeof OrderPages.PAYMENT_METHODS} */ (pay.method)] || pay.method;
    return { state: 'paid', paidOn: OrderPages.formatDate(pay.paidAt), method: method || '' };
  }
  if (!waiting) return { state: 'closed', cancelled: order.status === 'geannuleerd' };
  return { state: pay.status === 'mislukt' ? 'failed' : 'open', error: payError };
}

/**
 * The delivery status block (deliveryStatusBlock).
 * @param {?Record<string, any>} fulfilment The delivery status from the API.
 * @returns {?Record<string, any>} The model, or null when there is nothing to show.
 */
function fulfilmentOf(fulfilment) {
  if (!fulfilment || (!fulfilment.hasBackorder && !fulfilment.shipments.length)) return null;
  /**
   * The status text of one line.
   * @param {Record<string, any>} line The line.
   * @returns {string} The text.
   */
  const label = (line) => (line.status === 'geleverd' ? 'Geleverd' : line.backorder > 0 && line.delivered > 0 ? 'Deels in backorder' : line.backorder > 0 ? 'In backorder' : 'In behandeling');
  return {
    lines: fulfilment.lines.map((/** @type {any} */ line) => ({ name: line.name, code: line.code, ordered: line.ordered, delivered: line.delivered, backorder: line.backorder, label: label(line), expected: line.backorder > 0 ? OrderPages.expectedText(line.expectedOn) : '' })),
    shipments: fulfilment.shipments.map((/** @type {any} */ shipment) => `${shipment.number}${shipment.shippedAt ? ` (${OrderPages.formatDate(shipment.shippedAt)})` : ''}${shipment.trackingCode ? `, volgcode ${shipment.trackingCode}` : ''}`).join(' \u00b7 '),
  };
}

/**
 * The dropshipping block (dropshipBlock).
 * @param {Record<string, any>} order The order.
 * @returns {?Record<string, any>} The model, or null without dropshipping.
 */
function dropshipOf(order) {
  const drop = order.dropshipping;
  if (!drop) return null;
  return { proofEmail: drop.proofEmail, slip: drop.slip ? { name: drop.slip.name, pages: drop.slip.pages } : null, open: order.status === 'nieuw' && !order.packingSlip };
}

/**
 * The edit block (editBlock).
 * @param {Record<string, any>} order The order (with `edit` and line ids).
 * @param {string} notice The outcome code of an earlier change.
 * @returns {?Record<string, any>} The model, or null when the order cannot be changed.
 */
function editOf(order, notice) {
  if (!order.edit || order.status !== 'nieuw') return null;
  const message = notice === 'ok' ? { kind: 'info', text: 'Je bestelling is gewijzigd. We hebben je een nieuwe bevestiging gestuurd.' }
    : Object.hasOwn(OrderPages.EDIT_ERRORS, notice) ? { kind: 'error', text: OrderPages.EDIT_ERRORS[/** @type {keyof typeof OrderPages.EDIT_ERRORS} */ (notice)] } : null;
  if (!order.edit.allowed) return { allowed: false, message };
  const onlyMore = order.edit.paid || !order.edit.full;
  const hint = order.edit.paid ? 'Je bestelling is al betaald: je kunt artikelen toevoegen of een aantal verhogen. Het extra bedrag krijg je op een aparte factuur.'
    : order.edit.full ? 'Zet een aantal op 0 om een regel te verwijderen.' : 'We zijn al begonnen met picken: je kunt alleen nog artikelen toevoegen of een aantal verhogen.';
  return { allowed: true, message, hint, lines: order.lines.filter((/** @type {any} */ line) => line.lineId).map((/** @type {any} */ line) => ({ lineId: line.lineId, name: line.name, code: line.code, qty: line.qty, min: onlyMore ? line.qty : 0 })) };
}

/**
 * The returns block (returnsBlock in storefront-return-pages.js).
 * @param {?{ items: Record<string, any>[], eligibility: Record<string, any>, values?: Record<string, any>, error?: string }} view The earlier returns, what can go back, and on an error the values and message; null when returning is off.
 * @returns {?Record<string, any>} The model, or null when there is nothing to show.
 */
function returnsOf(view) {
  if (!view) return null;
  const { items, eligibility, values = {}, error = '' } = view;
  if (!items.length && !eligibility.shipped && !error) return null;
  const earlier = items.map((record) => {
    const partial = Boolean(record.declined && record.declined.length);
    const lines = record.lines.map((/** @type {any} */ line) => ({ kind: partial ? 'ok' : '', text: `${line.qty} \u00d7 ${line.name}${partial && record.requested ? ` (je vroeg er ${record.requested.find((/** @type {any} */ asked) => asked.code === line.code)?.qty ?? line.qty})` : ''}` }))
      .concat(partial ? record.declined.map((/** @type {any} */ line) => ({ kind: 'no', text: `${line.qty} \u00d7 ${line.name}` })) : []);
    return { id: record.id, number: record.number, status: record.status, statusLabel: record.statusLabel, date: OrderPages.formatDate(record.createdAt), lines, decisionNote: record.decisionNote || '', credit: record.credit ? record.credit.number : '', rejected: record.status === 'afgewezen', withdraw: record.status === 'aangevraagd' };
  });
  const form = eligibility.lines.length ? {
    lines: eligibility.lines.map((/** @type {any} */ line) => ({ code: line.code, name: line.name, qty: line.qty, value: textOf(values[`qty:${line.code}`]) })),
    reasons: Object.entries(REASONS).map(([key, label]) => ({ key, label, selected: values.reason === key })),
    note: textOf(values.note),
    until: formatDateTime(eligibility.until),
  } : null;
  return { error, earlier, form, closedNote: form ? '' : !eligibility.open ? `De termijn van ${RETURN_DAYS} dagen om een retour aan te vragen is verstreken.` : 'Er is niets meer om terug te sturen.' };
}

/**
 * The order page (orderPage).
 * @param {PageState & { order: Record<string, any>, thanks?: boolean, invoice?: ?Record<string, any>, returns?: ?Record<string, any>, payError?: string, autoPay?: boolean, guest?: boolean, accountOffer?: ?{ error?: string }, accountCreated?: boolean, editNotice?: string }} input The inputs of orderPage() (returns as the data of returnsBlock instead of its HTML) plus the shared inputs.
 * @returns {Record<string, any>} The view model.
 */
function orderModel({ order, thanks = false, invoice = null, returns = null, payError = '', autoPay = false, guest = false, accountOffer = null, accountCreated = false, editNotice = '', ...state }) {
  const business = order.customerGroup === 'zakelijk';
  const online = order.payment === 'online' && order.pay;
  const paid = Boolean(online && order.pay.status === 'betaald');
  const waiting = Boolean(online && !paid && order.status === 'nieuw');
  const shifted = Boolean(order.vat && order.vat.shifted);
  const subtotal = order.totals.byRate.reduce((/** @type {number} */ sum, /** @type {any} */ row) => sum + row.excl, 0);
  const events = thanks && !waiting ? Analytics.purchaseEvents({ number: order.number, total: order.totals.total, tax: order.totals.byRate.reduce((/** @type {number} */ sum, /** @type {any} */ row) => sum + row.vat, 0), shipping: order.shipping ? order.shipping.price : 0, payment: order.payment, guest: Boolean(order.guest), items: OrderPages.analyticsItems(order.lines, business) }) : [];
  const shippingShown = order.shipping ? (business && order.shipping.priceExcl !== undefined ? order.shipping.priceExcl : order.shipping.price) : 0;
  return {
    ...baseOf(state, { root: '../../', title: `Bestelling ${order.number} \u2013 ${shopName}`, description: `Je bestelling bij ${shopName}.`, scripts: order.dropshipping && order.status === 'nieuw' && !order.packingSlip ? ['pakbon.js'] : [], events, refresh: autoPay && waiting && !payError ? 'betalen/' : '' }),
    page: {
      kind: 'order',
      id: String(order.id),
      number: order.number,
      thanks,
      thanksText: paid ? ` We hebben je betaling ontvangen en sturen een bevestiging${guest ? ' met de link naar deze bestelling' : ''} naar ${order.email}.` : waiting ? ' Rond je betaling af, dan bevestigen we je bestelling per mail.' : ` We sturen een bevestiging naar ${order.email}. Je bestelling gaat op rekening: je ontvangt de factuur van ons.`,
      placedText: `Geplaatst op ${OrderPages.formatDate(order.createdAt)}. ${online ? (paid ? 'Je hebt online betaald.' : 'Je bestelling wordt online betaald.') : 'Je bestelling gaat op rekening.'}`,
      business,
      rows: order.lines.map((/** @type {any} */ line) => ({ name: line.name, code: line.code, unit: formatPrice(business ? line.unitExcl : line.unitIncl), qty: line.qty, total: formatPrice(business && line.lineExcl !== undefined ? line.lineExcl : line.lineTotal) })),
      shipping: order.shipping ? { caption: OrderPages.shippingCaption(order.shipping.label, order.shipping.price > 0, business), price: order.shipping.price > 0 ? formatPrice(shippingShown) : 'Gratis' } : null,
      totals: { subtotal: formatPrice(subtotal), byRate: order.totals.byRate.map((/** @type {any} */ row) => ({ rate: row.rate, excl: formatPrice(row.excl), vat: formatPrice(row.vat) })), total: formatPrice(order.totals.total), caption: shifted ? 'Totaal (btw verlegd)' : 'Totaal incl. btw' },
      vatNote: shifted ? `Btw verlegd naar de afnemer${order.vat.number ? ` (btw-nummer ${order.vat.number})` : ''}.` : business && order.vat && order.vat.number ? `Btw-nummer: ${order.vat.number}` : '',
      delivery: deliveryOf(order),
      payment: online ? paymentOf(order, { payError, waiting }) : null,
      statusLabel: order.statusLabel,
      invoice: invoice ? invoice.number : '',
      fulfilment: fulfilmentOf(order.fulfilment),
      history: order.history.map((/** @type {any} */ step) => `${OrderPages.STATUS_LABELS[/** @type {keyof typeof OrderPages.STATUS_LABELS} */ (step.status)] || step.status} (${OrderPages.formatDate(step.at)})`).join(' \u2192 '),
      dropship: dropshipOf(order),
      thanksSlip: thanks,
      edit: guest ? null : editOf(order, editNotice),
      returns: returnsOf(/** @type {any} */ (returns)),
      guest,
      accountCreated,
      accountOffer: accountOffer ? { email: order.email, error: accountOffer.error || '' } : null,
      reorder: order.lines.length > 0,
    },
  };
}

/**
 * The page for a guest without access to the order (guestNoAccessPage).
 * @param {PageState} state The shared inputs.
 * @returns {Record<string, any>} The view model.
 */
function guestNoAccessModel(state) {
  return { ...baseOf(state, { root: '../../', title: `Je bestelling \u2013 ${shopName}`, description: `Je bestelling bij ${shopName}.` }), page: { kind: 'guest-no-access' } };
}

/**
 * The page for a personal link that no longer works (guestLinkInvalidPage).
 * @param {PageState} state The shared inputs.
 * @returns {Record<string, any>} The view model.
 */
function guestLinkInvalidModel(state) {
  return { ...baseOf(state, { root: '../../', title: `Link werkt niet \u2013 ${shopName}`, description: 'De link naar je bestelling werkt niet meer.' }), page: { kind: 'guest-link-invalid' } };
}

module.exports = { checkoutModel, checkoutLoginModel, orderModel, guestNoAccessModel, guestLinkInvalidModel };
