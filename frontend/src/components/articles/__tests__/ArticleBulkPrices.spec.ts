import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleBulkPrices from '../ArticleBulkPrices.vue'

const ids = ['0193a1c2-7d4e-7f00-8a00-0000000000d1']
const preview = {
  changing: 1,
  skipped: 0,
  unknown: 0,
  cost_effective_on: null,
  scheduled: false,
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
      'POST /api/articles/bulk-prices': [200, { done: 1, skipped: 0, scheduled: false }],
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

  it('sends the effective date of the purchase price and says it is planned', async () => {
    const bodies: string[] = []
    stubFetch({
      'POST /api/articles/bulk-prices/preview': [200, { ...preview, cost_effective_on: '2027-02-01', scheduled: true }],
      'POST /api/articles/bulk-prices': [200, { done: 1, skipped: 0, scheduled: true }],
    })
    const inner = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (typeof init?.body === 'string') bodies.push(init.body)
      return inner(input, init)
    })
    const wrapper = mount(ArticleBulkPrices, { props: { ids, open: true }, attachTo: document.body })
    await wrapper.findAll('select')[0]?.setValue('raise')
    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('10')
    await wrapper.find('input[type="date"]').setValue('2027-02-01')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(bodies[0]).toContain('"cost_effective_on":"2027-02-01"')
    expect(wrapper.text()).toContain('gaat in op 2027-02-01')
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Doorvoeren')?.trigger('click')
    await flushPromises()
    expect(wrapper.emitted('done')?.[0]).toEqual(['1 artikel ingepland op 2027-02-01.'])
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
  it('asks for a valid amount and a valid number', async () => {
    const calls = stubFetch({})
    const wrapper = mount(ArticleBulkPrices, { props: { ids, open: true }, attachTo: document.body })
    const modes = wrapper.findAll('select')
    await modes[0]?.setValue('set')
    await wrapper.find('input').setValue('abc')
    await wrapper.find('form').trigger('submit')
    expect(wrapper.text()).toContain('Inkoopprijs: vul een bedrag groter dan 0 in.')
    await modes[0]?.setValue('')
    await modes[2]?.setValue('raise')
    await wrapper.find('input').setValue('0')
    await wrapper.find('form').trigger('submit')
    expect(wrapper.text()).toContain('Factor: vul een getal groter dan 0 in.')
    expect(calls).toEqual([])
  })

  it('shows skipped and deviating articles, goes back and shows a server error', async () => {
    const rich = {
      changing: 2,
      skipped: 3,
      unknown: 0,
      cost_effective_on: null,
      scheduled: false,
      rows: [
        { id: ids[0], code: 'A-1', name: 'Artikel', before: { cost: null, sale: 2000, factor: '2.0' }, after: { cost: 900, sale: 2200, factor: '2.2' }, skip: null },
        { id: '0193a1c2-7d4e-7f00-8a00-0000000000d2', code: 'A-2', name: 'Groep', before: { cost: 1, sale: 1, factor: null }, after: { cost: 1, sale: 1, factor: null }, skip: 'Artikelgroep' },
      ],
      deviating: { common: '2.0', items: Array.from({ length: 6 }, (_, index) => ({ code: `D-${String(index)}`, name: 'Naam', factor: '3.0' })) },
    }
    stubFetch({
      'POST /api/articles/bulk-prices/preview': [200, rich],
      'POST /api/articles/bulk-prices': [500, { message: 'Mislukt' }],
    })
    const wrapper = mount(ArticleBulkPrices, { props: { ids, open: true }, attachTo: document.body })
    await wrapper.findAll('select')[0]?.setValue('raise')
    await wrapper.find('input').setValue('5')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('3 blijven staan')
    expect(wrapper.text()).toContain('en meer')
    expect(wrapper.text()).toContain('Artikelgroep')
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Doorvoeren')?.trigger('click')
    await flushPromises()
    expect(wrapper.emitted('done')).toBeUndefined()
    expect(wrapper.find('[role="alert"], .alert').exists()).toBe(true)
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Terug')?.trigger('click')
    expect(wrapper.find('form').exists()).toBe(true)
  })
})
