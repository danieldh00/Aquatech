import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import ArtikelNieuwView from '../ArtikelNieuwView.vue'

const categoryId = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
const subCategoryId = '0193a1c2-7d4e-7f00-8a00-0000000000c2'
const kindId = '0193a1c2-7d4e-7f00-8a00-0000000000f1'
const newId = '0193a1c2-7d4e-7f00-8a00-0000000000a9'

const catalogue = {
  categories: [
    { id: categoryId, parent_id: null, level: 1, name: 'Beregening', sort: 1, price_factor: null, archived: false, article_count: 1 },
    { id: subCategoryId, parent_id: categoryId, level: 2, name: 'Sproeiers', sort: 1, price_factor: null, archived: false, article_count: 1 },
  ],
  brands: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000b1', code: 'UD', name: 'Merk', sort: 0, archived: false, in_use: true }],
  kinds: [{ id: kindId, brand_id: '0193a1c2-7d4e-7f00-8a00-0000000000b1', code: 'KBI', name: 'Koppeling binnendraad', sort: 0, archived: false, in_use: true }],
  units: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000e1', name: 'st' }],
  suppliers: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000d1', name: 'Groothandel', archived: false }],
  vat_rates: [21, 9, 0],
  kpis: { articles: 12, article_groups: 3, without_category: 4, following_factor: 7, archived: 1 },
  price_settings: { default_factor: '1.8000', rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}

function summary(overrides: Record<string, unknown> = {}) {
  return {
    id: '0193a1c2-7d4e-7f00-8a00-0000000000a1',
    code: 'UD.KBI.20.12',
    name: 'Koppeling 20 mm × ½"',
    unit: 'st',
    ean: null,
    category_id: subCategoryId,
    sub_group_id: kindId,
    is_group: false,
    group_id: null,
    sub_items_count: 0,
    cost_price_cents: 100,
    sale_price_cents: 250,
    price_mode: 'vast',
    archived: false,
    ...overrides,
  }
}

async function mountNew(routes: Routes = {}) {
  const calls = stubFetch({ 'GET /api/articles/catalogue': [200, catalogue], ...routes })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/artikelen/overzicht', name: 'articles', component: { template: '<div />' } },
      { path: '/artikelen/artikel/nieuw', name: 'article-new', component: ArtikelNieuwView },
      { path: '/artikelen/artikel/:id', name: 'article', component: { template: '<p>artikel</p>' } },
    ],
  })
  await router.push('/artikelen/artikel/nieuw')
  const wrapper = mount(ArtikelNieuwView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls, router }
}

describe('ArtikelNieuwView', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
    document.body.innerHTML = ''
  })

  it('creates an article with a kind and opens it', async () => {
    const created = { ...summary({ id: newId }), description: null, notes: null, main_group_id: null, options: null, sub_values: {}, vat_rate: 21, revenue_group: null, business_price_cents: null, price_factor: null, weight_grams: null, unit_content: null, stock_managed: true, stock_display: 'auto', stock_display_days: null, specifications: null, price: { factor: null, source: null, factor_price_cents: null, margin_pct: null }, group: null, aliases: [], suppliers: [], packagings: [], stock_split: [], stock_loose: null, sub_items: [] }
    const { wrapper, calls, router } = await mountNew({
      'POST /api/articles': [201, created],
      [`GET /api/articles/code-proposal?sub_group_id=${kindId}&diameter=20&thread=12&is_group=0`]: [200, { code: 'UD.KBI.20.12', taken: false, error: null }],
    })
    const form = wrapper.get('#new-article-form')
    await form.findAll('select')[0]?.setValue(kindId)
    const inputs = form.findAll('input:not([type="checkbox"])')
    await inputs[0]?.setValue('20')
    await inputs[1]?.setValue('12')
    await inputs[2]?.setValue('Koppeling 20 mm')
    await form.trigger('submit')
    await flushPromises()
    expect(calls).toContain('POST /api/articles')
    expect(router.currentRoute.value.name).toBe('article')
    expect(router.currentRoute.value.params.id).toBe(newId)
  })

  it('shows a refused code at the field', async () => {
    const { wrapper } = await mountNew({ 'POST /api/articles': [422, { message: 'Ongeldig', errors: { code: ['Deze code is al in gebruik.'] } }] })
    const form = wrapper.get('#new-article-form')
    const inputs = form.findAll('input:not([type="checkbox"])')
    await inputs[0]?.setValue('ABC')
    await inputs[1]?.setValue('Iets')
    await form.trigger('submit')
    await flushPromises()
    expect(form.text()).toContain('Deze code is al in gebruik.')
  })

  it('blocks a new article with an invalid price and sends valid extra fields', async () => {
    const created = { ...summary({ id: newId }), description: null, notes: null, main_group_id: null, options: null, sub_values: {}, vat_rate: 21, revenue_group: null, business_price_cents: null, price_factor: null, weight_grams: null, unit_content: null, stock_managed: true, stock_display: 'auto', stock_display_days: null, specifications: null, price: { factor: null, source: null, factor_price_cents: null, margin_pct: null }, group: null, aliases: [], suppliers: [], packagings: [], stock_split: [], stock_loose: null, sub_items: [] }
    const { wrapper, calls } = await mountNew({ 'POST /api/articles': [201, created] })
    const form = wrapper.get('#new-article-form')
    const inputs = form.findAll('input:not([type="checkbox"])')
    const cost = form.find('input[inputmode="decimal"]')
    await inputs[0]?.setValue('ABC')
    await inputs[1]?.setValue('Iets')
    await cost.setValue('abc')
    await form.trigger('submit')
    await flushPromises()
    expect(calls).not.toContain('POST /api/articles')
    expect(form.text()).toContain('Geen geldig bedrag')
    await form.find('input[type="checkbox"]').setValue(true)
    await form.trigger('submit')
    await flushPromises()
    expect(calls).toContain('POST /api/articles')
  })

  it('offers the same price, stock display and specification fields as the article screen (TAK-0084)', async () => {
    const { wrapper } = await mountNew()
    const form = wrapper.get('#new-article-form')
    expect(form.text()).toContain('Prijsmethode')
    expect(form.text()).toContain('Transportkosten inkoop')
    expect(form.text()).toContain('Voorraadweergave in de webshop')
    expect(form.findAll('input[placeholder="Naam"]')).toHaveLength(0)
    await form.findAll('button').find((button) => button.text() === 'Specificatie toevoegen')?.trigger('click')
    expect(form.findAll('input[placeholder="Naam"]')).toHaveLength(1)
  })

  it('makes an archived draft so suppliers and packagings can be filled in, then saves it (TAK-0084)', async () => {
    const draftArticle = { ...summary({ id: newId }), description: null, notes: null, main_group_id: null, options: null, sub_values: {}, vat_rate: 21, revenue_group: null, business_price_cents: null, price_factor: null, weight_grams: null, unit_content: null, stock_managed: true, stock_display: 'auto', stock_display_days: null, specifications: null, price: { factor: null, source: null, factor_price_cents: null, margin_pct: null }, group: null, aliases: [], suppliers: [], packagings: [], stock_split: [], stock_loose: null, sub_items: [] }
    const { wrapper, calls, router } = await mountNew({
      'POST /api/articles': [201, draftArticle],
      [`POST /api/articles/${newId}/archive`]: [200, { ...draftArticle, archived: true }],
      [`PUT /api/articles/${newId}`]: [200, draftArticle],
      [`POST /api/articles/${newId}/restore`]: [200, draftArticle],
      [`GET /api/stock/${newId}`]: [404, { message: 'x' }],
    })
    const form = wrapper.get('#new-article-form')
    const inputs = form.findAll('input:not([type="checkbox"])')
    await inputs[0]?.setValue('ABC')
    await inputs[1]?.setValue('Iets')
    await wrapper.findAll('button').find((button) => button.text() === 'Verder invullen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/articles')
    expect(calls).toContain(`POST /api/articles/${newId}/archive`)
    expect(wrapper.text()).toContain('als concept aangemaakt')
    await form.trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT /api/articles/${newId}`)
    expect(calls).toContain(`POST /api/articles/${newId}/restore`)
    expect(router.currentRoute.value.params.id).toBe(newId)
  })
})
