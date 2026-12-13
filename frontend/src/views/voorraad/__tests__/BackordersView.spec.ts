import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import BackordersView from '../BackordersView.vue'

const take = vi.hoisted(() => vi.fn())
vi.mock('@/api/orderpick', () => ({ backordersPreload: { take } }))

describe('BackordersView', () => {
  beforeEach(() => {
    take.mockReset()
  })

  it('toont de open regels met reden', async () => {
    take.mockResolvedValue({
      truncated: false,
      data: [{
        order_id: '11111111-1111-4111-8111-111111111111', order_number: 'B-1', ordered_at: '2026-12-01T10:00:00Z', code: 'SPR-1', name: 'Sproeier',
        unit: 'stuk', ordered: 5, shipped: 2, remaining: 3, ready: 0, reason: 'voorraad_klopte_niet', since: null,
      }],
    })
    const wrapper = mount(BackordersView)
    await flushPromises()
    expect(wrapper.text()).toContain('B-1')
    expect(wrapper.text()).toContain('Voorraad klopte niet')
  })

  it('meldt een lege lijst', async () => {
    take.mockResolvedValue({ truncated: false, data: [] })
    const wrapper = mount(BackordersView)
    await flushPromises()
    expect(wrapper.text()).toContain('Er zijn geen backorders.')
  })

  it('toont een fout', async () => {
    take.mockRejectedValue(new Error('x'))
    const wrapper = mount(BackordersView)
    await flushPromises()
    expect(wrapper.text()).toContain('konden niet worden geladen')
  })
})
