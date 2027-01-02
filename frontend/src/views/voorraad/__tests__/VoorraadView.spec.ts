import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import { saveFile } from '@/utils/save-file'

import VoorraadView from '../VoorraadView.vue'

const catalogue = vi.hoisted(() => vi.fn<() => Promise<unknown>>(() => Promise.resolve({ categories: [] })))
vi.mock('@/api/articles', async (original) => ({ ...(await original<object>()), fetchCatalogue: catalogue }))
vi.mock('@/utils/save-file', () => ({ saveFile: vi.fn() }))

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000000f1'
const line = {
  article_id: articleId, code: 'KBI.20.12', name: 'Koppeling', unit: 'st', archived: false, stock_managed: true, location: 'A-01',
  on_hand: '12.5', reserved: '2', available: '10.5', min_qty: '15', reorder_qty: null, below_minimum: true, shortage: false, value_cents: 1500, value_complete: false,
}
const kpis = { in_stock: 3, below_minimum: 1, shortage: 0, value_cents: 123456, unknown_quantity: '2', unknown_articles: 1 }
const movement = { id: '0193a1c2-7d4e-7f00-8a00-0000000000f2', article_id: articleId, code: null, name: null, unit: null, kind: 'ontvangst', quantity: '4', balance: '16.5', source: 'handmatig', note: null, user_name: 'Eigenaar', created_at: '2026-12-12T09:00:00+01:00' }
const firstPage = 'GET /api/stock?per_page=50'
const detailRoute = `GET /api/stock/articles/${articleId}`

async function mountWith(routes: Routes = {}, path = '/artikelen/voorraad') {
  const calls = stubFetch({
    [firstPage]: [200, { data: [line], total: 1, page: 1, per_page: 50, kpis }],
    [detailRoute]: [200, { ...line, layers: [], movements: [], reservations: [] }],
    ...routes,
  })
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/artikelen/voorraad', name: 'stock', component: VoorraadView }, { path: '/:rest(.*)*', component: { template: '<div />' } }] })
  await router.push(path)
  const wrapper = mount(VoorraadView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('VoorraadView', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('shows the KPI tiles and the stock in Dutch notation', async () => {
    const { wrapper } = await mountWith()
    const tiles = wrapper.findAll('.ui-stat').map((tile) => tile.text())
    expect(tiles).toHaveLength(4)
    expect(tiles[1]).toContain('Onder minimum')
    expect(tiles[3]).toContain('1.234,56')
    expect(tiles[3]).toContain('1 zonder prijs')
    const row = wrapper.findAll('tbody tr')[0]?.text() ?? ''
    expect(row).toContain('12,5 st')
    expect(row).toContain('Onder minimum')
    expect(row).toContain('*')
  })

  it('starts on the filter named in ?show= (dashboard task link)', async () => {
    const url = 'GET /api/stock?show=zonder-leverancier&per_page=50'
    const { calls } = await mountWith({ [url]: [200, { data: [], total: 0, page: 1, per_page: 50, kpis }] }, '/artikelen/voorraad?show=zonder-leverancier')
    expect(calls).toContain(url)
  })

  it('asks the server for the chosen "Toon" choice', async () => {
    const shortage = 'GET /api/stock?show=tekort&per_page=50'
    const { wrapper, calls } = await mountWith({ [shortage]: [200, { data: [], total: 0, page: 1, per_page: 50, kpis }] })
    await wrapper.findAll('select')[0]?.setValue('tekort')
    await flushPromises()
    expect(calls).toContain(shortage)
    expect(wrapper.text()).toContain('Geen artikelen gevonden.')
  })

  it('limits the list, the tiles and the Excel to a category and names it in the value tile (TAK-0678)', async () => {
    const parent = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
    const child = '0193a1c2-7d4e-7f00-8a00-0000000000c2'
    const category = (id: string, name: string, parentId: string | null) => ({ id, name, parent_id: parentId, sort: 0 })
    catalogue.mockResolvedValueOnce({ categories: [category(parent, 'Pompen', null), category(child, 'Bronpompen', parent)] })
    const url = `GET /api/stock?category=${child}&per_page=50`
    const searched = `GET /api/stock?q=KBI&category=${child}&per_page=50`
    const exportRoute = `GET /api/stock/export?category=${child}`
    const answer = { data: [line], total: 1, page: 1, per_page: 50, kpis: { ...kpis, value_cents: 1500, unknown_articles: 0 } }
    const { wrapper, calls } = await mountWith({ [url]: [200, answer], [searched]: [200, answer], [exportRoute]: [200, { x: 1 }] })
    expect(wrapper.findAll('.ui-stat')[3]?.text()).toContain('Waarde inkoop alle voorraad')
    expect(wrapper.get('#v-category').findAll('option').map((option) => option.text())).toEqual(['Alle categorieën', 'Pompen', 'Pompen › Bronpompen'])
    await wrapper.get('#v-category').setValue(child)
    await flushPromises()
    expect(calls).toContain(url)
    expect(wrapper.findAll('.ui-stat')[3]?.text()).toContain('Waarde inkoop Bronpompen')
    await button(wrapper, 'Exporteer naar Excel').trigger('click')
    await flushPromises()
    expect(calls).toContain(exportRoute)
    await wrapper.get('#v-search').setValue('KBI')
    await vi.waitFor(() => { expect(calls).toContain(searched) })
    await flushPromises()
    expect(wrapper.findAll('.ui-stat')[3]?.text()).toContain('Waarde inkoop deze selectie')
  })

  it('books a receipt with a purchase price in cents', async () => {
    const post = `POST /api/stock/articles/${articleId}/movements`
    const { wrapper, calls } = await mountWith({ [post]: [201, movement] })
    await button(wrapper, 'Beheren').trigger('click')
    await flushPromises()
    const form = wrapper.get('#stock-booking-form')
    const inputs = form.findAll('input')
    await inputs[0]?.setValue('4')
    await inputs[1]?.setValue('1,25')
    await form.trigger('submit')
    await flushPromises()
    expect(calls.sent(post)).toEqual({ kind: 'ontvangst', quantity: '4', unit_cost_cents: 125, note: null, client_id: expect.any(String) as string })
    expect(wrapper.text()).toContain('Ontvangst van KBI.20.12 is geboekt.')
  })

  it('refuses a quantity it cannot read without asking the server', async () => {
    const post = `POST /api/stock/articles/${articleId}/movements`
    const { wrapper, calls } = await mountWith()
    await button(wrapper, 'Beheren').trigger('click')
    await flushPromises()
    const form = wrapper.get('#stock-booking-form')
    await form.findAll('input')[0]?.setValue('veel')
    await form.trigger('submit')
    await flushPromises()
    expect(calls).not.toContain(post)
    expect(form.text()).toContain('Geef een geldig aantal.')
  })

  it('downloads the Excel with the chosen "Toon" choice, not one page', async () => {
    const exportRoute = 'GET /api/stock/export?show=tekort'
    const { wrapper, calls } = await mountWith({
      'GET /api/stock?show=tekort&per_page=50': [200, { data: [], total: 0, page: 1, per_page: 50, kpis }],
      [exportRoute]: [200, { x: 1 }],
    })
    await wrapper.findAll('select')[0]?.setValue('tekort')
    await flushPromises()
    await button(wrapper, 'Exporteer naar Excel').trigger('click')
    await flushPromises()
    expect(calls).toContain(exportRoute)
    expect(saveFile).toHaveBeenCalledTimes(1)
  })
})
