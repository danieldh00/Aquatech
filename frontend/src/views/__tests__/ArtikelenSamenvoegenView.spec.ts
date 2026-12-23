import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import ArtikelenSamenvoegenView from '../ArtikelenSamenvoegenView.vue'

const firstId = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const secondId = '0193a1c2-7d4e-7f00-8a00-0000000000a2'
const groupId = '0193a1c2-7d4e-7f00-8a00-0000000000b1'

const suggestion = {
  attribute_name: 'Maat',
  name: 'PE-buis',
  code: 'PEB',
  items: [
    { id: firstId, code: 'PEB-16', name: 'PE-buis 16 mm', value: '16 mm' },
    { id: secondId, code: 'PEB-20', name: 'PE-buis 20 mm', value: '20 mm' },
  ],
}

async function mountWith(routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      { path: '/artikelen/artikel/:id', name: 'article', component: { template: '<div />' } },
    ],
  })
  await router.push('/')
  const wrapper = mount(ArtikelenSamenvoegenView, { global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls }
}

describe('ArtikelenSamenvoegenView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows a message without proposals', async () => {
    const { wrapper } = await mountWith({ 'GET /api/articles/merge-suggestions': [200, { data: [], max_group_size: 30 }] })
    expect(wrapper.text()).toContain('Geen voorstellen')
  })

  it('merges a proposal with the chosen articles and links to the new group', async () => {
    const { wrapper, calls } = await mountWith({
      'GET /api/articles/merge-suggestions': [200, { data: [suggestion], max_group_size: 30 }],
      'POST /api/articles/merge': [201, { id: groupId, code: 'PEB' }],
    })
    expect(wrapper.text()).toContain('PE-buis (2 artikelen)')
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Samenvoegen')
    await button?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/merge')
    expect(wrapper.text()).toContain('Samengevoegd tot artikelgroep')
  })

  it('needs at least two articles', async () => {
    const { wrapper, calls } = await mountWith({ 'GET /api/articles/merge-suggestions': [200, { data: [suggestion], max_group_size: 30 }] })
    await wrapper.findAll('input[type="checkbox"]')[0]?.setValue(false)
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Samenvoegen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Kies minstens twee artikelen')
    expect(calls).not.toContain('POST /api/articles/merge')
  })

  it('puts a group together by hand from searched loose articles (TAK-0081, TAK-0143)', async () => {
    const loose = (id: string, code: string, name: string) => ({
      id, code, name, unit: 'st', ean: null, category_id: null, sub_group_id: null, is_group: false, group_id: null, sub_items_count: 0,
      cost_price_cents: 100, sale_price_cents: 250, price_mode: 'vast', archived: false,
    })
    const bodies: unknown[] = []
    const calls = stubFetch({
      'GET /api/articles/merge-suggestions': [200, { data: [], max_group_size: 30 }],
      'GET /api/articles?q=druppel&pick=los&page=1&per_page=25': [200, { data: [loose(firstId, 'DR-1', 'Druppelaar 1 l'), loose(secondId, 'DR-2', 'Druppelaar 2 l')], total: 2, page: 1, per_page: 25 }],
      'POST /api/articles/merge': [201, { id: groupId, code: 'DR' }],
    })
    const fetchStub = globalThis.fetch
    vi.stubGlobal('fetch', (input: string, init?: RequestInit) => {
      if (init?.method === 'POST') bodies.push(JSON.parse(init.body as string))
      return fetchStub(input, init)
    })
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<div />' } }, { path: '/artikelen/artikel/:id', name: 'article', component: { template: '<div />' } }] })
    await router.push('/')
    const wrapper = mount(ArtikelenSamenvoegenView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Zelf samenstellen')
    expect(wrapper.findAll('button').some((candidate) => candidate.text() === 'Samenvoegen')).toBe(false)

    for (const code of ['DR-1', 'DR-2']) {
      await wrapper.find('.picker input').setValue('druppel')
      await wrapper.findAll('button').find((candidate) => candidate.text() === 'Zoeken')?.trigger('click')
      await flushPromises()
      await wrapper.findAll('.picker__results button').find((candidate) => candidate.text().includes(code))?.trigger('click')
      await flushPromises()
    }
    const inputs = wrapper.findAll('.row input')
    await inputs[0]?.setValue('DR')
    await inputs[1]?.setValue('Druppelaar')
    await wrapper.find('input[aria-label="Waarde van DR-1"]').setValue('1 l')
    await wrapper.find('input[aria-label="Waarde van DR-2"]').setValue('2 l')
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Samenvoegen')?.trigger('click')
    await flushPromises()

    expect(calls).toContain('POST /api/articles/merge')
    expect(bodies).toEqual([{ ids: [firstId, secondId], code: 'DR', name: 'Druppelaar', attribute_name: 'Maat', values: { [firstId]: '1 l', [secondId]: '2 l' } }])
    expect(wrapper.text()).toContain('Samengevoegd tot artikelgroep')
  })
})
