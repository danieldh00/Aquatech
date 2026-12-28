import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn, stubFetch } from '@/__tests__/fake-api'

import OrderpickView from '../OrderpickView.vue'

afterEach(() => {
  vi.unstubAllGlobals()
  localStorage.clear()
})

/** Melding: TAK-0530. */
it('shows which orders a colleague is picking', async () => {
  await signIn()
  const order = (last: string, fields: Record<string, unknown>) => ({
    id: `11111111-1111-4111-8111-11111111111${last}`, number: `W-${last}`, created_at: '2026-12-23T10:00:00Z', shipping_method: 'dpd', pickup: false, line_count: 1, pieces: 2, ready_pieces: 2,
    waiting_for_stock: false, had_shipments: false, slip_printed_at: null, dropshipping: false, ...fields,
  })
  stubFetch({ 'GET /api/orderpick/orders': [200, { data: [order('1', { picking: 'in_picking', picking_by: 'Piet' }), order('2', { picking: 'none', picking_by: null })], truncated: false }] })
  const page = { template: '<div />' }
  const router = createRouter({ history: createMemoryHistory(), routes: ['orderpick', 'orderpick-receive', 'orderpick-count', 'orderpick-order'].map((name) => ({ path: `/${name}${name === 'orderpick-order' ? '/:id' : ''}`, name, component: page })) })
  const wrapper = mount(OrderpickView, { global: { plugins: [router] } })
  await flushPromises()
  const rows = wrapper.findAll('.op-order').map((row) => row.text())
  expect(rows[0]).toMatch(/Collega: Piet.*In picking/s)
  expect(rows[1]).toContain('Klaar')
  wrapper.unmount()
})
