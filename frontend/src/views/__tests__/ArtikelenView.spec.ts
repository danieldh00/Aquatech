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
const firstPage = 'GET /api/articles?page=1&per_page=25'

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({ [firstPage]: [200, page([summary(), summary({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a2', code: 'UD.KBI', name: 'Koppeling', is_group: true, sub_items_count: 4 })])], 'GET /api/articles/catalogue': [200, catalogue], ...routes })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/artikelen/overzicht', name: 'articles', component: ArtikelenView },
      { path: '/artikelen/import-export', name: 'import-export', component: { template: '<div />' } },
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

  it('shows the list with the category path', async () => {
    const { wrapper } = await mountWith()
    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(2)
    expect(rows[0]?.text()).toContain('Beregening › Sproeiers')
    expect(rows[1]?.text()).toContain('4 subartikelen')
    expect(rows[1]?.text()).toContain('4 subartikelen')
  })

  it('shows the stock figures above the list and the margin per article', async () => {
    const kpis = { in_stock: 7, below_minimum: 2, shortage: 1, value_cents: 123400, unknown_quantity: '0', unknown_articles: 3 }
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights, 'voorraad'] }] }))
    const { wrapper } = await mountWith({ 'GET /api/stock?per_page=1': [200, { data: [], total: 0, page: 1, per_page: 1, kpis }] })
    expect(wrapper.text()).toContain('artikelen op voorraad')
    expect(wrapper.text()).toContain('voorraadwaarde (inkoop, 3 zonder prijs)')
    const rows = wrapper.findAll('tbody tr')
    expect(rows[0]?.text()).toContain('60,0%')
    expect(rows[1]?.text()).not.toContain('%')
  })

  it('leaves the figures out when the stock cannot be read', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights, 'voorraad'] }] }))
    const { wrapper } = await mountWith({ 'GET /api/stock?per_page=1': [500, { message: 'stuk' }] })
    expect(wrapper.text()).not.toContain('artikelen op voorraad')
    expect(wrapper.findAll('tbody tr')).toHaveLength(2)
  })

  it('shows no margin without a cost price', async () => {
    const { wrapper } = await mountWith({ [firstPage]: [200, page([summary({ cost_price_cents: null })])] })
    expect(wrapper.findAll('tbody tr')[0]?.text()).not.toContain('%')
  })

  it('shows the stock columns and flags an article under its minimum', async () => {
    const stock = { on_hand: '3', reserved: '1', available: '2', min_qty: '5', location: 'B2', below_minimum: true }
    const { wrapper } = await mountWith({ [firstPage]: [200, page([summary({ stock }), summary({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a3', code: 'X.1', stock: null })])] })
    const cells = wrapper.findAll('tbody tr')[0]?.text() ?? ''
    expect(cells).toContain('3 st')
    expect(cells).toContain('B2')
    expect(cells).toContain('Bijbestellen')
    expect(wrapper.findAll('tbody tr')[1]?.text()).not.toContain('Bijbestellen')
  })

  it('shows the five tiles of the old list, with the tracked count instead of the on-hand count', async () => {
    const kpis = { in_stock: 2, tracked: 1669, reserving_orders: 2, below_minimum: 1, shortage: 0, value_cents: 63197, unknown_quantity: '0', unknown_articles: 0 }
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights, 'voorraad'] }] }))
    const { wrapper } = await mountWith({ 'GET /api/stock?per_page=1': [200, { data: [], total: 0, page: 1, per_page: 1, kpis }] })
    const tiles = wrapper.findAll('.ui-stat').map((tile) => tile.text())
    expect(tiles).toHaveLength(5)
    expect(tiles[0]).toContain('1669')
    expect(tiles[3]).toContain('open werkorders met een reservering')
  })

  it('shows the webshop link, the value and a work order count, and opens an article group', async () => {
    const stock = { on_hand: '3', reserved: '1', available: '2', min_qty: '0', location: '', below_minimum: false, value_cents: 300, orders: 1 }
    const group = summary({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a2', code: 'UD.KBI', name: 'Koppeling', is_group: true, sub_items_count: 1, stock })
    const sub = summary({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a5', code: 'UD.KBI.20', name: 'Sub', group_id: group.id, price_mode: 'factor', shop_published: true, stock })
    const { wrapper, calls } = await mountWith({
      [firstPage]: [200, page([group])],
      [`GET /api/articles?group=${group.id}&page=1&per_page=200`]: [200, page([sub])],
    })
    expect(wrapper.findAll('tbody tr')[0]?.text()).toContain('niet gekoppeld')
    expect(wrapper.findAll('tbody tr')[0]?.text()).toContain('1 werkorder')
    await wrapper.find('button.toggle').trigger('click')
    await flushPromises()
    expect(calls).toContain(`GET /api/articles?group=${group.id}&page=1&per_page=200`)
    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(2)
    expect(rows[1]?.classes()).toContain('sub-item')
    expect(rows[1]?.text()).toContain('Gekoppeld')
    expect(rows[1]?.text()).toContain('× factor')
    expect(rows[1]?.text()).toContain('€')
    await wrapper.find('button.toggle').trigger('click')
    expect(wrapper.findAll('tbody tr')).toHaveLength(1)
  })

  it('sorts the groups and keeps the sub-articles under their group', async () => {
    const groupA = summary({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a2', code: 'A', is_group: true, sub_items_count: 1 })
    const groupB = summary({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a3', code: 'B', is_group: false })
    const sub = summary({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a5', code: 'A.1', group_id: groupA.id })
    const { wrapper } = await mountWith({ [firstPage]: [200, page([groupA, groupB])], [`GET /api/articles?group=${groupA.id}&page=1&per_page=200`]: [200, page([sub])] })
    await wrapper.find('button.toggle').trigger('click')
    await flushPromises()
    const header = wrapper.findAll('th button').find((candidate) => candidate.text().startsWith('Artikel'))
    await header?.trigger('click')
    await header?.trigger('click')
    const codes = wrapper.findAll('tbody tr').map((row) => row.find('a.code').text())
    expect(codes).toEqual(['B', 'A', 'A.1'])
  })

  it('keeps the checkbox filters in one Filters menu with an active count, and one link to Import / export', async () => {
    const { wrapper } = await mountWith()
    const labels = wrapper.findAll('.art-filters .ui-filter-menu label.chk').map((label) => label.text())
    expect(labels).toEqual(['Alleen onder minimum', 'Alleen met voorraad', 'Alleen zonder categorie', 'Alleen concepten', 'Ook gearchiveerd'])
    expect(wrapper.find('.ui-filter-menu__badge').exists()).toBe(false)
    await wrapper.find('.ui-filter-menu input[type="checkbox"]').setValue(true)
    expect(wrapper.find('.ui-filter-menu__badge').text()).toBe('1')
    const actions = [...wrapper.findAll('.art-filters button'), ...wrapper.findAll('.art-filters a')].map((candidate) => candidate.text())
    expect(actions).toEqual(['+ Artikel', 'Import / export'])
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

  it('asks the server for concepts only with "Alleen concepten"', async () => {
    const { wrapper, calls } = await mountWith({ 'GET /api/articles?concept=1&page=1&per_page=25': [200, page([summary()])] })
    await wrapper.findAll('.art-filters label.chk input')[3]?.setValue(true)
    await flushPromises()
    expect(calls).toContain('GET /api/articles?concept=1&page=1&per_page=25')
  })

  it('asks the server for archived articles too with "Inclusief gearchiveerd"', async () => {
    const { wrapper, calls } = await mountWith({ 'GET /api/articles?status=alle&page=1&per_page=25': [200, page([summary({ archived: true })])] })
    await wrapper.findAll('.art-filters label.chk input')[4]?.setValue(true)
    await flushPromises()
    expect(calls).toContain('GET /api/articles?status=alle&page=1&per_page=25')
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
