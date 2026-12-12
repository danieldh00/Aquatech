import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { articleId, orderDetail, orderId } from '@/__tests__/purchasing-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'

import BestelvoorstelView from '../BestelvoorstelView.vue'

const base = '/api/purchasing'
const proposal = orderDetail({ status: 'concept', origin: 'voorstel' })
const liveItem = {
  article_id: articleId, code: 'UD.KBI.20.12', name: 'Koppeling', unit: 'st', available: '1', min_qty: '5', target: '10', incoming: '0', order_quantity: '9',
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
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights, 'voorraad'] }] }))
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

  it('still loads when refreshing fails', async () => {
    const { wrapper } = await mountWith({ [`POST ${base}/proposals/refresh`]: [500, { message: 'kapot' }] })
    expect(wrapper.text()).toContain('De voorstellen konden niet worden bijgewerkt')
    expect(wrapper.text()).toContain('IO2026-0001')
  })

  it('approves one proposal and reports what was ordered', async () => {
    const { wrapper, calls } = await mountWith({ [`POST ${base}/proposals/approve`]: [200, { placed: [{ id: orderId, number: 'IO2026-0001' }], failed: [] }] })
    await button(wrapper, 'Goedkeuren').trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST ${base}/proposals/approve`)
    expect(wrapper.text()).toContain('Besteld: IO2026-0001.')
  })
})
