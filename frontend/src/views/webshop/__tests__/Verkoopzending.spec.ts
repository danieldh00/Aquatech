import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import VerkoopzendingView from '../VerkoopzendingView.vue'

const shipmentId = '0193a1c2-7d4e-7f00-8a00-0000000f0121'
const orderId = '0193a1c2-7d4e-7f00-8a00-0000000f0101'
const carrierId = '0193a1c2-7d4e-7f00-8a00-0000000f0140'
const quoteRequest = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000f0150', number: 'TO2026-0001', kind: 'prijsaanvraag', status: 'offerte_ontvangen', supplier_id: carrierId, supplier_name: 'Transport Westland',
  service: '2 europallets', amount_cents: 18500, invoiced_cents: null, pickup_location: '', pickup_times: '', delivery_to: '', delivery_times: '', notes: '', mail_sent_at: '2026-12-12T10:00:00+00:00', mail_sent_to: 'a@b.nl',
}
const detail = {
  id: shipmentId, number: 'ZV2026-0001', status: 'ingepland', transport_mode: 'transporteur', web_order_id: orderId, order_number: 'VO-1', quote_id: null, quote_number: null,
  customer_name: 'Jan Tuin', pickup_address: 'Magazijn', delivery_address: 'Dorpsstraat 1', contact_name: 'Jan', contact_phone: '', delivery_times: '', unload_tail_lift: true,
  unload_crane: false, unload_forklift: false, size_weight: '2 europallets', planned_on: '2026-12-17', window_from: '08:00', window_to: '12:00', tracking_url: '',
  mail_planned: true, mail_underway: true, mail_rescheduled: true, mail_delivered: true, delivered_at: null, notes: '',
  customer_mails: [{ moment: 'ingepland', enabled: true, sent_at: '2026-12-12T14:02:00+00:00' }, { moment: 'onderweg', enabled: true, sent_at: null }, { moment: 'datum_gewijzigd', enabled: true, sent_at: null }, { moment: 'afgeleverd', enabled: true, sent_at: null }],
  transport_orders: [quoteRequest],
  internal: { freight_cents: 18500, order_freight_cents: 18500, revenue_excl_cents: 432000, after_freight_cents: 413500, after_freight_pct: 95.7 },
}
const carriers = { data: [{ id: carrierId, name: 'Transport Westland', code: null, contact_name: null, email: null, phone: null, city: null, archived: false }], total: 1, page: 1, per_page: 200 }

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/zendingen/:id', name: 'shipment', component: VerkoopzendingView },
      { path: '/bestellingen/:id', name: 'order', component: { template: '<div />' } },
      { path: '/bestellingen', name: 'orders', component: { template: '<div />' } },
    ],
  })
}

describe('Verkoopzending', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the details, the internal freight and a convert button for an answered price request', async () => {
    stubFetch({
      [`GET /api/webshop/sales-shipments/${shipmentId}`]: [200, detail],
      'GET /api/suppliers?status=actief&per_page=200': [200, carriers],
    })
    const router = makeRouter()
    await router.push(`/zendingen/${shipmentId}?soort=verkoop`)
    const wrapper = mount(VerkoopzendingView, { global: { plugins: [router] } })
    await flushPromises()

    const text = wrapper.text()
    expect(text).toContain('ZV2026-0001')
    expect(text).toContain('Intern (nooit zichtbaar voor de klant)')
    expect(text).toContain('Omzet na vracht')
    expect(text).toContain('Prijs ontvangen')
    expect(text).toContain('Omzetten naar opdracht')
    expect(text).toContain('Status: Onderweg')
  })

  it('says that the mail to the carrier failed (Melding: TAK-0527)', async () => {
    const error = 'De mail naar a@b.nl is niet verstuurd.'
    stubFetch({
      [`GET /api/webshop/sales-shipments/${shipmentId}`]: [200, { ...detail, transport_orders: [{ ...quoteRequest, mail_sent_at: null, mail_error: error }] }],
      'GET /api/suppliers?status=actief&per_page=200': [200, carriers],
    })
    const router = makeRouter()
    await router.push(`/zendingen/${shipmentId}?soort=verkoop`)
    const wrapper = mount(VerkoopzendingView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain(error)
  })

  it('shows a dash, not "Nog geen prijs", for a freight price the user may not see', async () => {
    stubFetch({
      [`GET /api/webshop/sales-shipments/${shipmentId}`]: [200, { ...detail, transport_orders: [{ ...quoteRequest, amount_cents: undefined }] }],
      'GET /api/suppliers?status=actief&per_page=200': [200, carriers],
    })
    const router = makeRouter()
    await router.push(`/zendingen/${shipmentId}?soort=verkoop`)
    const wrapper = mount(VerkoopzendingView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.get('.transport-list .facts').text()).toContain('–')
    expect(wrapper.text()).not.toContain('Nog geen prijs')
  })

  it('refuses to start without an order or quote', async () => {
    stubFetch({})
    const router = makeRouter()
    await router.push('/zendingen/nieuw?soort=verkoop')
    const wrapper = mount(VerkoopzendingView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Maak een zending vanuit een bestelling.')
  })

  /** Opens a shipment page and records the bodies sent. */
  async function open(path: string, routes: Parameters<typeof stubFetch>[0]) {
    routes['GET /api/suppliers?status=actief&per_page=200'] = [200, carriers]
    const calls = stubFetch(routes)
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const router = makeRouter()
    await router.push(path)
    const wrapper = mount(VerkoopzendingView, { attachTo: document.body, global: { plugins: [router] } })
    await flushPromises()
    const values = () => wrapper.findAll('textarea, input').map((field) => (field.element as HTMLInputElement).value)
    const press = async (text: string) => {
      await wrapper.findAll('button').find((button) => button.text() === text)?.trigger('click')
      await flushPromises()
    }
    return { wrapper, calls, fetchSpy, values, press }
  }

  it('starts a new shipment with the addresses and contact of the order (Melding: TAK-0395)', async () => {
    const { values } = await open(`/zendingen/nieuw?soort=verkoop&order=${orderId}`, {
      [`GET /api/webshop/sales-shipments/defaults?web_order_id=${orderId}`]: [200, { pickup_address: 'Magazijn 1', delivery_address: 'Dorpsstraat 1', contact_name: 'Jan Tuin', contact_phone: '0612345678' }],
    })
    expect(values()).toEqual(expect.arrayContaining(['Magazijn 1', 'Dorpsstraat 1', 'Jan Tuin', '0612345678']))
  })

  it('says why a shipment of an order that was cancelled meanwhile is refused (Melding: TAK-0440)', async () => {
    const reason = 'Deze bestelling is geannuleerd; daar kun je geen zending voor maken.'
    const { wrapper, press } = await open(`/zendingen/nieuw?soort=verkoop&order=${orderId}`, {
      'POST /api/webshop/sales-shipments': [422, { message: reason, errors: { web_order_id: [reason] } }],
    })
    await press('Opslaan')
    expect(wrapper.text()).toContain(reason)
  })

  it('keeps typed delivery details when a transport order changes', async () => {
    const { wrapper, values, press } = await open(`/zendingen/${shipmentId}?soort=verkoop`, {
      [`GET /api/webshop/sales-shipments/${shipmentId}`]: [200, detail],
      [`PUT /api/purchasing/transport-orders/${quoteRequest.id}`]: [200, { ...detail, transport_orders: [{ ...quoteRequest, status: 'geannuleerd' }] }],
    })
    await wrapper.findAll('textarea')[1]?.setValue('Bouwplaats 3')
    await press('Annuleren')
    expect(wrapper.text()).toContain('Geannuleerd.')
    expect(values()).toContain('Bouwplaats 3')
  })

  it('asks before leaving with typed delivery details, and not right after saving (Melding: TAK-0529)', async () => {
    const restore = stubDialogMethods()
    const { wrapper, press } = await open(`/zendingen/${shipmentId}?soort=verkoop`, {
      [`GET /api/webshop/sales-shipments/${shipmentId}`]: [200, detail],
      [`PUT /api/webshop/sales-shipments/${shipmentId}`]: [200, { ...detail, delivery_address: 'Bouwplaats 3' }],
    })
    const router = wrapper.vm.$router
    await wrapper.findAll('textarea')[1]?.setValue('Bouwplaats 3')
    const leaving = router.push('/bestellingen')
    await flushPromises()
    expect(wrapper.text()).toContain('Je hebt niet-opgeslagen wijzigingen in: Zending')
    await press('Blijven')
    await leaving
    expect(router.currentRoute.value.path).toBe(`/zendingen/${shipmentId}`)
    await press('Opslaan')
    await router.push('/bestellingen')
    expect(router.currentRoute.value.path).toBe('/bestellingen')
    restore()
  })

  it('saves a typed price before the price request becomes the order', async () => {
    const convert = `POST /api/webshop/transport-orders/${quoteRequest.id}/convert`
    const put = `PUT /api/purchasing/transport-orders/${quoteRequest.id}`
    const { wrapper, calls, fetchSpy, press } = await open(`/zendingen/${shipmentId}?soort=verkoop`, {
      [`GET /api/webshop/sales-shipments/${shipmentId}`]: [200, detail], [convert]: [200, detail], [put]: [200, detail],
    })
    const price = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '185,00')
    for (const refused of ['geen bedrag', '0']) {
      await price?.setValue(refused)
      await press('Omzetten naar opdracht')
      expect(calls).not.toContain(put)
      expect(calls).not.toContain(convert)
    }

    await price?.setValue('210,00')
    await press('Omzetten naar opdracht')
    // Only the writes: the document chain is a lazy component and may read at any moment.
    expect(calls.filter((call) => !call.startsWith('GET '))).toEqual([put, convert])
    const body = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')?.[1]?.body
    expect(JSON.parse(body as string)).toEqual({ amount_cents: 21000 })
  })

  it('shows the cancelled status right after "Annuleren bij GO!" (Melding: TAK-0438)', async () => {
    const sent = { ...quoteRequest, kind: 'opdracht', status: 'verstuurd', carrier_booked: true, carrier_cancellable: true }
    const units = `/api/purchasing/transport-orders/${sent.id}/units`
    const go = `/api/purchasing/transport-orders/${sent.id}/go`
    const state = {
      go: true, ready: true, test: true, reference: '123456789012', registered_at: null, service: 'overnight', services: [], pickup_on: null, pickup_from: '13:00', pickup_to: '17:00',
      status: 'aangemeld', status_text: 'Aangemeld bij GO!', status_at: null, has_label: true, cancellable: true, tracking_url: null, defaults: null,
    }
    const shipmentRoute = `GET /api/webshop/sales-shipments/${shipmentId}`
    const routes: Record<string, [number, unknown]> = {
      [shipmentRoute]: [200, { ...detail, transport_orders: [sent] }],
      [`GET ${units}`]: [200, { transport_order_id: sent.id, units: [], limits: { max_girth_mm: null, max_length_mm: null, max_weight_grams: null, max_pallet_weight_grams: null }, warnings: [] }],
      [`GET ${go}`]: [200, state],
      [`POST ${go}/cancel`]: [200, { ...state, status: 'geannuleerd', status_text: 'Geannuleerd bij GO!', cancellable: false }],
    }
    const { wrapper, press } = await open(`/zendingen/${shipmentId}?soort=verkoop`, routes)
    await press('Zendingseenheden')
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('Annuleren bij GO!')
    }, 5000)
    const pill = () => wrapper.get('.transport-list .facts strong + *').text()
    expect(pill()).toBe('Verstuurd')

    routes[shipmentRoute] = [200, { ...detail, transport_orders: [{ ...sent, status: 'geannuleerd', carrier_booked: false, carrier_cancellable: false }] }]
    await press('Annuleren bij GO!')
    expect(pill()).toBe('Geannuleerd')
  })
})
