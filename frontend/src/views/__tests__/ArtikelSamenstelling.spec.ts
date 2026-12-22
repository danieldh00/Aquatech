import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner } from '@/__tests__/fake-api'
import { cataloguePreload } from '@/api/articles'
import { refreshSession, resetSessionForTests } from '@/session'

import ArtikelView from '../ArtikelView.vue'

/** The composed product on the article screen (Melding: TAK-0373): the block, the amounts of the server and what is saved. */
const articleId = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const partId = '0193a1c2-7d4e-7f00-8a00-0000000000a2'
const otherId = '0193a1c2-7d4e-7f00-8a00-0000000000a3'

const catalogue = {
  categories: [], brands: [], kinds: [], units: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000e1', name: 'stuk' }], suppliers: [], vat_rates: [21],
  kpis: { articles: 2, article_groups: 0, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: '1.8000', rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}

const composition = {
  lines: [{
    article_id: partId, code: 'BUIS', name: 'Buis 25 mm', unit: 'm', quantity: '0.6', stock_managed: true, archived: false,
    cost_price_cents: 300, sale_price_cents: 600, sale_total_cents: 360,
  }],
  parts_cost_price_cents: 180, parts_sale_price_cents: 360, fixed_sale_price_cents: 2500, total_sale_price_cents: 2860,
}

function article(overrides: Record<string, unknown> = {}) {
  return {
    id: articleId, code: 'SET-1', name: 'Set', unit: 'stuk', ean: null, category_id: null, sub_group_id: null, is_group: false, group_id: null, sub_items_count: 0,
    cost_price_cents: 100, sale_price_cents: 250, price_mode: 'vast', archived: false, description: null, notes: null, main_group_id: null, options: null,
    sub_values: {}, vat_rate: 21, revenue_group: null, business_price_cents: null, price_factor: null, weight_grams: null, unit_content: null,
    stock_managed: true, stock_display: 'auto', stock_display_days: null, specifications: null,
    price: { factor: '1.8000', source: 'standaard', factor_price_cents: 180, margin_pct: 60 }, group: null, aliases: [], suppliers: [], packagings: [],
    stock_split: [], stock_loose: null, sub_items: [], composition: null, ...overrides,
  }
}

const bodies: { url: string; method: string; body: unknown }[] = []

async function open(loaded: Record<string, unknown>) {
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', vi.fn((input: RequestInfo | URL, init?: RequestInit) => {
    const url = input instanceof Request ? input.url : String(input)
    const method = init?.method ?? 'GET'
    if (method !== 'GET') bodies.push({ url, method, body: typeof init?.body === 'string' ? JSON.parse(init.body) as unknown : null })
    const json = url.includes('/composition/preview') ? composition
      : url.includes('/catalogue') ? catalogue
        : url.includes('/api/articles?') ? { data: [article({ id: otherId, code: 'KRAAN', name: 'Kraan', group_id: articleId })], total: 1, page: 1, per_page: 25 }
          : url.includes(`/api/articles/${articleId}`) && !/\/(media|related|specifications|delivery|shipping)/.test(url) ? loaded : null
    return Promise.resolve(new Response(JSON.stringify(json ?? { message: 'niet gevonden' }), { status: json === null ? 404 : 200, headers: { 'Content-Type': 'application/json' } }))
  }))
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/a', name: 'articles', component: { template: '<div />' } }, { path: '/a/:id', name: 'article', component: ArtikelView }],
  })
  await router.push({ name: 'article', params: { id: articleId } })
  const wrapper = mount(ArtikelView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  await vi.advanceTimersByTimeAsync(400)
  await flushPromises()
  return wrapper
}

const saved = () => bodies.find((call) => call.method === 'PUT' && call.url.endsWith(`/api/articles/${articleId}`))?.body as Record<string, unknown> | undefined

const previews = () => bodies.filter((call) => call.url.includes('/composition/preview')).length

describe('ArtikelView: samengesteld product', () => {
  beforeEach(async () => {
    vi.useFakeTimers()
    bodies.length = 0
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    cataloguePreload.take().catch(() => undefined)
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the parts and the amounts the server calculated, and saves them', async () => {
    const wrapper = await open(article({ price_mode: 'onderdelen', sale_price_cents: 2860, composition }))
    expect(wrapper.text()).toContain('Alleen zichtbaar in beheer.')
    const values = wrapper.findAll('input').map((input) => (input.element as HTMLInputElement).value.replace(/\s/g, ' '))
    expect(values).toContain('0,6')
    expect(values).toContain('€ 28,60')
    expect(values).toContain('€ 1,80')
    expect(wrapper.text()).not.toContain('Eigen factor')
    // What is saved came with the article; only a change asks the server.
    expect(previews()).toBe(0)

    await wrapper.get('input[aria-label="Aantal BUIS"]').setValue('1,25')
    await vi.advanceTimersByTimeAsync(400)
    expect(previews()).toBe(1)
    await wrapper.findAll('form').find((form) => form.text().includes('Samenstelling'))?.trigger('submit')
    await flushPromises()
    expect(saved()).toMatchObject({ price_mode: 'onderdelen', composition_fixed_cents: 2500, components: [{ article_id: partId, quantity: '1.25' }] })
  })

  it('opens the block with the checkbox, adds a sub-article and refuses an empty list', async () => {
    const wrapper = await open(article())
    expect(wrapper.text()).not.toContain('Alleen zichtbaar in beheer.')
    await wrapper.findAll('label').find((label) => label.text() === 'Samengesteld product')?.get('input').trigger('change')
    expect(wrapper.text()).toContain('Alleen zichtbaar in beheer.')

    const block = () => wrapper.findAll('form').find((form) => form.text().includes('Alleen zichtbaar in beheer.'))
    await block()?.trigger('submit')
    expect(wrapper.text()).toContain('Voeg minstens één onderdeel toe.')
    expect(saved()).toBeUndefined()

    await wrapper.get('.picker input').setValue('kraan')
    await wrapper.get('.picker button').trigger('click')
    await flushPromises()
    await wrapper.get('.picker__choice').trigger('click')
    await block()?.trigger('submit')
    await flushPromises()
    // It already had a sale price, so that stays until the user chooses to add up.
    expect(saved()).toMatchObject({ price_mode: 'vast', sale_price_cents: 250, components: [{ article_id: otherId, quantity: '1' }] })
  })

  it('only shows the parts to who may not change prices, without asking the server', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: ['artikelen.inzien', 'gegevens.artikelprijzen'] }] }))
    const wrapper = await open(article({ price_mode: 'onderdelen', composition }))
    expect(wrapper.text()).toContain('BUIS')
    expect(wrapper.text().replace(/\s/g, ' ')).toContain('€ 3,60')
    expect(wrapper.find('.picker').exists()).toBe(false)
    expect(previews()).toBe(0)
  })

  it('makes it a normal article again when the checkbox goes off', async () => {
    const wrapper = await open(article({ price_mode: 'onderdelen', composition }))
    await wrapper.findAll('label').find((label) => label.text() === 'Samengesteld product')?.get('input').trigger('change')
    await wrapper.findAll('form').find((form) => form.text().includes('Samengesteld product'))?.trigger('submit')
    await flushPromises()
    expect(saved()).toMatchObject({ price_mode: 'vast', components: [] })
  })
})
