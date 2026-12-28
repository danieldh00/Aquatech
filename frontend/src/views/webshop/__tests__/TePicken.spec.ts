import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import TePickenView from '../TePickenView.vue'

const READY = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const WAITING = '0193a1c2-7d4e-7f00-8a00-0000000000b2'
const DROPSHIP = '0193a1c2-7d4e-7f00-8a00-0000000000b3'

function item(id: string, number: string, fields: Record<string, unknown> = {}): Record<string, unknown> {
  return {
    id, number, created_at: '2026-12-12T10:00:00+00:00', shipping_method: 'dpd', pickup: false, line_count: 1, pieces: 2, ready_pieces: 2,
    waiting_for_stock: false, had_shipments: false, slip_printed_at: null, dropshipping: false, ...fields,
  }
}

async function router() {
  const empty = { render: () => null }
  const instance = createRouter({
    history: createMemoryHistory(),
    routes: ['orders', 'to-pick', 'webshop-backorders', 'returns', 'webshop-report', 'webshop-search-misses', 'webshop-funnel', 'orderpick', 'order'].map((name) => ({ path: `/${name}${name === 'order' ? '/:id' : ''}`, name, component: empty })),
  })
  await instance.push('/to-pick')
  await instance.isReady()
  return instance
}

describe('Te picken packing slips', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:slips' }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('selects the ready orders, makes one PDF and marks them printed', async () => {
    const calls = stubFetch({
      'GET /api/orderpick/orders': [200, { data: [item(READY, 'WEB-1'), item(WAITING, 'WEB-2', { waiting_for_stock: true, ready_pieces: 0 }), item(DROPSHIP, 'WEB-3', { dropshipping: true })], truncated: false }],
      'POST /api/orderpick/packing-slips': [200, 'PDF'],
    })
    const wrapper = mount(TePickenView, { attachTo: document.body, global: { plugins: [await router()] } })
    await flushPromises()
    const boxes = wrapper.findAll('input[type="checkbox"]')
    expect(boxes.map((box) => (box.element as HTMLInputElement).disabled)).toEqual([false, true, true])
    expect(wrapper.text()).toContain('Dropshipping')

    await wrapper.findAll('button').find((button) => button.text() === 'Alle klare kiezen')?.trigger('click')
    expect((boxes[0]?.element as HTMLInputElement).checked).toBe(true)
    expect(wrapper.text()).toContain('Afdrukken (1)')
    expect(calls).not.toContain('POST /api/orderpick/packing-slips')
    expect(wrapper.text()).not.toContain('Pakbon afgedrukt')

    await wrapper.findAll('button').find((button) => button.text() === 'Afdrukken (1)')?.trigger('click')
    await flushPromises()
    expect(calls.sent('POST /api/orderpick/packing-slips')).toEqual({ ids: [READY] })
    expect(wrapper.get('a[download]').text()).toBe('Pakbonnen openen')
    expect(wrapper.findAll('tbody tr').map((row) => row.text().includes('Pakbon afgedrukt'))).toEqual([true, false, false])
  })
})
