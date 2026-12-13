import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { routeFetcher, type Routes } from '@/__tests__/fake-api'

import SupplierDiscountRules from '../SupplierDiscountRules.vue'

const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const categoryId = '0193a1c2-7d4e-7f00-8a00-0000000e0201'
const rulesUrl = `/api/purchasing/suppliers/${supplierId}/discount-rules`
const catalogue = {
  categories: [{ id: categoryId, parent_id: null, level: 1, name: 'Sproeiers', sort: 0, price_factor: null, archived: false, article_count: 0 }],
  brands: [],
  kinds: [],
  units: [],
  suppliers: [],
  vat_rates: [21],
  kpis: { articles: 0, article_groups: 0, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: null, rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}

describe('SupplierDiscountRules', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the rules and sends category and article rules as a whole', async () => {
    let body: unknown = null
    const routes: Routes = {
      [`GET ${rulesUrl}`]: [200, { default_discount_pct: '15.00', rules: [{ article_id: null, category_id: categoryId, discount_pct: '30.00' }] }],
      'GET /api/articles/catalogue': [200, catalogue],
    }
    const answer = routeFetcher(routes)
    document.cookie = 'XSRF-TOKEN=test'
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT') {
        body = typeof init.body === 'string' ? JSON.parse(init.body) : null
        return Promise.resolve(new Response(JSON.stringify({ default_discount_pct: '15.00', rules: [] }), { status: 200 }))
      }
      return answer(input, init)
    })
    const wrapper = mount(SupplierDiscountRules, { props: { supplierId }, attachTo: document.body })
    await flushPromises()

    expect(wrapper.text()).toContain('(15,00%)')
    expect((wrapper.get('input[inputmode="decimal"]').element as HTMLInputElement).value).toBe('30,00')
    const add = wrapper.findAll('button').find((candidate) => candidate.text() === '+ Kortingsregel')
    await add?.trigger('click')
    const kinds = wrapper.findAll('select')
    await kinds[2]?.setValue('artikel')
    await wrapper.findAll('input[autocomplete="off"]')[1]?.setValue('KBI.20.12')
    await wrapper.findAll('input[inputmode="decimal"]')[1]?.setValue('12,5')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(body).toEqual({
      rules: [
        { category_id: categoryId, discount_pct: '30.00' },
        { article_code: 'KBI.20.12', discount_pct: '12.5' },
      ],
    })
    expect(wrapper.text()).toContain('De kortingen zijn opgeslagen.')
  })
})
