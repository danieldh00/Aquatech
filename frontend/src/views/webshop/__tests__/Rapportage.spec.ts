import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import RapportageView from '../RapportageView.vue'
import { presetRange } from '../report-periods'

const bucket = { revenue_cents: 4000, cost_cents: 1200, known_revenue_cents: 3000, qty: 5, unknown_qty: 2, profit_cents: 1800, margin_pct: 60 }
const report = {
  from: '2026-01-01', to: '2026-12-13', interval: 'month', truncated: false,
  totals: { ...bucket, orders: 1, return_lines: 0 },
  series: [{ start: '2026-12-01', ...bucket }],
  items: [{ article_id: null, code: 'SPR-1', name: 'Sproeier', category: 'Zonder categorie', ...bucket }],
  categories: [{ name: 'Zonder categorie', ...bucket }],
  stock: { value_cents: 9900, unknown_items: 0 },
}

async function mountView(query = '') {
  const empty = { render: () => null }
  const names = ['orders', 'to-pick', 'webshop-backorders', 'returns', 'webshop-report', 'webshop-search-misses', 'webshop-funnel']
  const router = createRouter({ history: createMemoryHistory(), routes: names.map((name) => ({ path: `/${name}`, name, component: empty })) })
  await router.push(`/webshop-report${query}`)
  await router.isReady()
  return mount(RapportageView, { attachTo: document.body, global: { plugins: [router] } })
}

describe('Rapportage', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the KPIs, the unknown-price notice and the article table', async () => {
    vi.useFakeTimers({ toFake: ['Date'], now: new Date(2026, 11, 13) })
    const calls = stubFetch({ 'GET /api/webshop/report?from=2026-01-01&to=2026-12-13': [200, report] })
    const wrapper = await mountView()
    await flushPromises()
    expect(calls.some((call) => call.startsWith('GET /api/webshop/report?'))).toBe(true)
    const text = wrapper.text()
    expect(text).toContain('Inkoopwaarde (FIFO)')
    expect(text).toContain('60,0%')
    expect(text).toContain('inkoopprijs niet bekend')
    expect(wrapper.get('tbody tr').text()).toContain('SPR-1')
  })

  it('opens with a sort in the address (Melding: TAK-0545)', async () => {
    vi.useFakeTimers({ toFake: ['Date'], now: new Date(2026, 11, 13) })
    stubFetch({ 'GET /api/webshop/report?from=2026-01-01&to=2026-12-13': [200, report] })
    const wrapper = await mountView('?sorteer=qty.desc')
    await flushPromises()
    expect(wrapper.get('th[aria-sort="descending"]').text()).toContain('Aantal')
  })

  it('leaves out the series and lists of amounts the user may not see', async () => {
    const hide = (row: object) => Object.fromEntries(Object.entries(row).filter(([key]) => !['cost_cents', 'profit_cents', 'margin_pct'].includes(key)))
    const hidden = { ...report, totals: hide(report.totals), series: report.series.map(hide), items: report.items.map(hide), categories: report.categories.map(hide) }
    vi.useFakeTimers({ toFake: ['Date'], now: new Date(2026, 11, 13) })
    stubFetch({ 'GET /api/webshop/report?from=2026-01-01&to=2026-12-13': [200, hidden] })
    const wrapper = await mountView()
    await flushPromises()
    expect(wrapper.findAll('rect').map((rect) => rect.classes().join(' '))).toEqual(['wr-bar wr-bar--revenue'])
    expect(wrapper.html()).not.toContain('NaN')
    expect(wrapper.get('.wr-legend').text()).toBe('Omzet')
    expect(wrapper.text()).toContain('Omzet per maand')
    expect(wrapper.text()).not.toContain('meeste brutowinst')
  })

  it('computes the period presets', () => {
    const today = new Date(2026, 11, 13)
    expect(presetRange('month', today)).toEqual({ from: '2026-12-01', to: '2026-12-13' })
    expect(presetRange('last-month', today)).toEqual({ from: '2026-11-01', to: '2026-11-30' })
    expect(presetRange('quarter', today)).toEqual({ from: '2026-10-01', to: '2026-12-13' })
    expect(presetRange('last-year', today)).toEqual({ from: '2025-01-01', to: '2025-12-31' })
    expect(presetRange('custom', today)).toBeNull()
  })
})
