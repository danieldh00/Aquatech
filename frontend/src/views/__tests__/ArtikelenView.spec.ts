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

  it('shows "+ Artikel" and "Import / export" only with the right for it (Melding: TAK-0419)', async () => {
    const links = async (rights: string[]) => {
      await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights }] }))
      const { wrapper } = await mountWith()
      return wrapper.findAll('a.link-button').map((link) => link.text())
    }
    expect(await links(['artikelen.inzien'])).toEqual([])
    expect(await links(['artikelen.inzien', 'artikelen.bewerken'])).toEqual(['+ Artikel'])
    expect(await links(['artikelen.inzien', 'artikelen.importexport'])).toEqual(['Import / export'])
  })

  it('warns about AI specifications that wait for a check and filters on them (S-04)', async () => {
    const waiting = summary({ spec_draft_count: 3 })
    const { wrapper, calls } = await mountWith({
      'GET /api/articles/catalogue': [200, { ...catalogue, kpis: { ...catalogue.kpis, spec_draft_articles: 1, spec_draft_specs: 3 } }],
      'GET /api/articles?spec_drafts=1&page=1&per_page=25': [200, page([waiting])],
    })
    expect(wrapper.text()).toContain('3 AI-kenmerken bij 1 artikel staan nog niet in de webshop.')
    await wrapper.findAll('button').find((button) => button.text() === 'Toon deze artikelen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/articles?spec_drafts=1&page=1&per_page=25')
    expect(wrapper.text()).toContain('3 kenmerken te controleren')
  })

  it('shows the stock figures above the list and the margin per article', async () => {
    const kpis = { in_stock: 7, below_minimum: 2, shortage: 1, value_cents: 123400, unknown_quantity: '0', unknown_articles: 3 }
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const { wrapper } = await mountWith({ 'GET /api/stock?per_page=1': [200, { data: [], total: 0, page: 1, per_page: 1, kpis }] })
    expect(wrapper.text()).toContain('artikelen op voorraad')
    expect(wrapper.text()).toContain('voorraadwaarde (inkoop, 3 zonder prijs)')
    const rows = wrapper.findAll('tbody tr')
    expect(rows[0]?.text()).toContain('60,0%')
    expect(rows[1]?.text()).not.toContain('%')
  })

  it('leaves the figures out when the stock cannot be read', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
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
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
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
    expect(labels).toEqual(['Alleen onder minimum', 'Alleen met voorraad', 'Alleen zonder categorie', 'Alleen concepten', 'Ook gearchiveerd', 'Alleen kenmerken te controleren', 'Alleen uitlopend'])
    expect(wrapper.find('.ui-filter-menu__badge').exists()).toBe(false)
    await wrapper.find('.ui-filter-menu input[type="checkbox"]').setValue(true)
    expect(wrapper.find('.ui-filter-menu__badge').text()).toBe('1')
    const actions = [...wrapper.findAll('.art-filters button'), ...wrapper.findAll('.art-filters a')].map((candidate) => candidate.text())
    expect(actions).toEqual(['+ Artikel', 'Import / export'])
  })

  it('counts a group apart in the bulk bar, with one Bulk bewerken button above the list that can clear the selection', async () => {
    const { wrapper } = await mountWith()
    for (const box of wrapper.findAll('tbody input[type="checkbox"]')) await box.setValue(true)
    await flushPromises()
    expect(wrapper.text()).toContain('1 artikel gekozen (+ 1 artikelgroep)')
    expect(wrapper.findAll('.article-bulk button').map((candidate) => candidate.text())).toEqual(['Bulk bewerken', 'Etiketten printen', 'Voorraad boeken', 'Onder hoofdproduct zetten', 'Groepen samenvoegen', 'Selectie wissen'])
    const bar = wrapper.find('.article-bulk').element
    const table = wrapper.find('table').element
    expect(bar.compareDocumentPosition(table) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    await button(wrapper, 'Selectie wissen').trigger('click')
    expect(wrapper.find('.article-bulk').exists()).toBe(false)
  })

  it('selects everything within the filter, not only the page, for a bulk action', async () => {
    const ids = Array.from({ length: 40 }, (_, index) => ({ id: `0193a1c2-7d4e-7f00-8a00-00000000${String(1000 + index)}`, code: `C${String(index)}`, name: `Artikel ${String(index)}`, sale_price_cents: 1000, is_group: false, group_id: null }))
    const { wrapper, calls } = await mountWith({
      [firstPage]: [200, { ...page([summary()]), total: 40 }],
      'GET /api/articles/ids': [200, { data: ids, total: 40, max: 500 }],
    })
    await wrapper.find('thead input[type="checkbox"]').setValue(true)
    await flushPromises()
    expect(wrapper.text()).toContain('Kies alle 40 artikelen binnen dit filter')
    await button(wrapper, 'Kies alle 40 artikelen binnen dit filter').trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/articles/ids')
    expect(wrapper.text()).toContain('40 artikelen gekozen')
    expect(wrapper.text()).toContain('40 van 40 artikelen binnen dit filter gekozen')
  })

  it('asks the server for concepts only with "Alleen concepten"', async () => {
    const { wrapper, calls } = await mountWith({ 'GET /api/articles?concept=1&page=1&per_page=25': [200, page([summary()])] })
    await wrapper.findAll('.art-filters label.chk input')[3]?.setValue(true)
    await flushPromises()
    expect(calls).toContain('GET /api/articles?concept=1&page=1&per_page=25')
  })

  it('filters on "Laten leveren door leverancier" (TAK-0145)', async () => {
    const { wrapper, calls } = await mountWith({ 'GET /api/articles?supplier_delivers=aan&page=1&per_page=25': [200, page([summary()])] })
    await wrapper.find('#a-supplier-delivers').setValue('aan')
    await flushPromises()
    expect(calls).toContain('GET /api/articles?supplier_delivers=aan&page=1&per_page=25')
  })

  it('filters on phased-out articles and marks them (Melding: TAK-0589)', async () => {
    const { wrapper } = await mountWith({ 'GET /api/articles?phase_out=1&page=1&per_page=25': [200, page([summary({ code: 'OUD-1', phase_out: true })])] })
    expect(wrapper.findAll('tbody tr').map((row) => row.text()).join()).not.toContain('Uitlopend')
    await wrapper.findAll('.art-filters label.chk').find((label) => label.text() === 'Alleen uitlopend')?.find('input').setValue(true)
    await flushPromises()
    expect(wrapper.findAll('tbody tr').map((row) => row.text()).join()).toContain('OUD-1')
    expect(wrapper.findAll('tbody tr').map((row) => row.text()).join()).toContain('Uitlopend')
  })

  it('shows a found sub-article under its opened group, never as a loose row (TAK-0081, TAK-0143)', async () => {
    vi.useFakeTimers()
    const group = summary({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a7', code: 'UD.KBI', name: 'Koppeling', is_group: true, sub_items_count: 2 })
    const sub = summary({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a8', code: 'UD.KBI.20.12', name: 'Koppeling 20', group_id: group.id })
    const { wrapper, calls } = await mountWith({
      'GET /api/articles?q=20.12&grouped=1&page=1&per_page=25': [200, page([group])],
      [`GET /api/articles?group=${group.id}&page=1&per_page=200`]: [200, page([sub])],
    })
    await wrapper.find('input[type="search"]').setValue('20.12')
    await vi.runAllTimersAsync()
    await flushPromises()
    vi.useRealTimers()
    expect(calls).toContain('GET /api/articles?q=20.12&grouped=1&page=1&per_page=25')
    const rows = wrapper.findAll('tbody tr')
    expect(rows.map((row) => row.classes().includes('sub-item'))).toEqual([false, true])
    expect(rows[1]?.text()).toContain('UD.KBI.20.12')
  })

  it('selects the found sub-articles themselves within a search, not only their group (TAK-0143)', async () => {
    vi.useFakeTimers()
    const group = summary({ id: '0193a1c2-7d4e-7f00-8a00-0000000000a7', code: 'UD.KBI', name: 'Koppeling', is_group: true, sub_items_count: 2 })
    const ids = Array.from({ length: 40 }, (_, index) => ({ id: `0193a1c2-7d4e-7f00-8a00-00000000${String(1000 + index)}`, code: `UD.KBI.20.${String(index)}`, name: `Koppeling ${String(index)}`, sale_price_cents: 1000, is_group: false, group_id: null }))
    const { wrapper, calls } = await mountWith({
      'GET /api/articles?q=20&grouped=1&page=1&per_page=25': [200, { ...page([group]), total: 40 }],
      'GET /api/articles/ids?q=20': [200, { data: ids, total: 40, max: 500 }],
    })
    await wrapper.find('input[type="search"]').setValue('20')
    await vi.runAllTimersAsync()
    await flushPromises()
    vi.useRealTimers()
    await wrapper.find('thead input[type="checkbox"]').setValue(true)
    await flushPromises()
    // The list counts groups, the selection holds sub-articles: the text says so (Melding: TAK-0525).
    await button(wrapper, 'Kies alle artikelen binnen dit filter, subartikelen los').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Subartikelen die passen zijn los gekozen')
    expect(calls).toContain('GET /api/articles/ids?q=20')
    expect(calls.some((call) => call.startsWith('GET /api/articles/ids') && call.includes('grouped'))).toBe(false)
  })

  it('asks the server for archived articles too with "Inclusief gearchiveerd"', async () => {
    const { wrapper, calls } = await mountWith({ 'GET /api/articles?status=alle&page=1&per_page=25': [200, page([summary({ archived: true })])] })
    await wrapper.findAll('.art-filters label.chk input')[4]?.setValue(true)
    await flushPromises()
    expect(calls).toContain('GET /api/articles?status=alle&page=1&per_page=25')
    expect(wrapper.findAll('tbody tr')[0]?.text()).toContain('Gearchiveerd')
  })

  it('opens the full new-article page from "+ Artikel"', async () => {
    const { wrapper } = await mountWith()
    expect(wrapper.findAll('a').find((link) => link.text() === '+ Artikel')?.attributes('href')).toBe('/artikelen/artikel/nieuw')
    expect(wrapper.find('#new-article-form').exists()).toBe(false)
  })
})
