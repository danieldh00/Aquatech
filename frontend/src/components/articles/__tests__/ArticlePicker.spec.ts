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

  it('asks the server for the right kind, so the first 25 hits are never all of another kind (TAK-0391)', async () => {
    for (const [kind, pick] of [['group', 'groep'], ['loose', 'los'], ['any', 'artikel']] as const) {
      answer([])
      await search(mount(ArticlePicker, { props: { kind, label: 'Zoek' } }), 'koppeling')
      expect(vi.mocked(fetch).mock.calls[0]?.[0]).toEqual(expect.stringContaining(`pick=${pick}`))
    }
  })

  it('leaves out the excluded articles and emits the choice', async () => {
    answer([row({}), row({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a5', code: 'E-1' })])
    const wrapper = mount(ArticlePicker, { props: { kind: 'loose', label: 'Zoek', excludeIds: ['0193a1c2-7d4e-7f00-8a00-0000000000a5'] } })
    await search(wrapper, 'a')
    const choices = wrapper.findAll('.picker__choice')
    expect(choices.map((choice) => choice.text())).toEqual(['A-1 Artikel'])
    await choices[0]?.trigger('click')
    expect(wrapper.emitted('pick')).toHaveLength(1)
    expect(wrapper.find('.picker__choice').exists()).toBe(false)
  })

  it('adds several ticked results at once and keeps the search (TAK-0647)', async () => {
    const other = '0193a1c2-7d4e-7f00-8a00-0000000000a5'
    answer([row({}), row({ id: other, code: 'E-1' }), row({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a6', code: 'F-1' })])
    const wrapper = mount(ArticlePicker, { props: { kind: 'loose', label: 'Zoek', multiple: true } })
    await search(wrapper, 'a')
    const ticks = wrapper.findAll('input[type="checkbox"]')
    await ticks[0]?.setValue(true)
    await ticks[1]?.setValue(true)
    const add = wrapper.findAll('button').find((button) => button.text() === '2 toevoegen')
    await add?.trigger('click')
    const added = wrapper.emitted<[{ id: string; code: string }[]]>('pickMany')?.[0]?.[0] ?? []
    expect(added.map(({ code }) => code)).toEqual(['A-1', 'E-1'])
    await wrapper.setProps({ excludeIds: added.map(({ id }) => id) })
    expect(wrapper.findAll('.picker__choice').map((choice) => choice.text())).toEqual(['F-1 Artikel'])
    expect(wrapper.get<HTMLInputElement>('input.ui-input').element.value).toBe('a')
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
    expect(wrapper.text()).toContain('Er ging iets mis')
    expect(fetcher).toHaveBeenCalled()
  })
})
