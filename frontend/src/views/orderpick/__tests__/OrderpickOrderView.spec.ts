import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn } from '@/__tests__/fake-api'
import { enqueueWork } from '@/offline/orderpick-offline'

import OrderpickOrderView from '../OrderpickOrderView.vue'
import { userId } from '../useOrderpickQueue'

const orderId = '11111111-1111-4111-8111-111111111111'
const lineId = '22222222-2222-4222-8222-222222222222'

afterEach(() => {
  vi.unstubAllGlobals()
  localStorage.clear()
})

/** Melding: TAK-0426. The page was opened again while a pick of this order still waited; it is sent from this page. */
it('shows an order as shipped once its waiting pick was sent from this page', async () => {
  await signIn()
  document.cookie = 'XSRF-TOKEN=test'
  let shipped = false
  const shipment = { id: '33333333-3333-4333-8333-333333333333', number: 1, shipped_at: null, shipped_by_name: '', carrier: 'dpd', tracking_code: null, has_label: false, lines: [{ line_id: lineId, qty: 1 }] }
  vi.stubGlobal('fetch', vi.fn((_url: string, init?: RequestInit) => {
    if (init?.method === 'POST') {
      shipped = true
      return Promise.resolve(new Response(JSON.stringify({ shipment, complete: true, number: 'W-1' })))
    }
    return Promise.resolve(new Response(JSON.stringify({ order: {
      id: orderId, number: 'W-1', created_at: '2026-12-23T10:00:00Z', shipping_method: 'dpd', pickup: false, pickable: !shipped, allow_partial: true, shipment_count: shipped ? 1 : 0,
      lines: [{ id: lineId, code: 'A', name: 'Artikel A', unit: 'st', location: 'A-01', ordered: 1, shipped: shipped ? 1 : 0, remaining: shipped ? 0 : 1, ready: shipped ? 0 : 1, packaging: null, scan_codes: [] }],
      shipments: shipped ? [shipment] : [], label: { needed: false, available: false },
    } })))
  }))
  enqueueWork(userId(), { kind: 'pick', clientId: 'client-0001', orderId, orderNumber: 'W-1', lines: [{ line_id: lineId, qty: 1 }], shipmentCount: 0, backorder: [], trackingCode: '', queuedAt: '2026-12-23T10:00:00Z' })
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/orderpick', name: 'orderpick', component: { template: '<div />' } }, { path: '/orderpick/:id', component: OrderpickOrderView }] })
  await router.push(`/orderpick/${orderId}`)
  const wrapper = mount(OrderpickOrderView, { global: { plugins: [router] } })
  await flushPromises()
  await flushPromises()

  expect(shipped).toBe(true)
  expect(wrapper.text()).not.toContain('Wacht op verbinding')
  expect(wrapper.text()).toContain('Deze bestelling staat niet (meer) klaar om te picken')
  wrapper.unmount()
})
