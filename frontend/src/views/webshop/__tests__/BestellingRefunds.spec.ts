import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { routeFetcher, signIn, type Routes } from '@/__tests__/fake-api'

import BestellingView from '../BestellingView.vue'

/** Melding: TAK-0529: paying back, cancelling after it, dropping the rest, missing invoices and the ship form of an order. */

const ORDER_ID = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const LINE_ID = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const SHIPMENT_ID = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
const base = `/api/webshop/orders/${ORDER_ID}`

const order = {
  id: ORDER_ID, number: 'WEB-2026-0001', customer_id: null, customer_group: 'particulier', status: 'nieuw', payment_method: 'online', pay_status: 'betaald', name: 'Jan Tuin',
  email: 'jan@example.nl', shipping_method: 'dpd', total_incl_cents: 6050, paid_at: '2026-12-12T10:05:00+00:00', created_at: '2026-12-12T10:00:00+00:00', source: 'webshop', guest: true,
  wholesale: false, phone: null, address: { name: 'Jan Tuin', company: null, street: 'Dorpsstraat', house_number: '1', postcode: '8071AA', city: 'Nunspeet', country: 'NL' },
  billing_address: null, shipping_excl_cents: 0, shipping_vat_cents: 0, prices_excl: false, excl_cents: 5000, vat_cents: 1050, note: null, cancelled_at: null, allow_partial: true,
  lines: [{ id: LINE_ID, position: 1, article_id: '0193a1c2-7d4e-7f00-8a00-0000000000d1', code: 'SPR-1', base_code: 'SPR-1', name: 'Sproeier', unit: 'st', qty: 5, stock_per: 1, vat_rate: 21, unit_excl_cents: 1000, unit_incl_cents: 1210, line_excl_cents: 5000, line_incl_cents: 6050 }],
}
const refund = { id: '0193a1c2-7d4e-7f00-8a00-0000000000e1', return_id: null, amount_cents: 500, status: 'bezig', note: null, error: null, created_at: '2026-12-13T10:00:00+00:00', updated_at: null }
const invoice = { id: '0193a1c2-7d4e-7f00-8a00-0000000000f1', number: 'F2026-0001', status: 'betaald', status_label: 'Betaald', total_cents: 6050, credited_at: null }
const pickOrder = {
  id: ORDER_ID, number: order.number, created_at: order.created_at, shipping_method: 'dpd', pickup: false, pickable: true, allow_partial: true, shipment_count: 1,
  lines: [{ id: LINE_ID, code: 'SPR-1', name: 'Sproeier', unit: 'st', location: 'A1', ordered: 5, shipped: 1, remaining: 4, ready: 3, packaging: null, scan_codes: [] }],
  shipments: [{ id: SHIPMENT_ID, number: 1, shipped_at: '2026-12-12T11:00:00+00:00', shipped_by_name: 'Piet', carrier: 'eigen', tracking_code: null, has_label: false, lines: [{ line_id: LINE_ID, qty: 1 }] }],
  label: { needed: false, available: false },
}

let routes: Routes
let requests: { key: string; body: unknown; headers: Headers }[]
let restoreDialog: () => void

async function open(): Promise<VueWrapper> {
  const empty = { render: () => null }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/bestellingen/:id', name: 'order', component: empty }, { path: '/facturen/:id', name: 'invoice', component: empty }, { path: '/klanten/:id', name: 'customer', component: empty },
      { path: '/zendingen/:id', name: 'shipment', component: empty }, { path: '/werkorders/:id', name: 'workorder', component: empty },
    ],
  })
  await router.push(`/bestellingen/${ORDER_ID}`)
  const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

async function press(wrapper: VueWrapper, text: string, inDialog = false): Promise<void> {
  const found = wrapper.findAll('button').find((button) => button.text() === text && (button.element.closest('dialog') !== null) === inDialog)
  if (found === undefined) throw new Error(`No button ${text}`)
  await found.trigger('click')
  await flushPromises()
}

function offers(wrapper: VueWrapper, text: string): boolean {
  return wrapper.findAll('button').some((button) => button.text() === text && button.element.closest('dialog') === null)
}

describe('Bestelling: refunds, the rest and invoices', () => {
  beforeEach(async () => {
    await signIn()
    restoreDialog = stubDialogMethods()
    requests = []
    routes = { [`GET ${base}`]: [200, { order, payments: [] }], [`GET ${base}/refunds`]: [200, { refundable_cents: 6050, refunds: [], paid_back: null, uncredited_cents: 0 }] }
    document.cookie = 'XSRF-TOKEN=test'
    vi.stubGlobal('fetch', (input: string, init?: RequestInit) => {
      requests.push({ key: `${init?.method ?? 'GET'} ${input}`, body: typeof init?.body === 'string' ? JSON.parse(init.body) as unknown : undefined, headers: new Headers(init?.headers) })
      return routeFetcher(routes)(input, init)
    })
  })
  afterEach(() => {
    vi.unstubAllGlobals()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('offers cancelling once the whole payment went back, and says why not yet while it is on its way', async () => {
    routes[`GET ${base}/refunds`] = [200, { refundable_cents: 0, refunds: [refund], paid_back: 'onderweg', uncredited_cents: 0 }]
    const waiting = await open()
    expect(offers(waiting, 'Annuleren')).toBe(false)
    expect(waiting.text()).toContain('De terugbetaling is nog onderweg.')
    waiting.unmount()

    routes[`GET ${base}/refunds`] = [200, { refundable_cents: 0, refunds: [{ ...refund, status: 'terugbetaald' }], paid_back: 'terugbetaald', uncredited_cents: 0 }]
    const back = await open()
    expect(offers(back, 'Annuleren')).toBe(true)
  })

  it('points at the invoice for a refund that is on no credit note', async () => {
    routes[`GET ${base}/refunds`] = [200, { refundable_cents: 5550, refunds: [refund], paid_back: null, uncredited_cents: 500 }]
    routes[`GET ${base}/invoice`] = [200, { invoice, invoices: [invoice] }]
    const wrapper = await open()
    expect(wrapper.text()).toMatch(/€\s5,00 is terugbetaald, maar staat nog niet op een definitieve creditfactuur/)
    expect(wrapper.findAll('a').some((link) => link.text() === 'factuur F2026-0001' && link.attributes('href') === `/facturen/${invoice.id}`)).toBe(true)
  })

  it('shows a refund whose answer got lost and sends the same key again', async () => {
    routes[`POST ${base}/refunds`] = [503, { message: 'Even geen verbinding.' }]
    const wrapper = await open()
    await press(wrapper, 'Terugbetalen')
    await wrapper.findAll('dialog[open] input')[0]?.setValue('5,00')
    routes[`GET ${base}/refunds`] = [200, { refundable_cents: 5550, refunds: [refund], paid_back: null, uncredited_cents: 0 }]
    await press(wrapper, 'Terugbetalen', true)
    expect(wrapper.text()).toMatch(/Let op: er is net €\s5,00 terugbetaald/)
    await press(wrapper, 'Terugbetalen', true)
    const keys = requests.filter((request) => request.key === `POST ${base}/refunds`).map((request) => request.headers.get('Idempotency-Key'))
    expect(keys).toHaveLength(2)
    expect(keys[0]).toMatch(/^[0-9a-f-]{36}$/)
    expect(keys[1]).toBe(keys[0])
  })

  it('drops the rest of a partly shipped order after asking', async () => {
    routes[`GET /api/orderpick/orders/${ORDER_ID}`] = [200, { order: pickOrder }]
    routes[`POST ${base}/drop-rest`] = [200, { order, refund_cents: 4840, by_hand_cents: 0, already_cents: 500 }]
    const wrapper = await open()
    await press(wrapper, 'Rest laten vervallen')
    expect(wrapper.get('dialog[open]').text()).toContain('4 st Sproeier')
    await press(wrapper, 'Rest laten vervallen', true)
    expect(requests.some((request) => request.key === `POST ${base}/drop-rest`)).toBe(true)
    expect(wrapper.text()).toMatch(/De rest van de bestelling is vervallen. €\s48,40 gaat terug naar de klant. €\s5,00 was al eerder terugbetaald/)
  })

  it('does not offer dropping the rest of a paid order to who may not pay back', async () => {
    await signIn(['verkooporders.inzien', 'verkooporders.bewerken', 'verkooporders.volledig', 'magazijn.inzien'])
    routes[`GET /api/orderpick/orders/${ORDER_ID}`] = [200, { order: pickOrder }]
    expect(offers(await open(), 'Rest laten vervallen')).toBe(false)
  })

  it('makes the missing invoice of a later delivery', async () => {
    const second = { ...invoice, id: '0193a1c2-7d4e-7f00-8a00-0000000000f2', number: 'F2026-0002' }
    routes[`GET ${base}`] = [200, { order: { ...order, payment_method: 'rekening', pay_status: null, paid_at: null }, payments: [] }]
    routes[`GET ${base}/invoice`] = [200, { invoice, invoices: [invoice], missing_deliveries: 1 }]
    routes[`POST ${base}/invoice`] = [201, { invoice, invoices: [invoice, second], missing_deliveries: 0 }]
    const wrapper = await open()
    expect(wrapper.text()).toContain('Eén levering heeft nog geen factuur.')
    await press(wrapper, 'Factuur maken')
    expect(wrapper.text()).toContain('F2026-0002')
    expect(offers(wrapper, 'Factuur maken')).toBe(false)
  })

  it('keeps what was typed for the next shipment when a tracking code is saved, and follows partial delivery', async () => {
    routes[`GET /api/orderpick/orders/${ORDER_ID}`] = [200, { order: { ...pickOrder, allow_partial: false } }]
    routes[`GET ${base}`] = [200, { order: { ...order, allow_partial: false }, payments: [] }]
    routes[`PUT /api/orderpick/orders/${ORDER_ID}/shipments/${SHIPMENT_ID}/tracking`] = [200, { shipment: { ...pickOrder.shipments[0], tracking_code: 'JVGL1' } }]
    routes[`PUT ${base}/allow-partial`] = [200, { order }]
    const wrapper = await open()
    const quantity = () => wrapper.get('.ship-line input').element as HTMLInputElement
    const code = () => wrapper.get('input[maxlength="40"]').element as HTMLInputElement
    expect(quantity().value).toBe('3')
    await wrapper.get('.ship-line input').setValue('2')
    await wrapper.get('input[maxlength="40"]').setValue('NIEUW-1')

    await wrapper.get('input[aria-label="Volgcode van zending 1"]').setValue('JVGL1')
    await press(wrapper, 'Opslaan')
    expect([quantity().value, code().value]).toEqual(['2', 'NIEUW-1'])

    expect(wrapper.text()).toContain('Deellevering is niet toegestaan')
    await wrapper.get('.wo-partial input').setValue(true)
    await flushPromises()
    expect(wrapper.text()).not.toContain('Deellevering is niet toegestaan')
    expect([quantity().value, code().value]).toEqual(['2', 'NIEUW-1'])
    const ship = wrapper.findAll('button').find((button) => button.text() === 'Verzenden, rest op backorder')
    expect(ship?.attributes('disabled')).toBeUndefined()
  })
})
