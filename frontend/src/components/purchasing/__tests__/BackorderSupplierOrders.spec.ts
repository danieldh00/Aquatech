import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch } from '@/__tests__/fake-api'
import { orderDetail } from '@/__tests__/purchasing-fixtures'

import BackorderSupplierOrders from '../BackorderSupplierOrders.vue'

/** Melding: TAK-0094. Supplier orders for customer orders in the Backorders tab, with status and filters. */

const webOrderId = '0193a1c2-7d4e-7f00-8a00-0000000f0101'
const base = { origin: 'klantorder', web_order_id: webOrderId, web_order_number: 'W-1', parcels: [], mail_sent_at: null, mail_sent_to: '' }
const concept = { ...orderDetail({ ...base, status: 'concept', number: 'IO-1' }), web_order_number: 'W-1' }
const traced = { ...orderDetail({ ...base, status: 'besteld', number: 'IO-2', parcels: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000f0301', source: 'intern', url: '', number: 'JVGL123', carrier: '', carrier_name: '', followed: true, status: 'bezorging', detail: '', status_at: null, expected_on: null, manual_status: null, manual_expected_on: null, checked_at: null, error: '', created_at: null }], supplier: { id: '0193a1c2-7d4e-7f00-8a00-0000000f0009', name: 'Andere BV' } }), web_order_number: 'W-1' }

function mountBlock() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      { path: '/inkooporders/:id', name: 'purchase-order', component: { template: '<div />' } },
      { path: '/bestellingen/:id', name: 'order', component: { template: '<div />' } },
    ],
  })
  return mount(BackorderSupplierOrders, { global: { plugins: [router] } })
}

describe('BackorderSupplierOrders', () => {
  afterEach(() => { vi.unstubAllGlobals() })

  it('lists the orders with a status and filters on status and supplier', async () => {
    stubFetch({ 'GET /api/purchasing/customer-orders': [200, { items: [concept, traced] }] })
    const wrapper = mountBlock()
    await flushPromises()
    expect(wrapper.text()).toContain('IO-1')
    expect(wrapper.text()).toContain('IO-2')
    expect(wrapper.text()).toContain('Concept')
    expect(wrapper.text()).toContain('Wordt bezorgd')

    await wrapper.find('select[aria-label="Filter op status"]').setValue('track')
    expect(wrapper.text()).not.toContain('IO-1')
    expect(wrapper.text()).toContain('IO-2')

    await wrapper.find('select[aria-label="Filter op status"]').setValue('')
    await wrapper.find('select[aria-label="Filter op leverancier"]').setValue('Andere BV')
    expect(wrapper.text()).not.toContain('IO-1')
    expect(wrapper.text()).toContain('IO-2')
  })
})
