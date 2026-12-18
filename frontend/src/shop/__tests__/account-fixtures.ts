// Inputs for the account page comparison (Melding: TAK-0168): every state the old account renderers can draw on a GET
// (and the form states they draw after a POST, which the model supports too), with the shop flags of the visitor.
import { CONSUMER } from './product-fixtures'

/** Which old renderer and view model a scenario uses. */
export type AccountKind = 'login' | 'register' | 'forgot' | 'reset' | 'verify' | 'account' | 'orders' | 'projectLists' | 'projectList' | 'shopQuotes' | 'shopQuote' | 'quoteForm'

/** One comparison: the renderer, its state, and the content and shop flags of renderWith(). */
export interface AccountScenario {
  kind: AccountKind
  state: Record<string, unknown>
  shop: Record<string, unknown>
  plannerOn: boolean
}

export const GROUPS = [
  { slug: 'beregening', name: 'Beregening', count: 44, intro: '', categories: [{ slug: 'druppelslangen', name: 'Druppelslangen', hidden: false, children: [{ slug: 'pe', name: 'PE', hidden: false, children: [] }] }] },
  { slug: 'pomp-techniek', name: 'Pomp techniek', count: 0, intro: '', categories: [] },
]

const CUSTOMER = { displayName: 'Jan <de Vries>', username: 'jan', email: 'jan@example.nl', emailVerified: true, isCustomer: true }
const BUSINESS = { ...CONSUMER, business: true, exclVat: true }
const CAPTCHA = { ...CONSUMER, captcha: 'site-key', analytics: 'G-ABCDEF12', clarity: 'abc123', staff: true }
const ORDER = (index: number): Record<string, unknown> => ({ id: `0000000${String(index)}-aaaa-4bbb-8ccc-dddddddddddd`, number: `W2026-000${String(index)}`, statusLabel: index % 2 ? 'Nieuw' : 'Verzonden', total: 12.5 * index, createdAt: `2026-12-0${String(index)}T23:30:00Z` })
const BACKORDERS = [
  { orderId: '00000001-aaaa-4bbb-8ccc-dddddddddddd', orderNumber: 'W2026-0001', name: 'Druppelslang "16" <mm>', code: 'DS.16', unit: 'm', backorder: 25, expectedOn: '2026-12-24' },
  { orderId: '00000002-aaaa-4bbb-8ccc-dddddddddddd', orderNumber: 'W2026-0002', name: 'Koppeling', code: 'KP.1', unit: '', backorder: 2, expectedOn: null },
]
const LIST = { id: 'a1b2c3d4-0000-4000-8000-000000000001', name: 'Project <Tuin>', note: 'Achtertuin & voortuin', total_excl_cents: 12345, lines: [
  { name: 'Druppelslang', code: 'DS.16', available: true, qty: 3, unit_excl_cents: 1050, line_excl_cents: 3150 },
  { name: 'Oud artikel', code: 'OUD.1', available: false, qty: 1, unit_excl_cents: 0, line_excl_cents: 0 },
] }
const QUOTE = {
  id: 'q1', number: 'OF2026-0007', shop_status: 'ontvangen', valid_until: '2027-01-31', reference: 'REF "1"', title: 'Beregening achtertuin', delivery_address: 'Straat 1, Nunspeet',
  intro: 'Prijzen onder voorbehoud.', excl_cents: 100000, vat_cents: 21000, total_cents: 121000, can_respond: true, version: 'v-3',
  lines: [{ description: 'Pomp <groot>', code: 'BP.1', quantity: 1, unit: 'st', unit_price_cents: 80000, amount_cents: 80000 }, { description: 'Arbeid', code: '', quantity: 4, unit: '', unit_price_cents: null, amount_cents: 20000 }],
}

/**
 * All comparisons.
 * @returns The scenarios by name.
 */
export function accountScenarios(): Record<string, AccountScenario> {
  const scenario = (kind: AccountKind, state: Record<string, unknown>, shop: Record<string, unknown> = CONSUMER, plannerOn = false): AccountScenario => ({ kind, state, shop, plannerOn })
  return {
    'login': scenario('login', {}),
    'login to checkout, captcha and analytics': scenario('login', { next: 'afrekenen' }, CAPTCHA, true),
    'login with error': scenario('login', { error: 'Onjuiste <gegevens>.', login: 'jan"x', next: 'planner' }),
    'register': scenario('register', {}),
    'register to checkout with captcha': scenario('register', { next: 'afrekenen' }, CAPTCHA),
    'register with error and business': scenario('register', { error: 'Fout', displayName: 'Jan', email: 'a@b.nl', business: true, companyName: 'B&V', kvkNumber: '1234', vatNumber: 'NL1' }),
    'forgot': scenario('forgot', {}, CAPTCHA),
    'forgot sent': scenario('forgot', { sent: true }),
    'forgot with error': scenario('forgot', { error: 'Te vaak', email: 'x@y.nl' }),
    'reset reading #t=': scenario('reset', {}),
    'reset with API link': scenario('reset', { link: { token: 'tok"en', email: 'a@b.nl' } }),
    'reset done': scenario('reset', { done: true }),
    'reset expired': scenario('reset', { expired: true, error: 'Verlopen' }),
    'reset with error': scenario('reset', { error: 'Te kort', link: null }),
    'verify reading #t=': scenario('verify', {}),
    'verify with API link': scenario('verify', { link: { id: '1', exp: '2', sig: '3' } }),
    'verify done': scenario('verify', { done: true }),
    'verify with error': scenario('verify', { error: 'Ongeldig' }),
    'account consumer': scenario('account', { viewer: CUSTOMER, ordering: true, profile: {} }),
    'account no email, staff, nothing on': scenario('account', { viewer: { displayName: 'Beheer', username: 'beheer', email: '', emailVerified: false, isCustomer: false } }, { ...CONSUMER, staff: true }),
    'account unverified, resend states': scenario('account', { viewer: { ...CUSTOMER, emailVerified: false }, verification: { available: true, sent: 'ja' }, profile: {} }),
    'account unverified, too often': scenario('account', { viewer: { ...CUSTOMER, emailVerified: false }, verification: { available: true, sent: 'limiet' }, profile: {} }),
    'account unverified, just sent': scenario('account', { viewer: { ...CUSTOMER, emailVerified: false }, verification: { available: true, sent: 'nee' }, profile: {} }),
    'account unverified, plain': scenario('account', { viewer: { ...CUSTOMER, emailVerified: false }, verification: { available: true, sent: '' }, profile: {} }),
    'account unverified, no mail': scenario('account', { viewer: { ...CUSTOMER, emailVerified: false }, verification: { available: false }, profile: {} }),
    'account business with lists and quotes': scenario('account', { viewer: CUSTOMER, ordering: true, projectLists: true, shopQuotes: true, profile: { customerGroup: 'zakelijk', companyName: 'B&V <bv>', kvkNumber: '12345678', vatNumber: 'NL1B01' } }, BUSINESS, true),
    'account business, no details': scenario('account', { viewer: CUSTOMER, profile: { customerGroup: 'zakelijk' } }, BUSINESS),
    'account request pending, just sent': scenario('account', { viewer: CUSTOMER, requested: true, profile: { businessRequest: 'aangevraagd' } }),
    'account request pending': scenario('account', { viewer: CUSTOMER, profile: { businessRequest: 'aangevraagd' } }),
    'account request form with error': scenario('account', { viewer: CUSTOMER, profile: {}, error: 'KvK klopt niet', values: { companyName: 'X', kvkNumber: '1', vatNumber: '' } }),
    'account request VIES name': scenario('account', { viewer: CUSTOMER, profile: {}, values: { companyName: 'Mijn naam', kvkNumber: '12345678', vatNumber: 'BE0123' }, viesName: 'VIES <Naam>' }),
    'orders empty': scenario('orders', { list: { items: [], total: 0 } }),
    'orders with backorders': scenario('orders', { list: { items: [ORDER(1), ORDER(2)], total: 2 }, backorders: BACKORDERS }),
    'orders page 2 of 3': scenario('orders', { list: { items: [ORDER(3)], total: 5 }, page: 2, pageSize: 2, backorders: BACKORDERS }),
    'orders first of 3': scenario('orders', { list: { items: [ORDER(1), ORDER(2)], total: 5 }, page: 1, pageSize: 2 }),
    'orders last page': scenario('orders', { list: { items: [ORDER(5)], total: 5 }, page: 3, pageSize: 2 }),
    'orders beyond last page': scenario('orders', { list: { items: [], total: 5 }, page: 9, pageSize: 2 }),
    'project lists': scenario('projectLists', { result: { lists: [{ id: 'l1', name: 'Tuin <a>', note: 'n', line_count: 3, value_excl_cents: 1234 }, { id: 'l2', name: 'Zonder', note: '', line_count: 0, value_excl_cents: null }] }, notice: 'verwijderd' }, BUSINESS),
    'project lists empty with error notice': scenario('projectLists', { result: { lists: [] }, notice: 'fout' }),
    'project lists business only': scenario('projectLists', { result: { error: 'business_only' }, notice: 'onbekend' }),
    'project lists api error': scenario('projectLists', { result: { error: 'x' } }),
    'project list': scenario('projectList', { list: LIST, notice: 'toegevoegd' }, BUSINESS),
    'project list no note': scenario('projectList', { list: { ...LIST, note: '', total_excl_cents: 0 } }),
    'quotes': scenario('shopQuotes', { result: { quotes: [{ id: 'q1', number: 'OF1', status: 'aangevraagd', title: 'Aanvraag', valid_until: null, excl_cents: 0 }, { id: 'q2', number: 'OF2', status: 'geaccepteerd', title: '', valid_until: '2027-02-01T00:00:00', excl_cents: 5000 }, { id: 'q3', number: 'OF3', status: 'raar' }] }, notice: 'akkoord' }, BUSINESS),
    'quotes empty': scenario('shopQuotes', { result: { quotes: [] } }),
    'quotes business only': scenario('shopQuotes', { result: { error: 'business_only' } }),
    'quotes api error': scenario('shopQuotes', { result: { error: 'boom' }, notice: 'changed' }),
    'quote open': scenario('shopQuote', { quote: QUOTE, notice: 'invalid' }, BUSINESS),
    'quote form with lists, preselected': scenario('quoteForm', { lists: [{ id: 'l1', name: 'Tuin <a>' }, { id: 'l2', name: 'Kas' }], values: { project_list_id: 'l2' } }, BUSINESS),
    'quote form without lists': scenario('quoteForm', { lists: [], values: {} }, BUSINESS),
    'quote form after error, values kept': scenario('quoteForm', { lists: [{ id: 'l1', name: 'Tuin' }], values: { name: 'Project "X" <b>', wish_date: '2027-01-05', address: 'Straat 1, 8071 AA Nunspeet', contact_name: 'Jan', contact_phone: '0612345678', ofa_number: 'OFA-1', remark: 'Graag <snel>\nTweede regel', project_list_id: 'l1' }, error: 'lijst' }, BUSINESS),
    'quote answered, bare': scenario('shopQuote', { quote: { id: 'q2', number: 'OF2', shop_status: 'geaccepteerd', can_respond: false, lines: [] } }),
  }
}
