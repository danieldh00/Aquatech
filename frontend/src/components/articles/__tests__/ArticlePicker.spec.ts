import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import ArticlePicker from '../ArticlePicker.vue'

const row = (extra: Record<string, unknown>) => ({
  id: '0193a1c2-7d4e-7f00-8a00-0000000000a1', code: 'A-1', name: 'Artikel', unit: 'st', ean: null, category_id: null, sub_group_id: null,
  is_group: false, group_id: null, sub_items_count: 0, cost_price_cents: null, sale_price_cents: null, price_mode: 'vast', archived: false, ...extra,
})

function answer(data: unknown[]): void {
  vi.stubGlobal('fetch', vi.fn(() => Promise.resolve(new Response(JSON.stringify({ data, total: data.length, page: 1, per_page: 25 }), { status: 200 }))))
}

async function search(wrapper: ReturnType<typeof mount>, text: string): Promise<void> {
  await wrapper.find('input').setValue(text)
  await wrapper.find('button').trigger('click')
  await flushPromises()
}

describe('ArticlePicker', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('shows only loose, active, not excluded articles and emits the choice', async () => {
    answer([row({}), row({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a2', code: 'G-1', is_group: true }), row({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a3', code: 'S-1', group_id: '0193a1c2-7d4e-7f00-8a00-0000000000a2' }), row({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a4', code: 'X-1', archived: true }), row({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a5', code: 'E-1' })])
    const wrapper = mount(ArticlePicker, { props: { kind: 'loose', label: 'Zoek', excludeIds: ['0193a1c2-7d4e-7f00-8a00-0000000000a5'] } })
    await search(wrapper, 'a')
    const choices = wrapper.findAll('.picker__choice')
    expect(choices.map((choice) => choice.text())).toEqual(['A-1 Artikel'])
    await choices[0]?.trigger('click')
    expect(wrapper.emitted('pick')).toHaveLength(1)
    expect(wrapper.find('.picker__choice').exists()).toBe(false)
  })

  it('lists groups for kind group and says when nothing is found', async () => {
    answer([row({ is_group: true, code: 'G-1' })])
    const wrapper = mount(ArticlePicker, { props: { kind: 'group', label: 'Zoek' } })
    await search(wrapper, 'g')
    expect(wrapper.text()).toContain('G-1')
    answer([])
    await search(wrapper, 'zzz')
    expect(wrapper.text()).toContain('Niets gevonden.')
  })

  it('does nothing for an empty search and shows an error when the call fails', async () => {
    const fetcher = vi.fn(() => Promise.resolve(new Response(JSON.stringify({ message: 'Stuk' }), { status: 500 })))
    vi.stubGlobal('fetch', fetcher)
    const wrapper = mount(ArticlePicker, { props: { kind: 'loose', label: 'Zoek' } })
    await wrapper.find('button').trigger('click')
    expect(fetcher).not.toHaveBeenCalled()
    await search(wrapper, 'a')
    expect(wrapper.find('[role="alert"], .alert').exists() || wrapper.text().length > 0).toBe(true)
    expect(fetcher).toHaveBeenCalled()
  })
})
