import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, routeFetcher, type Routes, signIn } from '@/__tests__/fake-api'
import { returnsPath } from '@/api/webshop-returns'
import { refreshSession, resetSessionForTests } from '@/session'

import BestellingView from '../BestellingView.vue'
import RetourenView from '../RetourenView.vue'
import RetourView from '../RetourView.vue'

const ORDER_ID = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const RETURN_ID = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const LINE_ID = '0193a1c2-7d4e-7f00-8a00-0000000000c1'

const summary = {
  id: RETURN_ID, number: 'R2026-0001', status: 'aangevraagd', reason: 'defect', created_at: '2026-12-12T10:00:00+00:00',
  order_id: ORDER_ID, order_number: 'WEB-2026-0001', customer_name: 'Jan Tuin',
}

function webReturn(status: string, qty = 2) {
  return {
    id: RETURN_ID, order_id: ORDER_ID, number: 'R2026-0001', status, reason: 'defect', note: 'Lekt.', decision_note: null,
    restocked: null, decided_at: null, completed_at: null, created_at: '2026-12-12T10:00:00+00:00',
    lines: [{ line_id: LINE_ID, code: 'SPR-1', name: 'Sproeier', unit: 'st', requested_qty: 2, qty }],
  }
}

function detail(status: string) {
  return {
    return: webReturn(status),
    order: { id: ORDER_ID, number: 'WEB-2026-0001', name: 'Jan Tuin', email: 'jan@example.nl', payment_method: 'online', pay_status: 'betaald', total_incl_cents: 3140 },
    refundable_cents: 3140,
    suggested_refund_cents: 2420,
    refunds: [],
  }
}

const order = {
  id: ORDER_ID, number: 'WEB-2026-0001', customer_id: null, customer_group: 'particulier', status: 'verzonden', payment_method: 'online',
  pay_status: 'betaald', name: 'Jan Tuin', email: 'jan@example.nl', shipping_method: 'dpd', total_incl_cents: 3140, paid_at: '2026-12-12T10:05:00+00:00',
  created_at: '2026-12-12T10:00:00+00:00', source: 'webshop', guest: false, wholesale: false, phone: null,
  address: { name: 'Jan Tuin', company: null, street: 'Dorpsstraat', house_number: '1', postcode: '8071AA', city: 'Nunspeet', country: 'NL' },
  billing_address: null, shipping_excl_cents: 595, shipping_vat_cents: 125, prices_excl: false, excl_cents: 2595, vat_cents: 545, note: null,
  cancelled_at: null, allow_partial: true, lines: [],
}

const refund = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000000d1', return_id: null, amount_cents: 500, status: 'aangevraagd', note: 'Coulance', error: null,
  created_at: '2026-12-12T11:00:00+00:00', updated_at: '2026-12-12T11:00:00+00:00',
}

/**
 * Replaces fetch with a route table and records every request with its JSON body. `live` may answer a request itself
 * (for an answer that changes during the test); undefined falls back to the table.
 */
function stubApi(routes: Routes, live: (key: string) => [number, unknown] | undefined = () => undefined): { key: string; body: unknown }[] {
  const requests: { key: string; body: unknown }[] = []
  const answer = routeFetcher(routes)
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    const url = typeof input === 'string' ? input : input instanceof URL ? input.pathname : input.url
    const key = `${init?.method ?? 'GET'} ${url}`
    requests.push({ key, body: typeof init?.body === 'string' ? JSON.parse(init.body) as unknown : undefined })
    const own = live(key)
    return own === undefined ? answer(input, init) : Promise.resolve(new Response(JSON.stringify(own[1]), { status: own[0] }))
  })
  return requests
}

async function router(path: string): Promise<Router> {
  const empty = { render: () => null }
  const instance = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: empty },
      { path: '/klanten/:id', name: 'customer', component: empty },
      { path: '/bestellingen', name: 'orders', component: empty },
      { path: '/bestellingen/te-picken', name: 'to-pick', component: empty },
      { path: '/bestellingen/backorders', name: 'webshop-backorders', component: empty },
      { path: '/bestellingen/rapportage', name: 'webshop-report', component: empty },
      { path: '/bestellingen/zoektermen', name: 'webshop-search-misses', component: empty },
      { path: '/bestellingen/funnel', name: 'webshop-funnel', component: empty },
      { path: '/bestellingen/:id', name: 'order', component: empty },
      { path: '/retouren', name: 'returns', component: empty },
      { path: '/retouren/:id', name: 'return', component: empty },
    ],
  })
  await instance.push(path)
  await instance.isReady()
  return instance
}

function button(wrapper: VueWrapper, text: string, inDialog = false) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text && (candidate.element.closest('dialog') !== null) === inDialog)
  if (found === undefined) throw new Error(`Knop ${text} niet gevonden`)
  return found
}

describe('Retouren', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('pages the list with limit and offset', () => {
    expect(returnsPath()).toBe('/api/webshop/returns?limit=50&offset=0')
    expect(returnsPath({ status: 'afgerond', page: 3, perPage: 25 })).toBe('/api/webshop/returns?status=afgerond&limit=25&offset=50')
  })

  it('downloads the returns as Excel with the chosen status', async () => {
    const save = vi.fn()
    vi.doMock('@/utils/save-file', () => ({ saveFile: save }))
    const requests = stubApi({
      [`GET ${returnsPath()}`]: [200, { data: [summary], total: 1 }],
      'GET /api/webshop/returns/export': [200, 'x'],
    })
    const wrapper = mount(RetourenView, { attachTo: document.body, global: { plugins: [await router('/retouren')] } })
    await flushPromises()
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Exporteer naar Excel')?.trigger('click')
    await flushPromises()
    expect(requests.map((request) => request.key)).toContain('GET /api/webshop/returns/export')
    vi.doUnmock('@/utils/save-file')
  })

  it('lists the returns with a link and filters on status', async () => {
    const requests = stubApi({
      [`GET ${returnsPath()}`]: [200, { data: [summary], total: 1 }],
      [`GET ${returnsPath({ status: 'afgerond' })}`]: [200, { data: [], total: 0 }],
    })
    const wrapper = mount(RetourenView, { attachTo: document.body, global: { plugins: [await router('/retouren')] } })
    await flushPromises()
    const row = wrapper.get('tbody tr')
    expect(row.get('a').attributes('href')).toBe(`/retouren/${RETURN_ID}`)
    expect(row.text()).toContain('WEB-2026-0001')
    expect(row.text()).toContain('Defect')
    expect(row.text()).toContain('Aangevraagd')

    await wrapper.get('select').setValue('afgerond')
    await flushPromises()
    expect(requests.map((request) => request.key)).toContain(`GET ${returnsPath({ status: 'afgerond' })}`)
    expect(wrapper.text()).toContain('Geen retouren gevonden.')
  })

  it('approves fewer pieces with a note', async () => {
    const requests = stubApi({
      [`GET /api/webshop/returns/${RETURN_ID}`]: [200, detail('aangevraagd')],
      [`POST /api/webshop/returns/${RETURN_ID}/decision`]: [200, { return: webReturn('goedgekeurd', 1) }],
    })
    const wrapper = mount(RetourView, { attachTo: document.body, global: { plugins: [await router(`/retouren/${RETURN_ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Retour R2026-0001')
    await wrapper.get('tbody input').setValue('1')
    await wrapper.get('textarea').setValue('Eén sproeier was niet defect.')
    await button(wrapper, 'Goedkeuren').trigger('click')
    await flushPromises()
    const decision = requests.find((request) => request.key.startsWith('POST'))
    expect(decision?.body).toEqual({ approve: true, note: 'Eén sproeier was niet defect.', lines: [{ line_id: LINE_ID, qty: 1 }] })
  })

  it('refuses a wrong quantity before asking the server', async () => {
    const requests = stubApi({ [`GET /api/webshop/returns/${RETURN_ID}`]: [200, detail('aangevraagd')] })
    const wrapper = mount(RetourView, { attachTo: document.body, global: { plugins: [await router(`/retouren/${RETURN_ID}`)] } })
    await flushPromises()
    await wrapper.get('tbody input').setValue('3')
    await button(wrapper, 'Goedkeuren').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('hoogstens het gevraagde aantal')
    expect(requests.some((request) => request.key.startsWith('POST'))).toBe(false)
  })

  it('shows the message of a refused decision', async () => {
    const requests = stubApi({
      [`GET /api/webshop/returns/${RETURN_ID}`]: [200, detail('aangevraagd')],
      [`POST /api/webshop/returns/${RETURN_ID}/decision`]: [422, { message: 'Geef een toelichting voor de klant.', code: 'note_required' }],
    })
    const wrapper = mount(RetourView, { attachTo: document.body, global: { plugins: [await router(`/retouren/${RETURN_ID}`)] } })
    await flushPromises()
    await button(wrapper, 'Afwijzen').trigger('click')
    await flushPromises()
    expect(requests.find((request) => request.key.startsWith('POST'))?.body).toMatchObject({ approve: false })
    expect(wrapper.text()).toContain('Geef een toelichting voor de klant.')
  })

  it('completes with the suggested refund, not on stock', async () => {
    const requests = stubApi({
      [`GET /api/webshop/returns/${RETURN_ID}`]: [200, detail('goedgekeurd')],
      [`POST /api/webshop/returns/${RETURN_ID}/complete`]: [200, { return: webReturn('afgerond') }],
    })
    const wrapper = mount(RetourView, { attachTo: document.body, global: { plugins: [await router(`/retouren/${RETURN_ID}`)] } })
    await flushPromises()
    const amount = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '24,20')
    expect(amount).toBeDefined()
    await wrapper.get('select').setValue('nee')
    await button(wrapper, 'Afronden').trigger('click')
    await flushPromises()
    const completion = requests.find((request) => request.key.startsWith('POST'))
    expect(completion?.body).toEqual({ restock: false, refund_cents: 2420 })
  })

  it('completes without a refund when the role may not pay back', async () => {
    await signIn(['verkooporders.inzien', 'verkooporders.bewerken', 'verkooporders.retour'])
    const requests = stubApi({
      [`GET /api/webshop/returns/${RETURN_ID}`]: [200, detail('goedgekeurd')],
      [`POST /api/webshop/returns/${RETURN_ID}/complete`]: [200, { return: webReturn('afgerond') }],
    })
    const wrapper = mount(RetourView, { attachTo: document.body, global: { plugins: [await router(`/retouren/${RETURN_ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).not.toContain('Terug te betalen')
    await button(wrapper, 'Afronden').trigger('click')
    await flushPromises()
    expect(requests.find((request) => request.key.startsWith('POST'))?.body).toEqual({ restock: true, refund_cents: 0 })
  })

  it('says who can pay back when the amounts are hidden', async () => {
    const hidden = { ...detail('goedgekeurd'), refundable_cents: undefined, suggested_refund_cents: undefined }
    stubApi({ [`GET /api/webshop/returns/${RETURN_ID}`]: [200, hidden] })
    const wrapper = mount(RetourView, { attachTo: document.body, global: { plugins: [await router(`/retouren/${RETURN_ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Je mag geen bedragen zien')
    expect(wrapper.text()).not.toContain('Terug te betalen')
  })

  it('refunds an order paid online and lists the refund', async () => {
    let refunds: unknown[] = []
    const routes: Routes = {
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order, payments: [] }],
      [`POST /api/webshop/orders/${ORDER_ID}/refunds`]: [201, { refund, refundable_cents: 2640 }],
    }
    const requests = stubApi(routes, (key) => {
      if (key === `POST /api/webshop/orders/${ORDER_ID}/refunds`) refunds = [refund]
      if (key !== `GET /api/webshop/orders/${ORDER_ID}/refunds`) return undefined
      return [200, { refundable_cents: refunds.length > 0 ? 2640 : 3140, refunds }]
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Nog niets terugbetaald.')

    await button(wrapper, 'Terugbetalen').trigger('click')
    const inputs = wrapper.findAll('dialog[open] input')
    await inputs[0]?.setValue('5,00')
    await inputs[1]?.setValue('Coulance')
    await button(wrapper, 'Terugbetalen', true).trigger('click')
    await flushPromises()
    expect(requests.find((request) => request.key.startsWith('POST'))?.body).toEqual({ amount_cents: 500, note: 'Coulance' })
    expect(wrapper.text()).toContain('Coulance')
    expect(wrapper.text()).toContain('26,40')
  })

  it('offers no refund for an order on account', async () => {
    stubApi({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order: { ...order, payment_method: 'rekening', pay_status: null }, payments: [] }],
      [`GET /api/webshop/orders/${ORDER_ID}/refunds`]: [200, { refundable_cents: 0, refunds: [] }],
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    expect(wrapper.findAll('button').some((candidate) => candidate.text() === 'Terugbetalen' && candidate.element.closest('dialog') === null)).toBe(false)
    expect(wrapper.text()).not.toContain('Terugbetalingen')
  })
})
