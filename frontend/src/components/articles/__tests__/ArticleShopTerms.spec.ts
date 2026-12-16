import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { promoLabel } from '@/api/articleTerms'
import { stubFetch } from '@/__tests__/fake-api'

import ArticleShopTerms from '../ArticleShopTerms.vue'

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000a0001'
const terms = (extra: Record<string, unknown> = {}) => ({
  article_id: articleId,
  published: false,
  promo: null,
  pack_size: 1,
  min_qty: 1,
  price_tiers: [{ min_qty: 10, discount_bp: 500 }],
  ...extra,
})

describe('ArticleShopTerms', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('saves a lowering of 20% with an end date and keeps the price tiers', async () => {
    const saved = terms({ published: true, promo: { kind: 'pct', value: -2000, from: null, until: '2026-07-31', status: 'actief' } })
    const calls = stubFetch({
      [`GET /api/webshop/articles/${articleId}/terms`]: [200, terms()],
      [`PUT /api/webshop/articles/${articleId}/terms`]: [200, saved],
    })
    const bodies: unknown[] = []
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body))
      return realFetch(input, init)
    })
    const wrapper = mount(ArticleShopTerms, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    await wrapper.get('input[type="checkbox"]').setValue(true)
    const inputs = wrapper.findAll('input:not([type="checkbox"])')
    await inputs[0]?.setValue('  Hunter ')
    await inputs[1]?.setValue('Sproeier voor de tuin')
    await inputs[2]?.setValue('Beregen je gazon')
    await inputs[3]?.setValue('presflo, drukschakelaar')
    await inputs[6]?.setValue('20')
    await inputs[8]?.setValue('2026-07-31')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT /api/webshop/articles/${articleId}/terms`)
    expect(bodies[0]).toEqual({
      published: true,
      brand: 'Hunter',
      seo_title: 'Sproeier voor de tuin',
      seo_description: 'Beregen je gazon',
      keywords: 'presflo, drukschakelaar',
      promo: { kind: 'pct', value: -2000, from: null, until: '2026-07-31' },
      pack_size: 1,
      min_qty: 1,
      price_tiers: [{ min_qty: 10, discount_bp: 500 }],
    })
    expect(wrapper.text()).toContain('actief')
    expect(wrapper.text()).toContain('De webshopinstellingen zijn opgeslagen.')
  })

  it('refuses an unreadable value and clears the promo', async () => {
    const calls = stubFetch({
      [`GET /api/webshop/articles/${articleId}/terms`]: [200, terms({ promo: { kind: 'amount', value: 250, from: '2026-08-01', until: null, status: 'gepland' } })],
    })
    const wrapper = mount(ArticleShopTerms, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    const value = wrapper.findAll('input:not([type="checkbox"])')[6]
    expect((value?.element as HTMLInputElement).value).toBe('2,50')
    expect((wrapper.findAll('select')[0]?.element as HTMLSelectElement).value).toBe('omhoog')
    await value?.setValue('abc')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Vul een getal groter dan 0 in')
    expect(calls.filter((call) => call.startsWith('PUT'))).toHaveLength(0)
    await wrapper.findAll('button').find((button) => button.text() === 'Aanpassing weghalen')?.trigger('click')
    expect((wrapper.findAll('input:not([type="checkbox"])')[6]?.element as HTMLInputElement).value).toBe('')
  })

  it('shows the brand and search texts the server sent', async () => {
    stubFetch({ [`GET /api/webshop/articles/${articleId}/terms`]: [200, terms({ brand: 'Rain Bird', seo_title: 'Titel', seo_description: 'Tekst' })] })
    const wrapper = mount(ArticleShopTerms, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    const fields = wrapper.findAll('input:not([type="checkbox"])').map((input) => (input.element as HTMLInputElement).value)
    expect(fields.slice(0, 3)).toEqual(['Rain Bird', 'Titel', 'Tekst'])
  })

  it('labels the promo for the list', () => {
    expect(promoLabel({ lowered: true, status: 'actief' })).toBe('Actie actief')
    expect(promoLabel({ lowered: false, status: 'gepland' })).toBe('Aanpassing gepland')
    expect(promoLabel({ lowered: true, status: 'verlopen' })).toBe('')
    expect(promoLabel(null)).toBe('')
  })
})
