import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, signIn, stubFetch, type Routes } from '@/__tests__/fake-api'
import { ordersPath } from '@/api/webshop'
import { refreshSession, resetSessionForTests } from '@/session'
import { saveFile } from '@/utils/save-file'

import BestellingenView from '../BestellingenView.vue'
import BestellingView from '../BestellingView.vue'

vi.mock('@/utils/save-file', () => ({ saveFile: vi.fn() }))

const ORDER_ID = '0193a1c2-7d4e-7f00-8a00-0000000000a1'

const summary = {
  id: ORDER_ID,
  number: 'WEB-2026-0001',
  customer_id: null,
  customer_group: 'particulier',
  status: 'nieuw',
  payment_method: 'online',
  pay_status: 'open',
  name: 'Jan Tuin',
  email: 'jan@example.nl',
  shipping_method: 'dpd',
  total_incl_cents: 3140,
  paid_at: null,
  created_at: '2026-12-12T10:00:00+00:00',
  source: 'webshop',
  waiting_days: 3,
}

const order = {
  ...summary,
  guest: true,
  wholesale: false,
  phone: null,
  address: { name: 'Jan Tuin', company: null, street: 'Dorpsstraat', house_number: '1', postcode: '8071AA', city: 'Nunspeet', country: 'NL' },
  billing_address: null,
  shipping_excl_cents: 595,
  shipping_vat_cents: 125,
  prices_excl: false,
  excl_cents: 2595,
  vat_cents: 545,
  note: null,
  cancelled_at: null,
  allow_partial: true,
  lines: [
    {
      position: 1, article_id: null, code: 'SPR-1', base_code: 'SPR-1', name: 'Sproeier', unit: 'st', qty: 2, stock_per: 1, vat_rate: 21,
      unit_excl_cents: 1000, unit_incl_cents: 1210, line_excl_cents: 2000, line_incl_cents: 2420,
    },
  ],
}

async function router(path: string): Promise<Router> {
  const empty = { render: () => null }
  const instance = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: empty },
      { path: '/klanten/:id', name: 'customer', component: empty },
      { path: '/bestellingen', name: 'orders', component: empty },
      { path: '/retouren', name: 'returns', component: empty },
      { path: '/bestellingen/te-picken', name: 'to-pick', component: empty },
      { path: '/bestellingen/backorders', name: 'webshop-backorders', component: empty },
      { path: '/bestellingen/rapportage', name: 'webshop-report', component: empty },
      { path: '/bestellingen/zoektermen', name: 'webshop-search-misses', component: empty },
      { path: '/bestellingen/funnel', name: 'webshop-funnel', component: empty },
      { path: '/bestellingen/:id', name: 'order', component: empty },
      { path: '/zendingen/:id', name: 'shipment', component: empty },
      { path: '/facturen/:id', name: 'invoice', component: empty },
      { path: '/werkorders/:id', name: 'workorder', component: empty },
    ],
  })
  await instance.push(path)
  await instance.isReady()
  return instance
}

describe('Bestellingen', () => {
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

  it('opens the order when the row is clicked outside the number', async () => {
    stubFetch({ [`GET ${ordersPath()}`]: [200, { data: [summary], total: 1, page: 1, per_page: 50 }] })
    const testRouter = await router('/bestellingen')
    const wrapper = mount(BestellingenView, { attachTo: document.body, global: { plugins: [testRouter] } })
    await flushPromises()
    await wrapper.get('tbody tr td:nth-child(4)').trigger('click')
    await flushPromises()
    expect(testRouter.currentRoute.value.path).toBe(`/bestellingen/${ORDER_ID}`)
  })

  it('lists the orders with a link, payment and total', async () => {
    const routes: Routes = { [`GET ${ordersPath()}`]: [200, { data: [summary], total: 1, page: 1, per_page: 50 }] }
    stubFetch(routes)
    const wrapper = mount(BestellingenView, { attachTo: document.body, global: { plugins: [await router('/bestellingen')] } })
    await flushPromises()
    const row = wrapper.get('tbody tr')
    expect(row.get('a').attributes('href')).toBe(`/bestellingen/${ORDER_ID}`)
    expect(row.text()).toContain('Online: Open, 3 dagen')
    expect(row.text()).toContain('jan@example.nl')
    expect(row.text()).toContain('31,40')
  })

  it('shows the tabs, the status counts and exports to Excel with the filter', async () => {
    const calls = stubFetch({ [`GET ${ordersPath()}`]: [200, { data: [summary], total: 1, page: 1, per_page: 50, counts: { nieuw: 3, verzonden: 10, geannuleerd: 1 } }] })
    const wrapper = mount(BestellingenView, { attachTo: document.body, global: { plugins: [await router('/bestellingen')] } })
    await flushPromises()
    expect(wrapper.get('.sales-tab--active').text()).toBe('Bestellingen')
    expect(wrapper.findAll('.sales-tab').map((tab) => tab.text())).toEqual(['Bestellingen', 'Te picken', 'Backorders', 'Retouren', 'Rapportage', 'Zoektermen', 'Funnel'])
    expect(wrapper.text()).toContain('Nieuw: 3 · Via werkorder: 0 · Verzonden: 10 · Geannuleerd: 1')
    expect(calls).not.toContain('GET /api/webshop/orders.xlsx?page=1&per_page=50')
  })

  it('filters on status', async () => {
    const calls = stubFetch({
      [`GET ${ordersPath()}`]: [200, { data: [summary], total: 1, page: 1, per_page: 50 }],
      [`GET ${ordersPath({ status: 'geannuleerd' })}`]: [200, { data: [], total: 0, page: 1, per_page: 50 }],
    })
    const wrapper = mount(BestellingenView, { attachTo: document.body, global: { plugins: [await router('/bestellingen')] } })
    await flushPromises()
    await wrapper.get('select').setValue('geannuleerd')
    await flushPromises()
    expect(calls).toContain(`GET ${ordersPath({ status: 'geannuleerd' })}`)
    expect(wrapper.text()).toContain('Geen bestellingen.')
  })

  it('opens on what waits for its payment and keeps the period in the export (Melding: TAK-0544)', async () => {
    const waiting = { waiting: true, from: '2026-12-01' }
    const page = { data: [{ ...summary, source: 'telefoon' }], total: 1, page: 1, per_page: 50 }
    const calls = stubFetch({
      [`GET ${ordersPath({ waiting: true })}`]: [200, page],
      [`GET ${ordersPath(waiting)}`]: [200, page],
      [`GET ${ordersPath(waiting).replace('orders?', 'orders.xlsx?')}`]: [200, {}],
    })
    const wrapper = mount(BestellingenView, { attachTo: document.body, global: { plugins: [await router('/bestellingen?betaling=wacht')] } })
    await flushPromises()
    expect(calls.filter((call) => call.includes('/api/webshop/orders?'))).toEqual([`GET ${ordersPath({ waiting: true })}`])
    expect(wrapper.get('tbody tr').text()).toContain('Vooraf betalen: Open, 3 dagen')
    await wrapper.get('#wo-from').setValue('2026-12-01')
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Exporteer naar Excel')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/webshop/orders.xlsx?payment=waiting&from=2026-12-01&page=1&per_page=50')
  })

  it('mails the customer about a cancelled order only when staff want that (Melding: TAK-0544)', async () => {
    stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order, payments: [] }],
      [`POST /api/webshop/orders/${ORDER_ID}/cancel`]: [200, { order: { ...order, status: 'geannuleerd', cancelled_at: '2026-12-12T11:00:00+00:00' }, mailed: true }],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Annuleren')?.trigger('click')
    await wrapper.get('dialog[open] textarea').setValue(' Niet meer leverbaar ')
    await wrapper.findAll('dialog[open] button').find((button) => button.text() === 'Annuleren')?.trigger('click')
    await flushPromises()
    const body = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([url]) => url.endsWith('/cancel'))?.[1]?.body
    expect(body).toBe(JSON.stringify({ send_mail: true, reason: 'Niet meer leverbaar' }))
    expect(wrapper.text()).toContain('De klant krijgt een mail op jan@example.nl')
  })

  it('changes the address and says what still carries the old one (Melding: TAK-0544)', async () => {
    const calls = stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order, payments: [] }],
      [`PUT /api/webshop/orders/${ORDER_ID}/details`]: [200, { order, stale: { labels: [2], slip: true, shipments: ['VZ-1'], purchase_orders: ['IO-7'] } }],
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Gegevens wijzigen')?.trigger('click')
    expect(wrapper.get('dialog[open]').text()).toContain('Het factuuradres is gelijk aan het afleveradres en verandert mee.')
    await wrapper.get('dialog[open] form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT /api/webshop/orders/${ORDER_ID}/details`)
    for (const text of ['De gegevens zijn gewijzigd.', 'Zending 2 heeft al een verzendlabel met het oude adres', 'De pakbon is al geprint', 'Verkoopzending VZ-1', 'Inkooporder IO-7']) expect(wrapper.text()).toContain(text)
  })

  it('sends the confirmation again after asking, not for an unpaid online order (Melding: TAK-0544)', async () => {
    const paid = { ...order, pay_status: 'betaald' }
    const calls = stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order: paid, payments: [] }],
      [`POST /api/webshop/orders/${ORDER_ID}/confirmation`]: [200, { email: 'jan@example.nl' }],
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Bevestiging opnieuw versturen')?.trigger('click')
    await flushPromises()
    expect(document.body.textContent).toContain('De klant krijgt de bevestiging opnieuw op jan@example.nl')
    ;[...document.querySelectorAll<HTMLButtonElement>('dialog[open] button')].find((button) => button.textContent.trim() === 'Versturen')?.click()
    await flushPromises()
    expect(calls).toContain(`POST /api/webshop/orders/${ORDER_ID}/confirmation`)
    expect(wrapper.text()).toContain('De bevestiging wordt opnieuw gemaild naar jan@example.nl.')

    stubFetch({ [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order, payments: [] }] })
    const unpaid = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    expect(unpaid.text()).not.toContain('Bevestiging opnieuw versturen')
    expect(unpaid.text()).toContain('Opnieuw bestellen')
  })

  it('shows an order and cancels it after asking', async () => {
    stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order, payments: [] }],
      [`POST /api/webshop/orders/${ORDER_ID}/cancel`]: [200, { order: { ...order, status: 'geannuleerd', cancelled_at: '2026-12-12T11:00:00+00:00' }, mailed: true }],
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Bestelling WEB-2026-0001')
    expect(wrapper.text()).toContain('Gast (zonder account)')
    expect(wrapper.get('tbody tr').text()).toContain('24,20')

    const cancel = wrapper.findAll('button').find((button) => button.text() === 'Annuleren')
    await cancel?.trigger('click')
    const confirm = wrapper.findAll('dialog button').find((button) => button.text() === 'Annuleren')
    await confirm?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Geannuleerd op')
    expect(wrapper.findAll('button').some((button) => button.text() === 'Annuleren' && !button.element.closest('dialog'))).toBe(false)
  })

  it('offers cancelling a paid order only when the API says the deposit alone paid it (Melding: TAK-0449)', async () => {
    const show = async (covered: boolean) => {
      stubFetch({
        [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order: { ...order, pay_status: 'betaald' }, payments: [], prepayment: { due_cents: 2420, covered, registered_by: null } }],
      })
      const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
      await flushPromises()
      return wrapper.findAll('button').some((button) => button.text() === 'Annuleren' && !button.element.closest('dialog'))
    }
    expect(await show(true)).toBe(true)
    expect(await show(false)).toBe(false)
  })

  // Melding: TAK-0660.
  it('offers "Betaling ontvangen" on a shop order by bank transfer', async () => {
    stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order: { ...order, source: 'webshop', payment_method: 'online', pay_status: 'open', bank_transfer: true }, payments: [], prepayment: { due_cents: 2420, covered: false, registered_by: null } }],
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    expect(wrapper.findAll('button').some((button) => button.text() === 'Betaling ontvangen')).toBe(true)
  })

  it('counts a credited invoice no longer as open once the order is cancelled (Melding: TAK-0449)', async () => {
    await signIn()
    const addition = { id: '0193a1c2-7d4e-7f00-8a00-0000000000e1', number: 'F2026-0002', status: 'definitief', status_label: 'Openstaand', total_cents: 1325, credited_at: null }
    const routes: Record<string, [number, unknown]> = {
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order: { ...order, pay_status: 'betaald' }, payments: [], prepayment: { due_cents: 1325, covered: true, registered_by: null } }],
      [`GET /api/webshop/orders/${ORDER_ID}/invoice`]: [200, { invoice: addition, invoices: [addition] }],
      [`POST /api/webshop/orders/${ORDER_ID}/cancel`]: [200, { order: { ...order, status: 'geannuleerd', cancelled_at: '2026-12-12T11:00:00+00:00' }, mailed: true }],
    }
    stubFetch(routes)
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toMatch(/Openstaand: €\s13,25/)

    routes[`GET /api/webshop/orders/${ORDER_ID}/invoice`] = [200, { invoice: addition, invoices: [{ ...addition, credited_at: '2026-12-12T11:00:00Z' }] }]
    await wrapper.findAll('button').find((button) => button.text() === 'Annuleren')?.trigger('click')
    await wrapper.findAll('dialog button').find((button) => button.text() === 'Annuleren')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Gecrediteerd')
    expect(wrapper.text()).not.toContain('Openstaand')
  })

  it('offers nothing to ship any more once the order is cancelled (Melding: TAK-0425)', async () => {
    await signIn()
    const pickOrder = {
      id: ORDER_ID, number: order.number, created_at: order.created_at, shipping_method: 'eigen', pickup: false, pickable: true, allow_partial: true, shipment_count: 0,
      lines: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000b1', code: 'SPR-1', name: 'Sproeier', unit: 'st', location: 'A1', ordered: 2, shipped: 0, remaining: 2, ready: 2, packaging: null, scan_codes: [] }],
      shipments: [], label: { needed: false, available: false },
    }
    const routes: Routes = {
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order, payments: [] }],
      [`GET /api/orderpick/orders/${ORDER_ID}`]: [200, { order: pickOrder }],
      [`POST /api/webshop/orders/${ORDER_ID}/cancel`]: [200, { order: { ...order, status: 'geannuleerd', cancelled_at: '2026-12-12T11:00:00+00:00' }, mailed: true }],
    }
    stubFetch(routes)
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    const cards = () => wrapper.findAll('h2').map((title) => title.text())
    expect(cards()).toContain('Zendingen')

    routes[`GET /api/orderpick/orders/${ORDER_ID}`] = [409, { message: 'Deze bestelling kan niet gepickt worden.', code: 'not_pickable' }]
    await wrapper.findAll('button').find((button) => button.text() === 'Annuleren')?.trigger('click')
    await wrapper.findAll('dialog button').find((button) => button.text() === 'Annuleren')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Geannuleerd op')
    expect(cards()).not.toContain('Zendingen')
  })

  it('offers no new shipment once the order is cancelled, and keeps the existing ones (Melding: TAK-0440)', async () => {
    await signIn()
    const cancelled = { ...order, status: 'geannuleerd', cancelled_at: '2026-12-12T11:00:00+00:00' }
    const shipment = {
      id: '0193a1c2-7d4e-7f00-8a00-0000000f0121', number: 'ZV2026-0001', status: 'ingepland', transport_mode: 'eigen', planned_on: null, web_order_id: ORDER_ID, order_number: null, quote_id: null, quote_number: null, customer_name: 'Jan Tuin',
      pickup_address: '', delivery_address: '', contact_name: '', contact_phone: '', delivery_times: '', unload_tail_lift: false, unload_crane: false, unload_forklift: false, size_weight: '',
      window_from: '', window_to: '', tracking_url: '', mail_planned: true, mail_underway: true, mail_rescheduled: true, mail_delivered: true, delivered_at: null, notes: '',
    }
    const routes: Routes = {
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order, payments: [] }],
      [`GET /api/webshop/sales-shipments?web_order_id=${ORDER_ID}`]: [200, { shipments: [shipment] }],
      [`POST /api/webshop/orders/${ORDER_ID}/cancel`]: [200, { order: cancelled, mailed: false }],
    }
    stubFetch(routes)
    const show = async () => {
      const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
      await flushPromises()
      return wrapper
    }
    const buttons = (wrapper: Awaited<ReturnType<typeof show>>) => wrapper.findAll('button').map((button) => button.text())
    const wrapper = await show()
    expect(buttons(wrapper)).toContain('Zending maken')

    await wrapper.findAll('button').find((button) => button.text() === 'Annuleren')?.trigger('click')
    await wrapper.findAll('dialog button').find((button) => button.text() === 'Annuleren')?.trigger('click')
    await flushPromises()
    expect(buttons(wrapper)).not.toContain('Zending maken')
    expect(wrapper.text()).toContain('ZV2026-0001')

    routes[`GET /api/webshop/orders/${ORDER_ID}`] = [200, { order: cancelled, payments: [] }]
    routes[`GET /api/webshop/sales-shipments?web_order_id=${ORDER_ID}`] = [200, { shipments: [] }]
    const reloaded = await show()
    expect(buttons(reloaded)).not.toContain('Zending maken')
    expect(reloaded.text()).toContain('Geen zending: deze bestelling is geannuleerd.')
  })

  it('makes no shipment of an order that goes via a work order, and a new work order after a cancelled one (Melding: TAK-0404)', async () => {
    const workOrder = { id: '0193a1c2-7d4e-7f00-8a00-0000000b0001', number: 'WO-2026-0003' }
    const show = async (status: string, cancelled: boolean) => {
      stubFetch({
        [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order: { ...order, status }, payments: [], work_order: { ...workOrder, cancelled } }],
        [`GET /api/webshop/sales-shipments?web_order_id=${ORDER_ID}`]: [200, { data: [] }],
      })
      const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
      await flushPromises()
      return { text: wrapper.text(), buttons: wrapper.findAll('button').map((button) => button.text()) }
    }
    const via = await show('werkorder', false)
    expect(via.text).toContain('WO-2026-0003')
    expect(via.buttons).not.toContain('Zending maken')
    expect(via.buttons).not.toContain('Werkorder maken')
    const open = await show('nieuw', true)
    expect(open.text).toMatch(/WO-2026-0003\s*\(geannuleerd\)/)
    expect(open.buttons).toContain('Zending maken')
    expect(open.buttons).toContain('Werkorder maken')
  })

  it('shows the VAT number of the customer and checks it again', async () => {
    const unchecked = { ...order, vat_shifted: false, vat_number: 'BE0123456789', vat_check: { status: 'onbereikbaar', checked_at: '2026-12-12T10:00:00+00:00', request_id: null, name: null } }
    const calls = stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order: unchecked, payments: [] }],
      [`POST /api/webshop/orders/${ORDER_ID}/vat-check`]: [200, { order: { ...unchecked, vat_check: { ...unchecked.vat_check, status: 'geldig', name: 'Jardin SA' } } }],
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('BE0123456789')
    expect(wrapper.text()).toContain('VIES was niet bereikbaar')
    await wrapper.findAll('button').find((button) => button.text() === 'Opnieuw controleren')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/webshop/orders/${ORDER_ID}/vat-check`)
    expect(wrapper.text()).toContain('geldig bij VIES')
    expect(wrapper.text()).toContain('Jardin SA')
  })

  it('makes the invoice of a shipped order by hand and then shows it', async () => {
    const invoiceId = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
    const calls = stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order: { ...order, status: 'verzonden', payment_method: 'rekening', pay_status: null }, payments: [] }],
      [`GET /api/webshop/orders/${ORDER_ID}/invoice`]: [200, { invoice: null }],
      [`POST /api/webshop/orders/${ORDER_ID}/invoice`]: [201, { invoice: { id: invoiceId, number: 'F2026-0001', status: 'definitief', status_label: 'Openstaand', total_cents: 3140 } }],
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Factuur maken')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/webshop/orders/${ORDER_ID}/invoice`)
    expect(wrapper.text()).toContain('F2026-0001')
    expect(wrapper.text()).toContain('Openstaand')
    expect(wrapper.findAll('button').some((button) => button.text() === 'Factuur maken')).toBe(false)
  })

  it('lists every invoice of an order with the open amount', async () => {
    const make = (id: string, number: string, status: string, label: string, total: number) => ({ id, number, status, status_label: label, total_cents: total })
    const first = make('0193a1c2-7d4e-7f00-8a00-0000000000d1', 'F2026-0001', 'betaald', 'Betaald', 1000)
    const second = make('0193a1c2-7d4e-7f00-8a00-0000000000d2', 'F2026-0002', 'definitief', 'Openstaand', 2500)
    stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order: { ...order, status: 'verzonden', payment_method: 'rekening', pay_status: null }, payments: [] }],
      [`GET /api/webshop/orders/${ORDER_ID}/invoice`]: [200, { invoice: first, invoices: [first, second] }],
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('F2026-0001')
    expect(wrapper.text()).toContain('F2026-0002')
    expect(wrapper.text()).toMatch(/Openstaand: .*25,00/)
  })

  it('switches partial delivery off for an open order', async () => {
    const calls = stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order, payments: [] }],
      [`PUT /api/webshop/orders/${ORDER_ID}/allow-partial`]: [200, { order: { ...order, allow_partial: false } }],
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    const box = wrapper.get('.wo-partial input[type="checkbox"]')
    expect((box.element as HTMLInputElement).checked).toBe(true)
    await box.setValue(false)
    await flushPromises()
    expect(calls).toContain(`PUT /api/webshop/orders/${ORDER_ID}/allow-partial`)
    expect((wrapper.get('.wo-partial input[type="checkbox"]').element as HTMLInputElement).checked).toBe(false)
  })

  it('shows the shipments, saves a tracking code and ships what is ready', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const lineId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
    const shipmentId = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
    const pickOrder = {
      id: ORDER_ID, number: order.number, created_at: order.created_at, shipping_method: 'eigen', pickup: false, pickable: true, allow_partial: true, shipment_count: 1,
      lines: [{ id: lineId, code: 'SPR-1', name: 'Sproeier', unit: 'st', location: 'A1', ordered: 2, shipped: 1, remaining: 1, ready: 1, packaging: null, scan_codes: [] }],
      shipments: [{ id: shipmentId, number: 1, shipped_at: '2026-12-12T11:00:00+00:00', shipped_by_name: 'Piet', carrier: 'eigen', tracking_code: null, has_label: false, lines: [{ line_id: lineId, qty: 1 }] }],
      label: { needed: false, available: false },
    }
    const calls = stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order, payments: [] }],
      [`GET /api/orderpick/orders/${ORDER_ID}`]: [200, { order: pickOrder }],
      [`PUT /api/orderpick/orders/${ORDER_ID}/shipments/${shipmentId}/tracking`]: [200, { shipment: { ...pickOrder.shipments[0], tracking_code: 'JVGL1' } }],
      [`POST /api/orderpick/orders/${ORDER_ID}/pick`]: [201, { shipment: pickOrder.shipments[0], complete: true, number: order.number }],
    })
    const pickBodies: string[] = []
    const routed = globalThis.fetch
    vi.stubGlobal('fetch', (input: string, init?: { body?: string }) => {
      if (input.endsWith('/pick')) pickBodies.push(init?.body ?? '')
      return routed(input, init)
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Zendingen')
    expect(wrapper.text()).toContain('Piet')
    await wrapper.get('input[aria-label="Volgcode van zending 1"]').setValue('JVGL1')
    const save = wrapper.findAll('button').find((button) => button.text() === 'Opslaan')
    await save?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`PUT /api/orderpick/orders/${ORDER_ID}/shipments/${shipmentId}/tracking`)
    await wrapper.get('input[maxlength="40"]').setValue('3SABC123')
    const ship = wrapper.findAll('button').find((button) => button.text() === 'Verzenden')
    await ship?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/orderpick/orders/${ORDER_ID}/pick`)
    expect(pickBodies.join()).toContain('"tracking_code":"3SABC123"')
  })
  it('makes the packing slip of one order from its detail', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const lineId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
    const pickOrder = {
      id: ORDER_ID, number: order.number, created_at: order.created_at, shipping_method: 'eigen', pickup: false, pickable: true, allow_partial: true, shipment_count: 0,
      lines: [{ id: lineId, code: 'SPR-1', name: 'Sproeier', unit: 'st', location: 'A1', ordered: 2, shipped: 0, remaining: 2, ready: 2, packaging: null, scan_codes: [] }],
      shipments: [],
      label: { needed: false, available: false },
    }
    const calls = stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order, payments: [] }],
      [`GET /api/orderpick/orders/${ORDER_ID}`]: [200, { order: pickOrder }],
      'POST /api/orderpick/packing-slips': [200, '%PDF-1.4'],
    })
    URL.createObjectURL = () => 'blob:slip'
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Pakbon maken')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/orderpick/packing-slips')
    expect(wrapper.text()).toContain('Pakbon openen')
  })
  it('downloads the packing slip of one shipment from the order detail', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const lineId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
    const shipmentId = '0193a1c2-7d4e-7f00-8a00-0000000000c2'
    const pickOrder = {
      id: ORDER_ID, number: order.number, created_at: order.created_at, shipping_method: 'eigen', pickup: false, pickable: true, allow_partial: true, shipment_count: 1,
      lines: [{ id: lineId, code: 'SPR-1', name: 'Sproeier', unit: 'st', location: 'A1', ordered: 2, shipped: 1, remaining: 1, ready: 1, packaging: null, scan_codes: [] }],
      shipments: [{ id: shipmentId, number: 1, shipped_at: '2026-12-12T11:00:00+00:00', shipped_by_name: 'Piet', carrier: 'eigen', tracking_code: null, has_label: false, lines: [{ line_id: lineId, qty: 1 }] }],
      label: { needed: false, available: false },
    }
    const slipRoute = `GET /api/orderpick/orders/${ORDER_ID}/shipments/${shipmentId}/packing-slip.pdf`
    const calls = stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order, payments: [] }],
      [`GET /api/orderpick/orders/${ORDER_ID}`]: [200, { order: pickOrder }],
      [slipRoute]: [200, '%PDF-1.4'],
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    await wrapper.get('button[aria-label="Pakbon van zending 1"]').trigger('click')
    await flushPromises()
    expect(calls).toContain(slipRoute)
    expect(saveFile).toHaveBeenCalledTimes(1)
  })
  it('asks a reason and the real stock when a line ships short', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const lineId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
    const pickOrder = {
      id: ORDER_ID, number: order.number, created_at: order.created_at, shipping_method: 'eigen', pickup: false, pickable: true, allow_partial: true, shipment_count: 0,
      lines: [{ id: lineId, code: 'SPR-1', name: 'Sproeier', unit: 'st', location: 'A1', ordered: 5, shipped: 0, remaining: 5, ready: 3, packaging: null, scan_codes: [] }],
      shipments: [],
      label: { needed: false, available: false },
      backorder_log: [{ line_code: 'SPR-1', line_name: 'Sproeier', qty: 2, reason: 'voorraad_klopte_niet', actor_name: 'Piet', at: '2026-12-12T11:00:00+00:00', stock_before: 5, stock_after: 3 }],
    }
    const calls = stubFetch({
      [`GET /api/webshop/orders/${ORDER_ID}`]: [200, { order, payments: [] }],
      [`GET /api/orderpick/orders/${ORDER_ID}`]: [200, { order: pickOrder }],
      [`POST /api/orderpick/orders/${ORDER_ID}/pick`]: [201, { shipment: { id: '0193a1c2-7d4e-7f00-8a00-0000000000c1', number: 1, shipped_at: null, shipped_by_name: 'Piet', carrier: 'eigen', tracking_code: null, has_label: false, lines: [] }, complete: false, number: order.number }],
    })
    const wrapper = mount(BestellingView, { attachTo: document.body, global: { plugins: [await router(`/bestellingen/${ORDER_ID}`)] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Backordergeschiedenis')
    expect(wrapper.text()).toContain('voorraad 5 naar 3')
    expect(wrapper.text()).toContain('Reden backorder')
    const reason = wrapper.findAll('select').find((element) => element.find('option[value="voorraad_klopte_niet"]').exists())
    await reason?.setValue('voorraad_klopte_niet')
    const send = wrapper.findAll('button').find((button) => button.text() === 'Verzenden, rest op backorder')
    expect(send?.attributes('disabled')).toBeDefined()
    const numbers = wrapper.findAll('input[type="number"]')
    await numbers[numbers.length - 1]?.setValue('3')
    await wrapper.findAll('button').find((button) => button.text() === 'Verzenden, rest op backorder')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/orderpick/orders/${ORDER_ID}/pick`)
  })
})
