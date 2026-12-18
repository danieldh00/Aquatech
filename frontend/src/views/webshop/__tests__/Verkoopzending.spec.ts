import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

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
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights, 'voorraad'] }] }))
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

  it('refuses to start without an order or quote', async () => {
    stubFetch({})
    const router = makeRouter()
    await router.push('/zendingen/nieuw?soort=verkoop')
    const wrapper = mount(VerkoopzendingView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Maak een zending vanuit een bestelling.')
  })
})
