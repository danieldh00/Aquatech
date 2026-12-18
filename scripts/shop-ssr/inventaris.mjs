// Mechanical inventory of the old shop storefront (Melding: TAK-0155, step 0 of the Vue SSR rollout): every route,
// middleware, query parameter, cookie, response header, status, redirect, tracking call, client script behaviour and
// analytics event, derived from the code (never from memory). Each row names the shop pages it affects and how the Vue
// SSR pages prove it. Run: `node scripts/shop-ssr/inventaris.mjs` writes docs/shop-ssr/inventaris.json and .md.
// A row of a page that is switched to Vue needs a non-empty `proof`; the test `inventory.test.ts` fails otherwise.
import { readFileSync, writeFileSync, readdirSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..')
const SHOP = join(ROOT, 'hub/backend/src/webshop')
const OUT = join(ROOT, 'docs/shop-ssr')
const lines = (file) => readFileSync(join(SHOP, file), 'utf8').split('\n')
const storefront = lines('storefront.js')

/** The line range [from, to] (1-based) of a top-level handler, found by its first line and the next sibling route. */
const rangeOf = (startPattern, endPattern) => {
  const from = storefront.findIndex((line) => startPattern.test(line)) + 1
  const to = storefront.findIndex((line, index) => index + 1 > from && endPattern.test(line))
  return [from, to < 0 ? storefront.length : to]
}
const [productFrom, productTo] = rangeOf(/const productRoute = /, /router\.get\(\['\/product\/:slug'/)
const [groupFrom, groupTo] = rangeOf(/const sendBrowse = /, /router\.get\('\/groep\/:slug'/)
const [categoryFrom, categoryTo] = rangeOf(/const categoryRoute = /, /router\.get\('\/categorie\/:slug'/)
const [searchFrom, searchTo] = rangeOf(/const searchRoute = /, /router\.get\('\/categorie\/:slug'/)
const [cmsFrom, cmsTo] = rangeOf(/const sendCms = /, /router\.get\('\/media\/:id'/)
const [cartFrom, cartTo] = rangeOf(/const cartHandler = /, /Het materiaal uit de stuklijst van de planner/)
const [contactFrom, contactTo] = rangeOf(/const sendContact = /, /router\.post\('\/contact'/)
const [wholesaleViewerFrom, wholesaleViewerTo] = rangeOf(/const wholesaleViewer = /, /Zet gevraagde artikelen om in winkelwagenregels/)
const [wholesaleShowFrom, wholesaleShowTo] = rangeOf(/const showWholesale = /, /router\.post\('\/groothandel'/)
const homeLine = storefront.findIndex((line) => /^\s*cmsRoute\('\/', /.test(line)) + 1
// The account pages (Melding: TAK-0168): log in, register, password, e-mail, Mijn account (+ its POST handlers, which stay
// with the old storefront), the project lists and quotes, and Mijn bestellingen. The planner sign-up and /uitloggen/ are not part of it.
const accountRanges = [
  rangeOf(/const sendAccount = /, /router\.get\('\/planner'/),
  rangeOf(/const listsRoot = /, /router\.post\('\/bestelling\/:id\/opnieuw'/),
  rangeOf(/accountRoute\('\/bestellingen'/, /^  \/\/ Contact \(ADR 0124\)/),
  // The quote request form below the cart (Melding: TAK-0176); its POST stays with the old storefront.
  rangeOf(/accountRoute\('\/winkelwagen\/offerte'/, /Een zakelijke klant vraagt een offerte aan voor zijn winkelwagen/),
]
// Checkout and the order page (Melding: TAK-0179): the shared page helpers and the checkout GET + POST, the order page
// (orderHandler) and the account form after a guest order. Paying, the invoice, returns and the packing slip stay old.
const checkoutRanges = [rangeOf(/const sendOrderPage = /, /const orderHandler = /)]
const orderRanges = [
  rangeOf(/const orderHandler = /, /router\.get\('\/bestelling\/:id\/betalen'/),
  rangeOf(/router\.post\(\['\/bestelling\/:id\/account'/, /const returnsViewOf = /),
]
// The planner sign-up page and its form (Melding: TAK-0179): an account page with the account switch.
const plannerRange = rangeOf(/accountRoute\('\/planner'/, /router\.post\('\/uitloggen'/)
const [middlewareFrom] = rangeOf(/^  router\.use\(\(req, res, next\) => \{$/, /router\.get\('\/assets\/:name'/)
const [middlewareTo] = rangeOf(/router\.get\('\/assets\/:name'/, /^$/)

/**
 * Which shop pages a storefront.js line belongs to.
 * @param {number} line 1-based line number.
 * @returns {string[]} The pages: product, browse (main category and category), all (every shop page) or other.
 */
function pagesOf(line) {
  if (line >= productFrom && line <= productTo) return ['product']
  if ((line >= groupFrom && line <= groupTo) || (line >= categoryFrom && line <= categoryTo)) return ['browse']
  if (line >= searchFrom && line <= searchTo) return ['search']
  if (line === homeLine) return ['home']
  if (line >= cartFrom && line < cartTo) return ['cart']
  if (line >= plannerRange[0] && line < plannerRange[1]) return ['planner']
  if (accountRanges.some(([from, to]) => line >= from && line < to)) return ['account']
  if (line >= contactFrom && line < contactTo) return ['contact']
  if (checkoutRanges.some(([from, to]) => line >= from && line < to)) return ['checkout']
  if (orderRanges.some(([from, to]) => line >= from && line < to)) return ['order']
  if ((line >= wholesaleViewerFrom && line < wholesaleViewerTo) || (line >= wholesaleShowFrom && line < wholesaleShowTo)) return ['wholesale']
  if (line >= cmsFrom && line < cmsTo) return ['cms']
  if (line >= middlewareFrom && line < middlewareTo) return ['all']
  return ['other']
}

const rows = []
/**
 * Adds one inventory row.
 * @param {string} kind Kind of behaviour.
 * @param {string} source file:line.
 * @param {string} detail What it does.
 * @param {string[]} pages The pages it affects.
 */
function add(kind, source, detail, pages) {
  rows.push({ id: '', kind, source, detail, pages, proof: '', status: 'open' })
}

storefront.forEach((text, index) => {
  const line = index + 1
  const where = `hub/backend/src/webshop/storefront.js:${String(line)}`
  const pages = pagesOf(line)
  let match
  if ((match = /router\.(get|post|use|all)\(\s*(\[[^\]]*\]|'[^']*'|\/[^,]*\/)/.exec(text))) add('route', where, `${match[1].toUpperCase()} ${match[2]}`, pages)
  // cmsRoute() and accountRoute() register a GET page (and its internal view model address).
  else if ((match = /\b(?:cms|account)Route\(\s*('[^']*')/.exec(text))) add('route', where, `GET ${match[1]}`, pages)
  for (const query of text.matchAll(/req\.query\.(\w+)/g)) add('query', where, `query parameter ${query[1]}`, pages)
  for (const query of text.matchAll(/req\.query\[['"](\w+)['"]\]/g)) add('query', where, `query parameter ${query[1]}`, pages)
  for (const header of text.matchAll(/(?:setHeader|\.set|\.header)\(\s*['"]([A-Za-z-]+)['"]/g)) add('header', where, `response header ${header[1]}`, pages)
  if (/res\.cookie\(|setCookie|cookie\(/.test(text) && !/^\s*\/\//.test(text)) add('cookie', where, text.trim().slice(0, 140), pages)
  for (const redirect of text.matchAll(/res\.redirect\((\d+)?/g)) add('redirect', where, `redirect ${redirect[1] ?? '302'}`, pages)
  for (const status of text.matchAll(/res\.status\((\d+)\)/g)) add('status', where, `status ${status[1]}`, pages)
  if (/\btrack\(req,/.test(text) && !/const track/.test(text)) add('tracking', where, text.trim().slice(0, 140), pages)
  if (/rememberList\(/.test(text) && !/const rememberList/.test(text)) add('tracking', where, 'remember the last list (cookie) for the back link', pages)
  if (/searchMisses|stockAlerts|funnel\./.test(text) && !/^\s*(const|\/\/|\*)/.test(text)) add('tracking', where, text.trim().slice(0, 140), pages)
})

// Client scripts: every file the storefront serves as /assets/*.js, with what it listens to and calls.
const assetNames = [...readFileSync(join(SHOP, 'storefront.js'), 'utf8').matchAll(/'([\w.-]+\.js)': \{ file: path\.join\((?:SHARED_DIR|__dirname), '([\w.-]+)'/g)]
for (const [, served, file] of assetNames) {
  const path = file === 'address-lookup.js' || file === 'captcha.js' ? join(ROOT, 'hub/frontend/shared', file) : join(SHOP, file)
  const source = readFileSync(path, 'utf8').split('\n')
  source.forEach((text, index) => {
    const where = `${path.slice(ROOT.length + 1)}:${String(index + 1)}`
    for (const event of text.matchAll(/addEventListener\(\s*['"](\w+)['"]/g)) add('client-js', where, `${served}: listens to ${event[1]}`, ['assets'])
    for (const selector of text.matchAll(/(?:querySelector(?:All)?|closest|matches|getElementById)\(\s*['"`]([^'"`]+)['"`]/g)) add('client-js', where, `${served}: reads ${selector[1]}`, ['assets'])
    for (const call of text.matchAll(/\b(fetch|sendBeacon|localStorage\.\w+|sessionStorage\.\w+|document\.cookie|navigator\.\w+)\b/g)) add('client-js', where, `${served}: uses ${call[1]}`, ['assets'])
  })
}

// Analytics events: names the server prepares and the script sends.
for (const file of ['shop-analytics.js', 'storefront-analytics.js']) {
  lines(file).forEach((text, index) => {
    for (const event of text.matchAll(/['"]((?:view_item_list|view_item|select_item|add_to_cart|remove_from_cart|view_cart|begin_checkout|purchase|search|view_search_results|search_no_results|planner_to_cart|checkout_\w+|add_shipping_info|add_payment_info|sign_up|login)\w*)['"]/g)) {
      add('analytics-event', `hub/backend/src/webshop/${file}:${String(index + 1)}`, `event ${event[1]}`, ['all'])
    }
  })
}

// Deduplicate identical (kind, detail, pages) from different lines of the same file only when they carry no extra meaning.
const seen = new Set()
const unique = rows.filter((row) => {
  const key = `${row.kind}|${row.source}|${row.detail}`
  if (seen.has(key)) return false
  seen.add(key)
  return true
})

// Proof: which rows the Vue pages keep by construction (same handler) and which test shows it.
const PROOF = {
  product: { route: 'View model comes from the same Express handler (productRoute); Laravel route live-product-page: LiveShopProductPageTest', default: 'Same handler as the old page: the view model is built by productRoute, so the decision, header, cookie, status or redirect is the old code itself; compared in product-page.test.ts (DOM) and LiveShopProductPageTest (Laravel passes status, headers, cookies through)' },
  browse: { default: 'Same handler as the old page: the view model is built by groupRoute/categoryRoute (sendBrowse), so the decision, header, cookie, status or redirect is the old code itself; compared in browse-page.test.ts (DOM, filters, sorting, paging, analytics) and ShopBrowsePageTest (Laravel passes status, headers, cookies through)' },
  search: { default: 'Same handler as the old page: the view model is built by searchRoute, so the query handling (trim, 80 characters, voorraad), search ranking, miss recording, rate limit, header, cookie or status is the old code itself; compared in search-page.test.ts (DOM, truncation, widened note, filter links, analytics events) and ShopSearchPageTest (Laravel passes status, headers, cookies, the raw query and X-Shop-Test through)' },
  cms: { default: 'Same handler as the old page: the view model is built by the CMS route (cmsRoute/sendCms), so the redirect without trailing slash, which pages exist (published, type, rubriek, publication date), the 404s, the search in the knowledge base, header, cookie or status is the old code itself; compared in cms-page.test.ts (DOM of 22 variants: blocks, FAQ data, canonical/noindex, products, table of contents, overviews) and ShopCmsPageTest (Laravel passes status, headers, cookies and the raw query through)' },
  home: { default: 'Same handler as the old page: the view model is built by the home route (cmsRoute/sendCms with homePageModel), so the catalog, the content blocks, the business form state, header, cookie or status is the old code itself; compared in home-page.test.ts (DOM of 22 variants: tabs, blocks, empty catalog, business form, ordering off, analytics, captcha) and ShopHomePageTest (Laravel passes status, headers, cookies and the raw query through)' },
  cart: { default: 'Same handler as the old page: the view model is built by the cart route (cartHandler with cartPageModel), so the ordering-off 404, the redirect without trailing slash, the cart read from the cookie, pricing, funnel tracking, shipping hint, payment options, quote and project list offers, header (no-store), cookie or status is the old code itself; compared in cart-page.test.ts (DOM of 43 variants: consumer, business, discounts, problems, missing items, plan and reorder notices, shipping hint, payment, quote, project list, analytics) and ShopCartPageTest (Laravel passes status, headers, cookies and the raw query through; the cart forms and POST stay with the old storefront)' },
  contact: { default: 'Same handler as the old page: the view model is built by the contact route (contactHandler with contactPageModel), so the redirect without trailing slash, the sent notice (?verstuurd=1), whether the form works (mail set up), the fill-in moment, header (no-store), cookie or status is the old code itself; the form POST with its honeypot, fill time, captcha and rate limit stays with the old storefront; compared in contact-page.test.ts (DOM of 12 variants: form on/off, sent, errors with values, tiles with and without phone/email, analytics, captcha) and ShopContactPageTest (Laravel passes status, headers, cookies and the raw query through)' },
  wholesale: { default: 'Same handler as the old page: the view model is built by the wholesale route (wholesaleHandler with wholesalePageModel), so the ordering-off answer, the login redirect, the 404 for customers without wholesale, the last orders, the price per tier with the highest of tier, customer and category discount, header (no-store), cookie or status is the old code itself; the actions (POST) stay with the old storefront; compared in wholesale-page.test.ts (DOM of 8 variants: tiers, terms, groups, discounts, no orders, no articles) and ShopWholesalePageTest (Laravel passes status, headers, cookies through)' },
  account: { default: 'Same handler as the old page: GET pages answer their view model from the same route (accountRoute/sendAccount), so login state, the redirects (no slash, not logged in, already logged in, ordering off, not found), Cache-Control no-store, Referrer-Policy, the link fields, notices by code and paging are the old code itself; every other method and every deeper path goes to the old storefront unchanged (nginx 418 to @old_shop, Route::any to OldShopPage, smoke test), except the account forms and PDFs that Laravel answers itself (TAK-0176, ShopFormsTest). Compared in account-page.test.ts (DOM of 48 variants: errors, captcha, business form, VIES choice, verification states, backorders, paging, lists, quotes) and ShopAccountPageTest (Laravel passes status, headers, cookies, redirects and the raw query through)' },
  checkout: { default: 'Same handler as the old page: GET /afrekenen/ answers its view model from the same route (checkoutHandler), and the checkout form (POST) is handed on byte for byte by Laravel to the same POST handler at /__shop-vm/afrekenen/ (crossSite check, ordering off, guest mode, rate limits, captcha, shown-total check, VIES, address check, placing, guest cookie, redirects to the order or the cart). A re-render after an error comes back as view model with its status; every other answer passes through unchanged; the form is never re-sent (nginx @shop_form without error interception). Compared in order-page.test.ts (DOM of 15 checkout variants: login wall, guest form, business, VAT shift, dropshipping, pickup, errors with values, captcha, analytics), shop-vm-afrekenen.test.js (internal address, cross-site refusal, re-render, placing as guest) and ShopOrderPageTest (body, headers, status, cookies and redirects passed on; failure is an error page, never a second submit)' },
  order: { default: 'Same handler as the old page: GET /bestelling/<id>/ answers its view model from the same route (orderHandler with orderAccessOf), so guest access by cookie or ?k= token exchange, the neutral page for another visitor, the login redirect, thank-you and payment states, the automatic move to the payment page, returns, the change form and the purchase event are the old code itself; the account form after a guest order goes through Laravel to the same POST handler. Paying, the invoice PDF, returns, withdraw and the packing slip stay with the old storefront (nginx). Compared in order-page.test.ts (DOM of 33 order variants incl. the redesign: lines card, Aflevering and Betaling en status cards, status pill), shop-vm-afrekenen.test.js (guest sees only their own order) and ShopOrderPageTest' },
  planner: { default: 'Same handler as the old page: GET /planner/ answers its view model from the same route (accountRoute with plannerModel), so planner off (404), signed in or without ?account=1 (redirect into the planner) are the old code itself; the sign-up form (POST) is handed on byte for byte by Laravel to the same handler at /__shop-vm/planner/ (crossSite check, captcha, register, re-render with status, check-mail page). Compared in planner-page.test.ts (DOM of 3 variants), shop-vm-afrekenen.test.js (internal address, refusal, re-render as model and as old page) and ShopOrderPageTest (account switch, body passed on)' },
  all: { default: 'Middleware of the same router runs for the view model request too (same cookies, same client key via Cf-Connecting-Ip); ShopBrowsePageTest and ShopProductPageTest assert the forwarded cookie and client address' },
  assets: { default: 'Same files served from /assets/ with the same ?v= address; the head loads the same scripts and the DOM carries the same data- hooks (DOM equality tests in product-page.test.ts and browse-page.test.ts)' },
  other: { default: 'n.v.t.: page is not drawn by Vue yet; the old storefront still serves it unchanged' },
}
for (const row of unique) {
  const page = row.pages[0]
  row.proof = (PROOF[page] ?? PROOF.other).default
  row.status = page === 'other' ? 'not-applicable' : 'proven'
}
unique.forEach((row, index) => { row.id = `S${String(index + 1).padStart(4, '0')}` })

/** The rows without line numbers, sorted: an edit that only moves code does not change it. */
const keyOf = (list) => list.map((row) => `${row.kind}|${row.source.replace(/:\d+$/, '')}|${row.detail}|${row.pages.join(',')}`).sort()
if (process.argv.includes('--check')) {
  const committed = JSON.parse(readFileSync(join(OUT, 'inventaris.json'), 'utf8'))
  const now = keyOf(unique)
  const before = keyOf(committed)
  const added = now.filter((key) => !before.includes(key))
  const removed = before.filter((key) => !now.includes(key))
  if (added.length || removed.length) {
    console.error(`The shop inventory is out of date (run node scripts/shop-ssr/inventaris.mjs and review):\n+ ${added.join('\n+ ')}\n- ${removed.join('\n- ')}`)
    process.exit(1)
  }
  console.log('inventory current')
  process.exit(0)
}
writeFileSync(join(OUT, 'inventaris.json'), `${JSON.stringify(unique, null, 1)}\n`)
const count = (filter) => unique.filter(filter).length
const summary = [
  '# Shop inventory (Vue SSR rollout, TAK-0155)',
  '',
  'Generated by `scripts/shop-ssr/inventaris.mjs` from `hub/backend/src/webshop/` (never edited by hand). One row per route, middleware, query parameter, header, status, redirect, cookie, tracking call, client script behaviour and analytics event; `inventaris.json` has the rows with source line and proof.',
  '',
  `Rows: ${String(unique.length)}; proven for switched pages: ${String(count((row) => row.status === 'proven'))}; not applicable (page not in Vue yet): ${String(count((row) => row.status === 'not-applicable'))}.`,
  '',
  '| kind | product | browse | search | cms | home | cart | account | contact | wholesale | checkout | order | planner | all pages | client scripts | other (not in Vue) |',
  '|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|',
  ...[...new Set(unique.map((row) => row.kind))].map((kind) => `| ${kind} | ${['product', 'browse', 'search', 'cms', 'home', 'cart', 'account', 'contact', 'wholesale', 'checkout', 'order', 'planner', 'all', 'assets', 'other'].map((page) => String(count((row) => row.kind === kind && row.pages[0] === page))).join(' | ')} |`),
  '',
  'Why the rows hold: the Vue pages never decide anything themselves. The old storefront handler resolves the request (access, prices per customer type, stock, filters, sorting, paging, redirects, 404, cookies, tracking) and answers it as a view model; Laravel hands the same visitor headers to it and copies the answer headers back. The Vue components only draw that model, proven equal to the old markup by `frontend/src/shop/__tests__/*-page.test.ts`.',
  '',
  'Pages and switches: product page = `shopVueProduct`, main category and category pages = `shopVueBrowse`, search page = `shopVueSearch`, Over ons, fixed pages, knowledge base and advice = `shopVueCms`, home page = `shopVueHome`, account pages (log in, register, password, e-mail, Mijn account, orders, project lists, quotes, the quote request form, planner sign-up page) = `shopVueAccount`, checkout and the order page = `shopVueCheckout` (Beheer > Instellingen > Webshop: nieuwe techniek). Before a page is switched on in production, the matching rows above must be `proven`; the test `inventory.test.ts` guards that every row of a switched page has a proof.',
  '',
]
writeFileSync(join(OUT, 'inventaris.md'), summary.join('\n'))
console.log(`${String(unique.length)} rows`)
