import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch } from '@/__tests__/fake-api'

import OrderTimelineCard from '../OrderTimelineCard.vue'
import SupplierLogbook from '../SupplierLogbook.vue'

/** Melding: TAK-0036. The logbook of a supplier and the dates and logbook of a purchase order on the pc. */

const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000f0009'
const orderId = '0193a1c2-7d4e-7f00-8a00-0000000f0101'
const line = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000f0201', kind: 'datums', topic: '', channel: '', body: 'Klaar op 18/12',
  changes: [{ field: 'ready_on', from: '2026-12-12', to: '2026-12-18' }], occurred_at: '2026-12-16T10:15:00+01:00', by: 'Kees', photo_id: null,
}

function router() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      { path: '/inkooporders/:id', name: 'purchase-order', component: { template: '<div />' } },
    ],
  })
}

describe('SupplierLogbook', () => {
  afterEach(() => { vi.unstubAllGlobals() })

  it('shows every line with a link to its order and a supplier-only line without one', async () => {
    stubFetch({
      [`GET /api/purchasing/suppliers/${supplierId}/logbook`]: [200, {
        supplier_id: supplierId,
        events: [
          { ...line, id: '0193a1c2-7d4e-7f00-8a00-0000000f0202', kind: 'gesprek', topic: 'prijs', channel: 'whatsapp', body: 'Nieuwe prijslijst', changes: [], order_id: null, order_number: '' },
          { ...line, order_id: orderId, order_number: 'IO2026-0001' },
        ],
      }],
    })
    const wrapper = mount(SupplierLogbook, { props: { supplierId }, global: { plugins: [router()] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Gesprek · Prijs · WhatsApp')
    expect(wrapper.text()).toContain('Gereed: 18 dec 2026 (was 12 dec 2026)')
    const links = wrapper.findAll('a')
    expect(links).toHaveLength(1)
    expect(links[0]?.text()).toBe('IO2026-0001')
    expect(links[0]?.attributes('href')).toBe(`/inkooporders/${orderId}`)
  })
})

describe('OrderTimelineCard', () => {
  afterEach(() => { vi.unstubAllGlobals() })

  it('shows the dates, the milestone and the logbook, read only', async () => {
    stubFetch({
      [`GET /api/purchasing/orders/${orderId}/timeline`]: [200, {
        order_id: orderId, status: 'besteld', milestone: 'gereed',
        dates: { confirmed_on: null, ready_on: '2026-12-18', shipped_on: null, expected_on: null },
        events: [line],
      }],
      [`GET /api/purchasing/orders/${orderId}/photos`]: [200, { data: [], max: 50, kinds: { pakbon: 'Pakbon' } }],
    })
    const wrapper = mount(OrderTimelineCard, { props: { orderId }, global: { plugins: [router()] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Datums en logboek')
    expect(wrapper.text()).toContain('18 dec 2026')
    expect(wrapper.text()).toContain('Klaar op 18/12')
    expect(wrapper.findAll('button')).toHaveLength(0)
  })
})
