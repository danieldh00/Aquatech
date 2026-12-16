import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticlePriceHistory from '../ArticlePriceHistory.vue'
import type { Article } from '@/api/articles'

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000f0001'
const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000f0002'
const article = { id: articleId, suppliers: [{ supplier_id: supplierId, supplier_name: 'Bosta' }] } as unknown as Article
const row = (id: string, source: string, effectiveOn: string, cents: number, fileName = '') => ({
  id, supplier_name: 'Bosta', source, file_name: fileName, effective_on: effectiveOn, gross_price_cents: null, discount_pct: null, cost_price_cents: cents,
})
const historyPath = `GET /api/purchasing/articles/${articleId}/price-history`

describe('ArticlePriceHistory', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows earlier prices and what waits', async () => {
    stubFetch({
      [historyPath]: [200, {
        history: [row('0193a1c2-7d4e-7f00-8a00-0000000f0101', 'prijslijst', '2027-03-01', 1200, 'lijst.xlsx')],
        pending: [row('0193a1c2-7d4e-7f00-8a00-0000000f0102', 'ingepland', '2027-04-01', 1500)],
      }],
    })
    const wrapper = mount(ArticlePriceHistory, { props: { article }, attachTo: document.body })
    await flushPromises()

    expect(wrapper.text()).toContain('Prijslijst lijst.xlsx')
    expect(wrapper.text()).toContain('Ingepland')
    expect(wrapper.text()).toMatch(/€\s15,00/)
  })

  it('adds a dated price and reloads the history', async () => {
    const calls = stubFetch({
      [historyPath]: [200, { history: [], pending: [] }],
      [`POST /api/purchasing/articles/${articleId}/prices`]: [201, { result: 'ingepland', effective_on: '2027-04-01' }],
    })
    const wrapper = mount(ArticlePriceHistory, { props: { article }, attachTo: document.body })
    await flushPromises()

    await wrapper.get('button[type="submit"]').trigger('submit')
    expect(wrapper.text()).toContain('Kies een leverancier.')

    await wrapper.get('select[aria-label="Leverancier"]').setValue(supplierId)
    await wrapper.get('input[aria-label="Nieuwe inkoopprijs"]').setValue('15,00')
    await wrapper.get('input[aria-label="Ingangsdatum"]').setValue('2027-04-01')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls.filter((call) => call.startsWith('POST'))).toHaveLength(1)
    expect(calls.filter((call) => call === historyPath)).toHaveLength(2)
    expect(wrapper.text()).toContain('De prijs gaat in op')
    expect(wrapper.emitted('added')).toHaveLength(1)
  })
})
