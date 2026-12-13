import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import PendingPriceChanges from '../PendingPriceChanges.vue'

const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const changeId = '0193a1c2-7d4e-7f00-8a00-0000000e0301'
const change = {
  id: changeId, supplier_id: supplierId, supplier_name: 'Bosta', article_id: '0193a1c2-7d4e-7f00-8a00-0000000e0302', code: 'A-1', name: 'Artikel',
  effective_on: '2027-04-01', gross_price_cents: null, discount_pct: null, cost_price_cents: 1200, current_cost_price_cents: 1000,
}

describe('PendingPriceChanges', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists waiting prices and cancels one', async () => {
    const calls = stubFetch({
      [`GET /api/purchasing/price-changes?supplier_id=${supplierId}`]: [200, { changes: [change] }],
      [`DELETE /api/purchasing/price-changes/${changeId}`]: [204],
    })
    const wrapper = mount(PendingPriceChanges, { props: { supplierId }, attachTo: document.body })
    await flushPromises()

    expect(wrapper.text()).toContain('Klaargezette prijzen (1)')
    expect(wrapper.text()).toMatch(/10,00 → €\s12,00/)
    await wrapper.get('button[aria-label="Klaargezette prijs van A-1 schrappen"]').trigger('click')
    await flushPromises()

    expect(calls).toContain(`DELETE /api/purchasing/price-changes/${changeId}`)
    expect(wrapper.text()).not.toContain('Klaargezette prijzen')
  })

  it('shows nothing without waiting prices', async () => {
    stubFetch({ [`GET /api/purchasing/price-changes?supplier_id=${supplierId}`]: [200, { changes: [] }] })
    const wrapper = mount(PendingPriceChanges, { props: { supplierId }, attachTo: document.body })
    await flushPromises()

    expect(wrapper.text()).toBe('')
  })
})
