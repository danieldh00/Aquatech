import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import ArtikelenView from '../ArtikelenView.vue'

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

const page = (data: unknown[]) => ({ data, total: data.length, page: 1, per_page: 50 })
const firstPage = 'GET /api/articles?page=1&per_page=50'

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({ [firstPage]: [200, page([summary(), summary({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a2', code: 'UD.KBI', name: 'Koppeling', is_group: true, sub_items_count: 4 })])], 'GET /api/articles/catalogue': [200, catalogue], ...routes })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/artikelen/overzicht', name: 'articles', component: ArtikelenView },
      { path: '/artikelen/artikel/:id', name: 'article', component: { template: '<p>artikel</p>' } },
    ],
  })
  await router.push('/artikelen/overzicht')
  const wrapper = mount(ArtikelenView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls, router }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('ArtikelenView', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('shows the KPI tiles and the list with the category path', async () => {
    const { wrapper } = await mountWith()
    expect(wrapper.text()).toContain('Artikelgroepen')
    expect(wrapper.text()).toContain('12')
    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(2)
    expect(rows[0]?.text()).toContain('Beregening › Sproeiers')
    expect(rows[1]?.text()).toContain('Artikelgroep')
    expect(rows[1]?.text()).toContain('4 subartikelen')
  })

  it('shows the stock columns and flags an article under its minimum', async () => {
    const stock = { on_hand: '3', reserved: '1', available: '2', min_qty: '5', location: 'B2', below_minimum: true }
    const { wrapper } = await mountWith({ [firstPage]: [200, page([summary({ stock }), summary({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a3', code: 'X.1', stock: null })])] })
    const cells = wrapper.findAll('tbody tr')[0]?.text() ?? ''
    expect(cells).toContain('3 st')
    expect(cells).toContain('B2')
    expect(cells).toContain('Onder minimum')
    expect(wrapper.findAll('tbody tr')[1]?.text()).not.toContain('Onder minimum')
  })

  it('has no import or export buttons and one "Toon" choice instead of checkboxes', async () => {
    const { wrapper } = await mountWith()
    const texts = wrapper.findAll('button').map((candidate) => candidate.text().toLowerCase())
    expect(texts.some((text) => text.includes('import') || text.includes('export'))).toBe(false)
    // Only the selection checkboxes (one per row and "alles kiezen"), no filter checkboxes.
    expect(wrapper.findAll('.list input[type="checkbox"]')).toHaveLength(3)
    const show = wrapper.findAll('select')[2]
    expect(show?.findAll('option').map((option) => option.text())).toEqual(['Alle actieve', 'Zonder categorie', 'Met voorraad', 'Onder minimum', 'Inclusief gearchiveerd', 'Alleen gearchiveerd'])
  })

  it('counts a group apart in the bulk bar and posts the action with the chosen ids', async () => {
    const { wrapper, calls } = await mountWith({ 'POST /api/articles/bulk': [200, { action: 'archive', done: 1, blocked: [{ id: '0193a1c2-7d4e-7f00-8a00-0000000000a2', code: 'UD.KBI', name: 'Koppeling', reason: 'Deze artikelgroep heeft nog actieve subartikelen.' }] }] })
    for (const box of wrapper.findAll('tbody input[type="checkbox"]')) await box.setValue(true)
    await flushPromises()
    expect(wrapper.text()).toContain('1 artikel gekozen (+ 1 artikelgroep)')
    await button(wrapper, 'Archiveren').trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/articles/bulk')
    expect(wrapper.text()).toContain('1 artikel aangepast.')
    expect(wrapper.text()).toContain('nog actieve subartikelen')
  })

  it('asks the server for archived articles too with "Inclusief gearchiveerd"', async () => {
    const { wrapper, calls } = await mountWith({ 'GET /api/articles?status=alle&page=1&per_page=50': [200, page([summary({ archived: true })])] })
    await wrapper.findAll('select')[2]?.setValue('alle')
    await flushPromises()
    expect(calls).toContain('GET /api/articles?status=alle&page=1&per_page=50')
    expect(wrapper.findAll('tbody tr')[0]?.text()).toContain('Gearchiveerd')
  })

  it('creates an article with a kind and opens it', async () => {
    const created = { ...summary({ id: newId }), description: null, notes: null, main_group_id: null, options: null, sub_values: {}, vat_rate: 21, revenue_group: null, business_price_cents: null, price_factor: null, weight_grams: null, unit_content: null, stock_managed: true, stock_display: 'auto', stock_display_days: null, specifications: null, price: { factor: null, source: null, factor_price_cents: null, margin_pct: null }, group: null, aliases: [], suppliers: [], packagings: [], stock_split: [], stock_loose: null, sub_items: [] }
    const { wrapper, calls, router } = await mountWith({
      'POST /api/articles': [201, created],
      [`GET /api/articles/code-proposal?sub_group_id=${kindId}&diameter=20&thread=12&is_group=0`]: [200, { code: 'UD.KBI.20.12', taken: false, error: null }],
    })
    await button(wrapper, '+ Artikel').trigger('click')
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
    const { wrapper } = await mountWith({ 'POST /api/articles': [422, { message: 'Ongeldig', errors: { code: ['Deze code is al in gebruik.'] } }] })
    await button(wrapper, '+ Artikel').trigger('click')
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
    const { wrapper, calls } = await mountWith({ 'POST /api/articles': [201, created] })
    await button(wrapper, '+ Artikel').trigger('click')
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
})
