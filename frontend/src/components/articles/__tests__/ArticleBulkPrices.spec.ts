import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleBulkPrices from '../ArticleBulkPrices.vue'

const ids = ['0193a1c2-7d4e-7f00-8a00-0000000000d1']
const preview = {
  changing: 1,
  skipped: 0,
  unknown: 0,
  rows: [{ id: ids[0], code: 'A-1', name: 'Artikel', before: { cost: 1000, sale: 2000, factor: null }, after: { cost: 1000, sale: 2200, factor: null }, skip: null }],
  deviating: { common: null, items: [] },
}

describe('ArticleBulkPrices', () => {
  beforeEach(() => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('needs a choice before it checks', () => {
    const wrapper = mount(ArticleBulkPrices, { props: { ids, open: true }, attachTo: document.body })
    const check = wrapper.findAll('button').find((candidate) => candidate.text() === 'Controleren')
    expect(check?.attributes('disabled')).toBeDefined()
  })

  it('checks first, shows old and new and only then applies', async () => {
    const calls = stubFetch({
      'POST /api/articles/bulk-prices/preview': [200, preview],
      'POST /api/articles/bulk-prices': [200, { done: 1, skipped: 0 }],
    })
    const wrapper = mount(ArticleBulkPrices, { props: { ids, open: true }, attachTo: document.body })
    const modes = wrapper.findAll('select')
    await modes[1]?.setValue('raise')
    await wrapper.find('input').setValue('10')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(calls).toEqual(['POST /api/articles/bulk-prices/preview'])
    expect(wrapper.text()).toContain('1 artikel verandert')
    expect(wrapper.text()).toContain('22,00')
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Doorvoeren')?.trigger('click')
    await flushPromises()
    expect(calls).toEqual(['POST /api/articles/bulk-prices/preview', 'POST /api/articles/bulk-prices'])
    expect(wrapper.emitted('done')?.[0]).toEqual(['1 artikel aangepast.'])
  })

  it('refuses a sale price and a factor together', async () => {
    const calls = stubFetch({})
    const wrapper = mount(ArticleBulkPrices, { props: { ids, open: true }, attachTo: document.body })
    const modes = wrapper.findAll('select')
    await modes[1]?.setValue('set')
    await modes[2]?.setValue('set')
    for (const input of wrapper.findAll('input')) await input.setValue('2')
    await wrapper.find('form').trigger('submit')
    expect(wrapper.text()).toContain('Kies óf een verkoopprijs óf een factor')
    expect(calls).toEqual([])
  })
})
