// Inputs for the cart page comparison (Melding: TAK-0164): the same shape the old storefront hands to cartPage()
// (priced cart, notice, plan result, the extras of the route) plus the content from Beheer and the visitor's flags.
import { CONSUMER } from './product-fixtures'

/** One comparison. */
export interface CartScenario {
  cart: Record<string, unknown>
  notice: string
  fromPlan: Record<string, unknown> | null
  extras: Record<string, unknown>
  continuePath: string
  content: { site: Record<string, unknown>; pages: Record<string, unknown>[] }
  shop: Record<string, unknown>
  plannerOn: boolean
}

const GROUPS = [
  { slug: 'beregening', name: 'Beregening', count: 44, intro: '', categories: [{ slug: 'druppelslangen', name: 'Druppelslangen', hidden: false, children: [] }] },
  { slug: 'pomp-techniek', name: 'Pomp techniek', count: 3, intro: '', categories: [] },
]

/**
 * A priced cart line.
 * @param code The article code.
 * @param name The name.
 * @param qty The quantity.
 * @param unitIncl The unit price incl. VAT.
 * @param extra Other fields.
 * @returns The line.
 */
function line(code: string, name: string, qty: number, unitIncl: number, extra: Record<string, unknown> = {}): Record<string, unknown> {
  const unitExcl = Math.round((unitIncl / 1.21) * 100) / 100
  return { code, name, qty, unitIncl, unitExcl, lineTotal: Math.round(unitIncl * qty * 100) / 100, lineExcl: Math.round(unitExcl * qty * 100) / 100, enough: true, available: 40, packProblem: '', discountPct: 0, discountSource: '', ...extra }
}

/**
 * A priced cart from lines.
 * @param lines The lines.
 * @param extra Other fields.
 * @returns The cart.
 */
function cartOf(lines: Record<string, unknown>[], extra: Record<string, unknown> = {}): Record<string, unknown> {
  const total = Math.round(lines.reduce((sum, entry) => sum + (entry.lineTotal as number), 0) * 100) / 100
  const excl = Math.round((total / 1.21) * 100) / 100
  return { lines, missing: [], totals: { total, byRate: [{ rate: 21, excl, vat: Math.round((total - excl) * 100) / 100 }] }, ok: true, pricesExcl: false, ...extra }
}

const SHIPPING = { label: 'DPD', price: 6.95, free: false, freeFrom: 100, remaining: 35.5, leadText: 'levertijd ca. 1-2 dagen', excl: false, countryName: 'Nederland' }

/**
 * All comparisons.
 * @param helpers The default site content of the old storefront.
 * @returns The scenarios by name.
 */
export function cartScenarios(helpers: { site: Record<string, unknown> }): Record<string, CartScenario> {
  const site = { ...helpers.site, contact: { phone: '0341 25 22 11', kvk: '12345678', address: 'Straat 1, 8070 AA Nunspeet', email: 'info@example.nl' } }
  const normal = cartOf([line('DS.16', 'Druppelslang 16 mm', 2, 12.5), line('PE.20', 'PE-buis "20" <mm>', 1, 1.1)])
  const base: CartScenario = { cart: normal, notice: '', fromPlan: null, extras: { shipping: null, paymentOptions: ['rekening'], continueHref: '../' }, continuePath: '', content: { site, pages: [] }, shop: CONSUMER, plannerOn: true }
  const withExtras = (extras: Record<string, unknown>, more: Partial<CartScenario> = {}): CartScenario => ({ ...base, ...more, extras: { ...base.extras, ...extras } })
  const business = { ...CONSUMER, business: true, exclVat: true, wholesale: true }
  const empty = cartOf([])
  const full = { ...CONSUMER, indexing: true, baseUrl: 'https://shop.example/', analytics: 'G-ABCDEF12', clarity: 'abc123def', captcha: 'site-key', footerMethods: ['ideal'] }
  return {
    'one consumer cart': base,
    'indexing, analytics and captcha (cart stays noindex)': { ...base, shop: full },
    'planner off': { ...base, plannerOn: false },
    'ordering counter in the header': { ...base, shop: { ...CONSUMER, cartCount: 3 } },
    'consumer chose excl. btw': { ...base, shop: { ...CONSUMER, exclVat: true } },
    'business excl. btw with wholesale discount': { ...base, shop: business, cart: cartOf([line('DS.16', 'Druppelslang 16 mm', 10, 12.5, { discountPct: 12, discountSource: 'klant' }), line('PE.20', 'PE-buis', 4, 1.1, { discountPct: 5, discountSource: 'staffel' })], { pricesExcl: true }), extras: { ...base.extras, paymentOptions: ['rekening', 'online'] } },
    'business chose incl. btw': { ...base, shop: { ...business, exclVat: false }, cart: cartOf([line('DS.16', 'Druppelslang 16 mm', 3, 12.5, { discountPct: 8, discountSource: 'categorie' })], { pricesExcl: true }) },
    'discount with an unknown source': { ...base, cart: cartOf([line('DS.16', 'Druppelslang 16 mm', 1, 12.5, { discountPct: 3, discountSource: 'onbekend' })]) },
    'lines with problems': { ...base, cart: cartOf([line('DS.16', 'Druppelslang 16 mm', 5, 12.5, { enough: false, available: 3 }), line('PE.20', 'PE-buis', 2, 1.1, { enough: false, available: 0 }), line('BP.1', 'Bronpomp', 1, 249, { packProblem: 'Alleen per 10 stuks te bestellen.' })], { ok: false }) },
    'several VAT rates': { ...base, cart: cartOf([line('DS.16', 'Druppelslang 16 mm', 2, 12.5)], { totals: { total: 30, byRate: [{ rate: 21, excl: 20.66, vat: 4.34 }, { rate: 9, excl: 4.59, vat: 0.41 }, { rate: 0, excl: 0, vat: 0 }] } }) },
    'business with several VAT rates': { ...base, shop: business, cart: cartOf([line('DS.16', 'Druppelslang 16 mm', 2, 12.5)], { pricesExcl: true, totals: { total: 30, byRate: [{ rate: 21, excl: 20.66, vat: 4.34 }, { rate: 9, excl: 4.59, vat: 0.41 }, { rate: 0, excl: 0, vat: 0 }] } }) },
    'items no longer for sale': { ...base, cart: cartOf([line('DS.16', 'Druppelslang 16 mm', 1, 12.5)], { missing: ['OUD.1', 'OUD.2'] }) },
    'only items no longer for sale': { ...base, cart: cartOf([], { missing: ['OUD.1'], ok: false }) },
    'cart is full notice': { ...base, notice: 'Je winkelwagen is vol: deze wijziging paste er niet meer bij. Plaats eerst deze bestelling en bestel de rest daarna.' },
    'empty cart': { ...base, cart: empty },
    'empty cart with a way back': { ...base, cart: empty, continuePath: 'categorie/druppelslangen/?pagina=2&sorteer=prijs-laag', extras: { ...base.extras, continueHref: '../categorie/druppelslangen/?pagina=2&sorteer=prijs-laag' } },
    'empty cart after the planner': { ...base, cart: empty, fromPlan: { added: 0, notOrderable: ['X.1', 'X.2'], otherUnit: ['ROL.1'] } },
    'material from the planner': { ...base, fromPlan: { added: 5, notOrderable: ['X.1'], otherUnit: ['ROL.1', 'ROL.2'] } },
    'one item from the planner': { ...base, fromPlan: { added: 1, notOrderable: [], otherUnit: [] } },
    'planner result without anything to report': { ...base, fromPlan: { added: 0, notOrderable: [], otherUnit: [] } },
    'reordered': withExtras({ reordered: { added: 3, notOrderable: ['OUD.1'] } }),
    'reordered nothing': withExtras({ reordered: { added: 0, notOrderable: [] } }),
    'shipping hint with progress bar': withExtras({ shipping: SHIPPING }),
    'shipping hint without country, free from set': withExtras({ shipping: { ...SHIPPING, countryName: '' } }),
    'shipping hint free': withExtras({ shipping: { ...SHIPPING, free: true, remaining: 0 } }),
    'shipping hint without threshold': withExtras({ shipping: { ...SHIPPING, freeFrom: 0, remaining: 0 } }),
    'business shipping hint excl. btw': { ...withExtras({ shipping: { ...SHIPPING, excl: true, price: 5.74 } }), shop: business, cart: cartOf([line('DS.16', 'Druppelslang 16 mm', 2, 12.5)], { pricesExcl: true }) },
    'payment online and on account': withExtras({ paymentOptions: ['online', 'rekening'] }),
    'payment online only': withExtras({ paymentOptions: ['online'], shipping: SHIPPING }),
    'no payment option': withExtras({ paymentOptions: [] }),
    'project list save form': withExtras({ projectList: true }),
    'project list notices': withExtras({ projectListNotice: 'limiet' }),
    'project list notice (info)': withExtras({ projectListNotice: 'opgeslagen' }),
    'unknown project list notice': withExtras({ projectListNotice: 'bestaat-niet' }),
    'quote request link': withExtras({ quoteRequest: true, quoteForm: true }),
    'quote request button': withExtras({ quoteRequest: true, quoteForm: false }),
    'quote sent': withExtras({ quoteRequest: true, quoteForm: true, quoteSent: true }),
    'quote error': withExtras({ quoteRequest: true, quoteForm: false, quoteError: 'limiet' }),
    'unknown quote error': withExtras({ quoteError: 'raar' }),
    'everything at once': { ...withExtras({ shipping: SHIPPING, paymentOptions: ['online', 'rekening'], projectList: true, quoteRequest: true, quoteForm: true, quoteSent: true, projectListNotice: 'toegevoegd', reordered: { added: 2, notOrderable: [] } }), notice: 'Vol.', fromPlan: { added: 2, notOrderable: ['X.1'], otherUnit: [] }, cart: cartOf([line('DS.16', 'Druppelslang 16 mm', 2, 12.5)], { missing: ['OUD.1'] }), shop: { ...full, cartCount: 2 }, continuePath: 'zoeken/?q=slang' },
    'fixed page in menu and footer': { ...base, content: { site, pages: [{ slug: 'verzenden', title: 'Verzenden', type: 'informatie', column: 'klantenservice', menu: true, order: 5, blocks: [] }] } },
    'no groups': { ...base },
    'staff': { ...base, shop: { ...CONSUMER, staff: true, canStock: true } },
  }
}

export { GROUPS }
