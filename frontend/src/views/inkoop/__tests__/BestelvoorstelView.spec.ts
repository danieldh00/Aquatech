import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { articleId, orderDetail, orderId } from '@/__tests__/purchasing-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'

import { saveFile } from '@/utils/save-file'

import BestelvoorstelView from '../BestelvoorstelView.vue'

vi.mock('@/utils/save-file', () => ({ saveFile: vi.fn() }))

const base = '/api/purchasing'
const proposal = orderDetail({ status: 'concept', origin: 'voorstel' })
const liveItem = {
  article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling', unit: 'st', available: '1', min_qty: '5', target: '10', incoming: '0', backorder: '0', backorder_orders: [], pack_plan: [], order_quantity: '9',
  unit_cost_cents: null, amount_cents: null, supplier: null, supplier_sku: null,
}

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({
    [`POST ${base}/proposals/refresh`]: [200, { created: 1, updated: 0, removed: 0, skipped: 0, dismissed_skipped: 0 }],
    [`GET ${base}/proposals`]: [200, { orders: [proposal], dismissed: [] }],
    [`GET ${base}/proposal`]: [200, { items: [liveItem], total_cents: null }],
    ...routes,
  })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/bestelvoorstel', name: 'purchase-proposal', component: BestelvoorstelView },
      { path: '/inkooporders/:id', name: 'purchase-order', component: { template: '<div />' } },
    ],
  })
  await router.push('/bestelvoorstel')
  await router.isReady()
  const wrapper = mount(BestelvoorstelView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('BestelvoorstelView', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('refreshes first, then shows the proposals and the live proposal without a supplier', async () => {
    const { wrapper, calls } = await mountWith()
    expect(calls.indexOf(`POST ${base}/proposals/refresh`)).toBeLessThan(calls.indexOf(`GET ${base}/proposals`))
    expect(wrapper.text()).toContain('Groothandel Noord (IO2026-0001)')
    expect(wrapper.text()).toContain('Geen leverancier')
  })

  it('shows the backorder with its order numbers in the live proposal', async () => {
    const withBackorder = { ...liveItem, backorder: '4', backorder_orders: ['WEB-2026-0003'] }
    const { wrapper } = await mountWith({ [`GET ${base}/proposal`]: [200, { items: [withBackorder], total_cents: null }] })
    expect(wrapper.text()).toContain('waarvan backorder 4 (WEB-2026-0003)')
  })

  it('shows the cheapest combination of purchase packs', async () => {
    const withPlan = { ...liveItem, pack_plan: [{ name: 'doos', qty: 40, supplier_sku: 'X-40', cost_cents: 3600, count: 1 }, { name: 'zak', qty: 10, supplier_sku: 'X-10', cost_cents: 1000, count: 2 }] }
    const { wrapper } = await mountWith({ [`GET ${base}/proposal`]: [200, { items: [withPlan], total_cents: null }] })
    expect(wrapper.text()).toContain('1 × doos van 40 + 2 × zak van 10')
  })

  it('still loads when refreshing fails', async () => {
    const { wrapper } = await mountWith({ [`POST ${base}/proposals/refresh`]: [500, { message: 'kapot' }] })
    expect(wrapper.text()).toContain('De voorstellen konden niet worden bijgewerkt')
    expect(wrapper.text()).toContain('IO2026-0001')
  })

  it('approves one proposal of two and reports what was ordered', async () => {
    const other = { ...proposal, id: '0193a1c2-7d4e-7f00-8a00-0000000f0099', number: 'IO2026-0002' }
    const { wrapper, calls } = await mountWith({ [`GET ${base}/proposals`]: [200, { orders: [proposal, other], dismissed: [] }], [`POST ${base}/proposals/approve`]: [200, { placed: [{ id: orderId, number: 'IO2026-0001' }], failed: [] }] })
    await button(wrapper, 'Goedkeuren').trigger('click')
    await flushPromises()
    expect(calls.sent(`POST ${base}/proposals/approve`)).toEqual({ ids: [orderId] })
    expect(wrapper.text()).toContain('Besteld: IO2026-0001.')
  })

  it('refreshes on request and exports the live proposal to Excel', async () => {
    const { wrapper, calls } = await mountWith({ [`GET ${base}/proposal/export`]: [200, 'PK'] })
    expect(wrapper.text()).toContain('Onder de minimumvoorraad')
    await button(wrapper, 'Nu vernieuwen').trigger('click')
    await flushPromises()
    expect(calls.filter((call) => call === `POST ${base}/proposals/refresh`)).toHaveLength(2)
    expect(wrapper.text()).toContain('De voorstellen zijn bijgewerkt.')
    await button(wrapper, 'Exporteer naar Excel').trigger('click')
    await flushPromises()
    expect(calls).toContain(`GET ${base}/proposal/export`)
    expect(saveFile).toHaveBeenCalled()
  })

  it('makes the concept orders on request', async () => {
    Element.prototype.scrollIntoView = vi.fn()
    const { wrapper, calls } = await mountWith()
    await button(wrapper, 'Concept-orders maken').trigger('click')
    await flushPromises()
    expect(calls.filter((call) => call === `POST ${base}/proposals/refresh`)).toHaveLength(2)
    expect(wrapper.text()).toContain('De concept-orders zijn bijgewerkt')
  })
})
