// View models of the shop's account pages for the Vue pages in the new stack (ADR 0154, Melding: TAK-0168): log in,
// register, forgotten password, new password, confirm e-mail address, Mijn account, Mijn bestellingen, the project
// lists and the quotes. Resolves exactly what the renderers in storefront-account-pages.js, storefront-order-pages.js,
// storefront-project-list-pages.js (with the quote request form) and storefront-shop-quote-pages.js decide for one request (which blocks, which
// buttons, which notice, formatted prices and dates) and returns it as plain JSON. These pages never have a canonical
// address (noindex) and are personal. The contract is frontend/shop/model.ts (AccountPageModel).

// @ts-check
const { formatPrice } = require('./storefront-pages');
const { formatDate, expectedText } = require('./storefront-order-pages');
const ProjectListPages = require('./storefront-project-list-pages');
const QuotePages = require('./storefront-shop-quote-pages');
const { headModelOf, layoutModelOf, shopName } = require('./storefront-vue-model');

/**
 * @typedef {{ content: { site: Record<string, any>, pages: any[] }, shop: Record<string, any>, groups: Record<string, any>[], plannerOn: boolean }} PageState
 * The shared inputs of every account page: the site content, the visitor's shop flags, the menu groups and the planner switch.
 */

/**
 * The common part of every account page model: layout, head (always noindex), root and the page's own script.
 * @param {PageState} state The shared inputs.
 * @param {{ root: string, title: string, description: string, script?: string }} page The relative root, title, description and an extra script from the assets.
 * @returns {Record<string, any>} The model without the `page` part.
 */
function baseOf({ content, shop, groups, plannerOn }, { root, title, description, script = '' }) {
  return {
    layout: layoutModelOf(content, shop, groups, plannerOn),
    head: { ...headModelOf(shop, { title, description, canonicalPath: null, ogImage: '', ogType: 'website', jsonLd: [] }), events: '' },
    canonical: false,
    root,
    scripts: { page: script },
  };
}

/**
 * The model of a page with one form in the account frame (formPage in storefront-account-pages.js).
 * @param {PageState} state The shared inputs.
 * @param {string} title The browser title (without the shop name).
 * @param {string} heading The heading on the page.
 * @param {Record<string, any>} page The page part.
 * @param {string} [script] An extra script from the assets.
 * @returns {Record<string, any>} The view model.
 */
function formPageModel(state, title, heading, page, script = '') {
  return { ...baseOf(state, { root: '../', title: `${title} \u2013 ${shopName}`, description: `${heading} bij ${shopName}.`, script }), page: { heading, ...page } };
}

/**
 * The fields of a link from the mail (webshop API: token and address, or id, expiry and signature) as name/value pairs.
 * @param {?Record<string, string>} link The fields, or null when the script reads the token from #t=.
 * @returns {?{ name: string, value: string }[]} The pairs, or null.
 */
function linkFieldsOf(link) {
  return link ? Object.entries(link).map(([name, value]) => ({ name, value })) : null;
}

/**
 * The login page (loginPage).
 * @param {PageState & { error?: string, login?: string, next?: string }} input The shared inputs, error, filled-in login name and destination.
 * @returns {Record<string, any>} The view model.
 */
function loginModel({ error = '', login = '', next = '', ...state }) {
  return formPageModel(state, 'Inloggen', 'Inloggen', { kind: 'login', error, login, next });
}

/**
 * The register page (registerPage).
 * @param {PageState & { error?: string, displayName?: string, email?: string, next?: string, business?: boolean, companyName?: string, kvkNumber?: string, vatNumber?: string }} input The shared inputs and the filled-in values.
 * @returns {Record<string, any>} The view model.
 */
function registerModel({ error = '', displayName = '', email = '', next = '', business = false, companyName = '', kvkNumber = '', vatNumber = '', ...state }) {
  return formPageModel(state, 'Registreren', 'Account maken', { kind: 'register', error, displayName, email, next, business, values: { companyName, kvkNumber, vatNumber }, opened: String(Date.now()) });
}

/**
 * The planner sign-up page (plannerPage, Melding: TAK-0179): a free account and straight on to the planner.
 * @param {PageState & { error?: string, displayName?: string, email?: string }} input The shared inputs, error and filled-in values.
 * @returns {Record<string, any>} The view model.
 */
function plannerModel({ error = '', displayName = '', email = '', ...state }) {
  return formPageModel(state, 'Planner', 'Naar de planner', { kind: 'planner', error, displayName, email, opened: String(Date.now()) });
}

/**
 * The forgotten password page (forgotPage).
 * @param {PageState & { error?: string, email?: string, sent?: boolean }} input The shared inputs, error, filled-in address and whether the mail went.
 * @returns {Record<string, any>} The view model.
 */
function forgotModel({ error = '', email = '', sent = false, ...state }) {
  return formPageModel(state, 'Wachtwoord vergeten', 'Wachtwoord vergeten', { kind: 'forgot', error, email, sent, opened: String(Date.now()) });
}

/**
 * The new password page (resetPage); without link fields the page loads account-link.js, which reads the token from #t=.
 * @param {PageState & { error?: string, done?: boolean, expired?: boolean, link?: ?Record<string, string> }} input The shared inputs and the state.
 * @returns {Record<string, any>} The view model.
 */
function resetModel({ error = '', done = false, expired = false, link = null, ...state }) {
  return formPageModel(state, 'Nieuw wachtwoord', 'Nieuw wachtwoord kiezen', { kind: 'reset', error, done, expired, link: linkFieldsOf(link) }, link ? '' : 'account-link.js');
}

/**
 * The confirm e-mail address page (verifyPage).
 * @param {PageState & { error?: string, done?: boolean, link?: ?Record<string, string> }} input The shared inputs and the state.
 * @returns {Record<string, any>} The view model.
 */
function verifyModel({ error = '', done = false, link = null, ...state }) {
  return formPageModel(state, 'E-mailadres bevestigen', 'E-mailadres bevestigen', { kind: 'verify', error, done, link: linkFieldsOf(link) }, error || link ? '' : 'account-link.js');
}

/**
 * The business block of Mijn account (businessSection): what the customer sees.
 * @param {Record<string, any>} viewer The logged-in user.
 * @param {Record<string, any>} profile Customer group and company data.
 * @param {{ error: string, values: Record<string, any>, requested: boolean, viesName: string }} form The state of the request form.
 * @returns {Record<string, any>} { kind: 'none' | 'business' | 'pending' | 'form', ... }.
 */
function businessOf(viewer, profile, { error, values, requested, viesName }) {
  if (!viewer.isCustomer) return { kind: 'none' };
  if (profile.customerGroup === 'zakelijk') {
    return { kind: 'business', details: [profile.companyName, profile.kvkNumber && `KvK ${profile.kvkNumber}`, profile.vatNumber && `btw ${profile.vatNumber}`].filter(Boolean).join(' \u00b7 ') };
  }
  if (profile.businessRequest === 'aangevraagd') return { kind: 'pending', requested };
  return { kind: 'form', error, viesName, values: { companyName: String(values.companyName || ''), kvkNumber: String(values.kvkNumber || ''), vatNumber: String(values.vatNumber || '') }, opened: String(Date.now()) };
}

/**
 * The e-mail block of Mijn account (verificationSection).
 * @param {Record<string, any>} viewer The logged-in user.
 * @param {{ available?: boolean, sent?: string, verified?: boolean }} verification Whether mail can go, the outcome of resending and whether it was just confirmed.
 * @returns {Record<string, any>} { kind: 'none' | 'verified' | 'resend', ... }.
 */
function verificationOf(viewer, { available = false, sent = '', verified = false }) {
  if (!viewer.email) return { kind: 'none' };
  if (viewer.emailVerified) return { kind: 'verified', verified };
  if (!available) return { kind: 'none' };
  return { kind: 'resend', sent: ['ja', 'nee', 'limiet'].includes(sent) ? sent : '' };
}

/**
 * Mijn account (accountPage).
 * @param {PageState & { viewer: Record<string, any>, ordering?: boolean, projectLists?: boolean, shopQuotes?: boolean, profile?: Record<string, any>, error?: string, values?: Record<string, any>, requested?: boolean, verification?: Record<string, any>, viesName?: string }} input The shared inputs, the logged-in user and the options of accountPage().
 * @returns {Record<string, any>} The view model.
 */
function accountModel({ viewer, ordering = false, projectLists = false, shopQuotes = false, profile = {}, error = '', values = {}, requested = false, verification = {}, viesName = '', ...state }) {
  return {
    ...baseOf(state, { root: '../', title: `Mijn account \u2013 ${shopName}`, description: `Je account bij ${shopName}.` }),
    page: {
      kind: 'account',
      displayName: String(viewer.displayName || ''), username: String(viewer.username || ''), email: String(viewer.email || ''),
      verification: verificationOf(viewer, verification),
      business: businessOf(viewer, profile, { error, values, requested, viesName }),
      orders: Boolean(ordering), projectLists: Boolean(projectLists), shopQuotes: Boolean(shopQuotes), appLinks: !viewer.isCustomer,
    },
  };
}

/**
 * Mijn bestellingen (ordersPage): one page of the order history and, on the first page, the open backorders.
 * @param {PageState & { list: { items: Record<string, any>[], total: number }, page?: number, pageSize?: number, backorders?: Record<string, any>[] }} input The shared inputs, the orders of this page, the paging and the backorder lines.
 * @returns {Record<string, any>} The view model.
 */
function ordersModel({ list, page = 1, pageSize = 25, backorders = [], ...state }) {
  return {
    ...baseOf(state, { root: '../', title: `Mijn bestellingen \u2013 ${shopName}`, description: `Je bestellingen bij ${shopName}.` }),
    page: {
      kind: 'orders',
      backorders: page === 1 ? (backorders || []).map((row) => ({ orderId: String(row.orderId), orderNumber: String(row.orderNumber), name: String(row.name), code: String(row.code), qty: `${row.backorder}${row.unit ? ` ${row.unit}` : ''}`, expected: expectedText(row.expectedOn) })) : [],
      rows: list.items.map((order) => ({ id: String(order.id), number: String(order.number), date: formatDate(order.createdAt), status: String(order.statusLabel), total: formatPrice(order.total) })),
      hasAny: list.total > 0,
      page,
      pages: Math.max(1, Math.ceil(list.total / pageSize)),
    },
  };
}

/**
 * A notice at the top of a project list or quote page, by its fixed code (never text from the address).
 * @param {Record<string, string[]>} notices The notices of the page kind.
 * @param {string} code The code from ?melding=.
 * @returns {?{ className: string, text: string }} The notice, or null for an unknown code.
 */
function noticeOf(notices, code) {
  const notice = Object.hasOwn(notices, code) ? notices[code] : null;
  return notice ? { className: notice[0], text: notice[1] } : null;
}

/**
 * Mijn account > Projectlijsten (projectListsPage).
 * @param {PageState & { result: { lists?: Record<string, any>[], error?: string }, notice?: string }} input The shared inputs, the API outcome and the notice code.
 * @returns {Record<string, any>} The view model.
 */
function projectListsModel({ result, notice = '', ...state }) {
  const status = result.error === 'business_only' ? 'business_only' : result.error ? 'error' : !result.lists || !result.lists.length ? 'empty' : 'list';
  return {
    ...baseOf(state, { root: '../../', title: `Projectlijsten \u2013 ${shopName}`, description: `Je projectlijsten bij ${shopName}.` }),
    page: {
      kind: 'project-lists', notice: noticeOf(ProjectListPages.NOTICES, notice), status,
      lists: status === 'list' ? (result.lists || []).map((list) => ({ id: String(list.id), name: String(list.name), note: String(list.note || ''), lineCount: String(list.line_count), value: formatPrice((list.value_excl_cents || 0) / 100) })) : [],
    },
  };
}

/**
 * One project list (projectListPage).
 * @param {PageState & { list: Record<string, any>, notice?: string }} input The shared inputs, the list from the API and the notice code.
 * @returns {Record<string, any>} The view model.
 */
function projectListModel({ list, notice = '', ...state }) {
  return {
    ...baseOf(state, { root: '../../../', title: `${list.name} \u2013 ${shopName}`, description: `Je projectlijst bij ${shopName}.` }),
    page: {
      kind: 'project-list', notice: noticeOf(ProjectListPages.NOTICES, notice), name: String(list.name), note: String(list.note || ''),
      lines: list.lines.map((/** @type {Record<string, any>} */ line) => ({ name: String(line.name), code: String(line.code), available: Boolean(line.available), qty: String(line.qty), unit: line.available ? formatPrice(line.unit_excl_cents / 100) : '', total: line.available ? formatPrice(line.line_excl_cents / 100) : '' })),
      total: formatPrice((list.total_excl_cents || 0) / 100),
    },
  };
}

/**
 * An amount in cents from the API as price text, empty when there is none.
 * @param {?number|undefined} cents The amount in cents.
 * @returns {string} The price, or an empty text.
 */
function centsText(cents) {
  return cents === null || cents === undefined ? '' : formatPrice(cents / 100);
}

/**
 * Mijn account > Offertes (shopQuotesPage).
 * @param {PageState & { result: { quotes?: Record<string, any>[], error?: string }, notice?: string }} input The shared inputs, the API outcome and the notice code.
 * @returns {Record<string, any>} The view model.
 */
function shopQuotesModel({ result, notice = '', ...state }) {
  const status = result.error === 'business_only' ? 'business_only' : result.error ? 'error' : !result.quotes || !result.quotes.length ? 'empty' : 'list';
  const labels = /** @type {Record<string, string>} */ (QuotePages.STATUS_LABELS);
  return {
    ...baseOf(state, { root: '../../', title: `Offertes \u2013 ${shopName}`, description: `Je offertes bij ${shopName}.` }),
    page: {
      kind: 'quotes', notice: noticeOf(QuotePages.NOTICES, notice), status,
      quotes: status === 'list' ? (result.quotes || []).map((quote) => ({ id: String(quote.id), number: String(quote.number), link: quote.status !== 'aangevraagd', title: String(quote.title || ''), status: labels[quote.status] || '', validUntil: QuotePages.dateOf(quote.valid_until), amount: formatPrice((quote.excl_cents || 0) / 100) })) : [],
    },
  };
}

/**
 * One quote (shopQuotePage) with the lines and, while it is open, the form "Akkoord, bestellen".
 * @param {PageState & { quote: Record<string, any>, notice?: string }} input The shared inputs, the quote from the API and the notice code.
 * @returns {Record<string, any>} The view model.
 */
function shopQuoteModel({ quote, notice = '', ...state }) {
  const labels = /** @type {Record<string, string>} */ (QuotePages.STATUS_LABELS);
  return {
    ...baseOf(state, { root: '../../../', title: `Offerte ${quote.number} \u2013 ${shopName}`, description: `Je offerte bij ${shopName}.` }),
    page: {
      kind: 'quote', notice: noticeOf(QuotePages.NOTICES, notice), number: String(quote.number), status: labels[quote.shop_status] || '',
      validUntil: quote.valid_until ? QuotePages.dateOf(quote.valid_until) : '', reference: String(quote.reference || ''), title: String(quote.title || ''),
      deliveryAddress: String(quote.delivery_address || ''), intro: String(quote.intro || ''),
      lines: (quote.lines || []).map((/** @type {Record<string, any>} */ line) => ({ description: String(line.description), code: String(line.code || ''), quantity: `${line.quantity} ${line.unit || ''}`, unit: centsText(line.unit_price_cents), amount: centsText(line.amount_cents) })),
      excl: formatPrice((quote.excl_cents || 0) / 100), vat: formatPrice((quote.vat_cents || 0) / 100), total: formatPrice((quote.total_cents || 0) / 100),
      canRespond: Boolean(quote.can_respond), version: String(quote.version || ''),
    },
  };
}

/**
 * The quote request form below the cart (quoteFormPage, /winkelwagen/offerte/): project fields, the customer's project
 * lists to choose from and the error by its fixed code. Only reached by a logged-in business customer (the route decides).
 * @param {PageState & { lists?: Record<string, any>[], values?: Record<string, string>, error?: string }} input The shared inputs, the project lists, the filled-in values and the error code.
 * @returns {Record<string, any>} The view model.
 */
function quoteFormModel({ lists = [], values = {}, error = '', ...state }) {
  const errors = /** @type {Record<string, string>} */ (ProjectListPages.QUOTE_FORM_ERRORS);
  /**
   * A filled-in value as text, empty when there was none.
   * @param {string} name The field name.
   * @returns {string} The value.
   */
  const value = (name) => String(values[name] || '');
  return {
    ...baseOf(state, { root: '../../', title: `Offerte aanvragen \u2013 ${shopName}`, description: `Vraag een offerte aan bij ${shopName}.` }),
    page: {
      kind: 'quote-form',
      error: Object.hasOwn(errors, error) ? errors[error] : '',
      values: { name: value('name'), wishDate: value('wish_date'), address: value('address'), contactName: value('contact_name'), contactPhone: value('contact_phone'), ofaNumber: value('ofa_number'), remark: value('remark') },
      lists: lists.map((list) => ({ id: String(list.id), name: String(list.name), selected: values.project_list_id === list.id })),
    },
  };
}

module.exports = { loginModel, registerModel, plannerModel, forgotModel, resetModel, verifyModel, accountModel, ordersModel, projectListsModel, projectListModel, shopQuotesModel, shopQuoteModel, quoteFormModel };
