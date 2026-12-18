// Inputs for the checkout and order page comparison (Melding: TAK-0179): the same shapes the old storefront hands to
// checkoutPage(), checkoutLoginPage(), orderPage() and returnsBlock(), plus the content from Beheer and the visitor's flags.
import { CONSUMER } from './product-fixtures'

/** The menu groups of every scenario. */
export const GROUPS = [
  { slug: 'beregening', name: 'Beregening', count: 44, intro: '', categories: [{ slug: 'druppelslangen', name: 'Druppelslangen', hidden: false, children: [] }] },
]

/** A fixed order key, so the old and the new page draw the same hidden field. */
export const CHECKOUT_FORM_ID = '0f0e0d0c-0b0a-4098-8765-43210fedcba9'

/** One checkout comparison. */
export interface CheckoutScenario {
  kind: 'checkout' | 'login'
  input: Record<string, unknown>
  shop: Record<string, unknown>
}

/** One order page comparison. */
export interface OrderScenario {
  kind: 'order' | 'no-access' | 'invalid'
  order: Record<string, unknown>
  options: Record<string, unknown>
  returns: Record<string, unknown> | null
  shop: Record<string, unknown>
}

/**
 * A priced line.
 * @param code The code.
 * @param name The name.
 * @param qty The quantity.
 * @param unitIncl The unit price incl. VAT.
 * @returns The line.
 */
function line(code: string, name: string, qty: number, unitIncl: number): Record<string, unknown> {
  const unitExcl = Math.round((unitIncl / 1.21) * 100) / 100
  return { code, name, qty, unitIncl, unitExcl, lineTotal: Math.round(unitIncl * qty * 100) / 100, lineExcl: Math.round(unitExcl * qty * 100) / 100 }
}

const LINES = [line('DS.16', 'Druppelslang 16 mm', 2, 12.5), line('PE.20', 'PE-buis "20" <mm>', 1, 1.1)]
const CART = { lines: LINES, totals: { total: 26.1, byRate: [{ rate: 21, excl: 21.57, vat: 4.53 }] }, pricesExcl: false, ok: true }
const BUSINESS_CART = { ...CART, pricesExcl: true }
const DPD = { method: 'dpd', label: 'Bezorgen met DPD', available: true, price: 6.95, free: false, leadText: '1-2 dagen', lead: { min: 1, max: 2 }, note: 'Bezorging op werkdagen.', reason: '' }
const PALLET = { method: 'pallet', label: 'Pallet', available: false, price: 0, free: false, leadText: '', lead: null, note: '', reason: 'Te licht voor een pallet.' }
const PICKUP = { method: 'ophalen', label: 'Afhalen in Nunspeet', available: true, price: 0, free: true, leadText: 'direct', lead: { min: 0, max: 0 }, note: '', reason: '' }
const FREE_DPD = { ...DPD, free: true, price: 0 }

/**
 * Totals for one shipping method.
 * @param shipping The price incl. VAT.
 * @param extra Other fields.
 * @returns The summary.
 */
function summary(shipping: number, extra: Record<string, unknown> = {}): Record<string, unknown> {
  return { lines: LINES, shipping: { price: shipping, priceExcl: Math.round((shipping / 1.21) * 100) / 100 }, totals: { total: Math.round((26.1 + shipping) * 100) / 100 }, shifted: false, otherNumber: false, ...extra }
}

const ONE_COUNTRY = [{ code: 'NL', name: 'Nederland' }]
const COUNTRIES = [{ code: 'NL', name: 'Nederland' }, { code: 'BE', name: 'België' }]
const VIEWER = { displayName: 'Jan "Tuin" <Jansen>', email: 'jan@example.nl', customerGroup: '' }
const BUSINESS_VIEWER = { displayName: 'Piet', email: 'piet@bedrijf.nl', customerGroup: 'zakelijk', profile: { companyName: 'Groen BV', vatNumber: 'NL123456789B01' } }
const GUEST = { displayName: '', email: '', customerGroup: '' }

/**
 * All checkout scenarios.
 * @returns The scenarios by name.
 */
export function checkoutScenarios(): Record<string, CheckoutScenario> {
  const base = { cart: CART, quote: { countries: ONE_COUNTRY, options: [DPD, PALLET, PICKUP] }, country: 'NL', method: 'dpd', summary: summary(6.95), summaries: { dpd: summary(6.95), ophalen: summary(0) }, values: { orderKey: CHECKOUT_FORM_ID }, viewer: VIEWER, paymentOptions: ['rekening'] }
  const full = { ...CONSUMER, indexing: true, baseUrl: 'https://shop.example/', analytics: 'G-ABCDEF12', clarity: 'abc123def', captcha: 'site-key' }
  const check = (input: Record<string, unknown>, shop: Record<string, unknown> = CONSUMER): CheckoutScenario => ({ kind: 'checkout', input: { ...base, ...input }, shop })
  return {
    'logged-in consumer': check({}),
    'analytics, clarity and captcha': check({}, full),
    'guest checkout': check({ viewer: GUEST, guest: true, paymentOptions: ['online'] }, full),
    'business customer, two countries': check({ viewer: BUSINESS_VIEWER, cart: BUSINESS_CART, quote: { countries: COUNTRIES, options: [DPD, PALLET, PICKUP] }, paymentOptions: ['rekening', 'online'] }, { ...CONSUMER, business: true, exclVat: true }),
    'business, VAT shifted': check({ viewer: BUSINESS_VIEWER, cart: BUSINESS_CART, country: 'BE', quote: { countries: COUNTRIES, options: [DPD] }, summary: summary(6.95, { shifted: true }), summaries: { dpd: summary(6.95, { shifted: true }) } }, { ...CONSUMER, business: true }),
    'business, other VAT number': check({ viewer: BUSINESS_VIEWER, cart: BUSINESS_CART, summary: summary(6.95, { otherNumber: true }), summaries: { dpd: summary(6.95, { otherNumber: true }) } }),
    'pickup chosen, free delivery': check({ method: 'ophalen', quote: { countries: ONE_COUNTRY, options: [FREE_DPD, PICKUP] }, summary: summary(0), summaries: { dpd: summary(0), ophalen: summary(0) } }),
    'no method available': check({ method: '', quote: { countries: ONE_COUNTRY, options: [PALLET] }, summary: null, summaries: {} }),
    'no options at all': check({ method: '', quote: { countries: ONE_COUNTRY, options: [] }, summary: null, summaries: {} }),
    'error after a POST with every value': check({ error: 'Het totaal is bijgewerkt voor je invoer. Controleer het bedrag en plaats je bestelling opnieuw.', viewer: BUSINESS_VIEWER, cart: BUSINESS_CART, paymentOptions: ['rekening', 'online'], values: { orderKey: CHECKOUT_FORM_ID, name: 'Piet <b>', company: 'Groen & Zn', vatNumber: 'BE0123456789', phone: '0612345678', postcode: '8071 AA', street: 'Straat 1', city: 'Nunspeet', addressManual: 'ja', deliveryForm: '1', deliveryPostcode: '1000', deliveryStreet: 'Rue 2', deliveryCity: 'Brussel', deliveryAddressManual: 'ja', billingCountry: 'BE', note: 'Bel even aan </textarea>', dropshipping: 'ja', dropshipProofEmail: 'klant@example.nl', paymentMethod: 'online', terms: 'ja' } }, full),
    'error, invalid order key': check({ error: 'Kies een verzendmethode.', values: { orderKey: 'not-a-uuid' } }),
    'consumer with VAT number filled in': check({ values: { orderKey: CHECKOUT_FORM_ID, vatNumber: 'NL999' } }),
    'payment online and on account, none chosen': check({ paymentOptions: ['online', 'rekening'] }),
    'login wall with guest': { kind: 'login', input: { cart: CART, guestAllowed: true }, shop: full },
    'login wall without guest': { kind: 'login', input: { cart: BUSINESS_CART, guestAllowed: false }, shop: CONSUMER },
  }
}

const ORDER = {
  id: '6a3e9d1c-1f2b-4c3d-8e4f-5a6b7c8d9e0f', number: 'WEB2026-0042', status: 'nieuw', statusLabel: 'Nieuw', customerGroup: '', email: 'jan@example.nl', createdAt: '2026-12-17T10:15:00Z',
  lines: LINES, totals: { total: 33.05, byRate: [{ rate: 21, excl: 27.31, vat: 5.74 }] },
  shipping: { method: 'dpd', label: 'Bezorgen met DPD', price: 6.95, priceExcl: 5.74, free: false, eta: { min: 1, max: 2, text: '1-2 dagen' } },
  customer: { name: 'Jan <Jansen>', company: '' }, address: { street: 'Straat 1', postcode: '8071 AA', city: 'Nunspeet' }, deliverySame: true,
  payment: 'rekening', pay: null, history: [{ status: 'nieuw', at: '2026-12-17T10:15:00Z' }], vat: null, dropshipping: null, packingSlip: null, fulfilment: null, guest: null, userId: 'u-1',
}
const PAID = { status: 'betaald', method: 'ideal', paidAt: '2026-12-17T10:20:00Z', id: 'tr_1' }

/**
 * All order page scenarios.
 * @returns The scenarios by name.
 */
export function orderScenarios(): Record<string, OrderScenario> {
  const full = { ...CONSUMER, indexing: true, baseUrl: 'https://shop.example/', analytics: 'G-ABCDEF12', clarity: 'abc123def', captcha: 'site-key' }
  const of = (order: Record<string, unknown>, options: Record<string, unknown> = {}, returns: Record<string, unknown> | null = null, shop: Record<string, unknown> = CONSUMER): OrderScenario => ({ kind: 'order', order: { ...ORDER, ...order }, options, returns, shop })
  const shipped = { status: 'verzonden', statusLabel: 'Verzonden', shipping: { ...ORDER.shipping, tracking: { url: 'https://tracking.dpd.de/x?y=1&z=2', code: '0123456789' } }, history: [{ status: 'nieuw', at: '2026-12-17T10:15:00Z' }, { status: 'verzonden', at: '2026-12-18T09:00:00Z' }] }
  const returnItems = [
    { id: 'r1', number: 'RET-1', status: 'aangevraagd', statusLabel: 'Aangevraagd', createdAt: '2026-12-19T10:00:00Z', lines: [{ code: 'DS.16', name: 'Druppelslang 16 mm', qty: 1 }], decisionNote: '', credit: null },
    { id: 'r2', number: 'RET-2', status: 'deels_goedgekeurd', statusLabel: 'Deels goedgekeurd', createdAt: '2026-12-20T10:00:00Z', lines: [{ code: 'DS.16', name: 'Druppelslang 16 mm', qty: 1 }], declined: [{ code: 'PE.20', name: 'PE-buis', qty: 1 }], requested: [{ code: 'DS.16', qty: 2 }], decisionNote: 'Een is beschadigd <door gebruik>.', credit: { number: 'CR-9' } },
    { id: 'r3', number: 'RET-3', status: 'afgewezen', statusLabel: 'Afgewezen', createdAt: '2026-12-21T10:00:00Z', lines: [{ code: 'PE.20', name: 'PE-buis', qty: 1 }], decisionNote: '', credit: null },
  ]
  const eligible = { shipped: true, open: true, until: '2027-01-01T12:00:00Z', lines: [{ code: 'DS.16', name: 'Druppelslang 16 mm', qty: 2 }, { code: 'PE.20', name: 'PE-buis', qty: 1 }] }
  return {
    'thanks, on account': of({}, { thanks: true }, null, full),
    'thanks, online paid, guest': of({ payment: 'online', pay: PAID, guest: { hash: 'x' }, userId: null }, { thanks: true, guest: true, accountOffer: {} }, null, full),
    'thanks, online waiting with auto pay': of({ payment: 'online', pay: { status: 'open', id: 'tr_2' } }, { thanks: true, autoPay: true }, null, full),
    'online failed with pay error': of({ payment: 'online', pay: { status: 'mislukt', id: 'tr_3' } }, { payError: 'De betaalpagina is nu niet bereikbaar. Probeer het zo opnieuw met de knop hieronder.', autoPay: true }),
    'online cancelled': of({ payment: 'online', pay: { status: 'verlopen' }, status: 'geannuleerd', statusLabel: 'Geannuleerd' }),
    'online closed after shipping': of({ ...shipped, payment: 'online', pay: { status: 'open' } }),
    'detail shipped with tracking and invoice': of(shipped, { invoice: { number: 'F2026-0101', status: 'definitief' } }),
    'business, VAT shifted, other billing address': of({ customerGroup: 'zakelijk', customer: { name: 'Piet', company: 'Groen BV' }, vat: { shifted: true, number: 'BE0123456789' }, deliverySame: false, billingAddress: { street: 'Kerkstraat 9', postcode: '1000', city: 'Brussel' }, totals: { total: 27.31, byRate: [{ rate: 0, excl: 27.31, vat: 0 }] } }),
    'business with VAT number, several rates': of({ customerGroup: 'zakelijk', vat: { shifted: false, number: 'NL123456789B01' }, totals: { total: 40, byRate: [{ rate: 21, excl: 27.31, vat: 5.74 }, { rate: 9, excl: 6.38, vat: 0.57 }, { rate: 0, excl: 0, vat: 0 }] } }),
    'pickup, no shipping line': of({ shipping: { method: 'ophalen', label: 'Afhalen in Nunspeet', price: 0, free: true } }),
    'old order without shipping or history': of({ shipping: null, history: [] }),
    'eta on request': of({ shipping: { ...ORDER.shipping, eta: { min: null, max: null } } }),
    'dropship waiting for slip right after ordering': of({ dropshipping: { proofEmail: 'klant@example.nl', slip: null } }, { thanks: true }),
    'dropship with slip of one page': of({ dropshipping: { proofEmail: 'klant@example.nl', slip: { name: 'pakbon <1>.pdf', pages: 1 } } }),
    'dropship closed with slip of three pages': of({ ...shipped, dropshipping: { proofEmail: 'klant@example.nl', slip: { name: 'pakbon.pdf', pages: 3 } } }),
    'dropship closed without slip': of({ ...shipped, dropshipping: { proofEmail: 'klant@example.nl', slip: null } }),
    'fulfilment with backorder and shipments': of({ fulfilment: { hasBackorder: true, lines: [{ name: 'Druppelslang 16 mm', code: 'DS.16', ordered: 2, delivered: 1, backorder: 1, status: 'open', expectedOn: '2027-01-10' }, { name: 'PE-buis', code: 'PE.20', ordered: 1, delivered: 0, backorder: 1, status: 'open', expectedOn: null }, { name: 'Kraan', code: 'K.1', ordered: 1, delivered: 1, backorder: 0, status: 'geleverd' }, { name: 'Klem', code: 'KL.1', ordered: 1, delivered: 0, backorder: 0, status: 'open' }], shipments: [{ number: 'Z-1', shippedAt: '2026-12-18T09:00:00Z', trackingCode: 'ABC' }, { number: 'Z-2' }] } }),
    'fulfilment without anything': of({ fulfilment: { hasBackorder: false, lines: [], shipments: [] } }),
    'edit allowed, full': of({ edit: { allowed: true, paid: false, full: true }, lines: LINES.map((entry, index) => ({ ...entry, lineId: `l${String(index)}` })) }, { editNotice: 'ok' }),
    'edit paid, error notice': of({ edit: { allowed: true, paid: true, full: true }, lines: LINES.map((entry, index) => ({ ...entry, lineId: index === 0 ? 'l0' : null })) }, { editNotice: 'lines_locked' }),
    'edit picking started': of({ edit: { allowed: true, paid: false, full: false }, lines: LINES.map((entry, index) => ({ ...entry, lineId: `l${String(index)}` })) }, { editNotice: 'onbekend' }),
    'edit not allowed': of({ edit: { allowed: false } }, { editNotice: 'order_not_open' }),
    'edit on a shipped order shows nothing': of({ ...shipped, edit: { allowed: true, paid: false, full: true } }),
    'returns with history and form': of(shipped, {}, { items: returnItems, eligibility: eligible }),
    'returns form after an error': of(shipped, {}, { items: [], eligibility: eligible, values: { 'qty:DS.16': '1', reason: 'defect', note: 'Lekt </textarea>' }, error: 'Kies minstens één artikel.' }),
    'returns closed with error': of(shipped, {}, { items: returnItems.slice(0, 1), eligibility: { shipped: true, open: false, until: null, lines: [] }, error: 'De termijn is verstreken.' }),
    'returns nothing left': of(shipped, {}, { items: [], eligibility: { shipped: true, open: true, until: null, lines: [] } }),
    'returns not shipped shows nothing': of({}, {}, { items: [], eligibility: { shipped: false, open: true, until: null, lines: [] } }),
    'guest with account offer error': of({ payment: 'online', pay: PAID, userId: null }, { guest: true, accountOffer: { error: 'Kies een wachtwoord van minimaal 12 tekens.' } }, null, full),
    'account just created': of({ payment: 'online', pay: PAID }, { accountCreated: true }),
    'no lines (no reorder)': of({ lines: [] }),
    'guest without access': { kind: 'no-access', order: ORDER, options: {}, returns: null, shop: CONSUMER },
    'guest link invalid': { kind: 'invalid', order: ORDER, options: {}, returns: null, shop: full },
  }
}
