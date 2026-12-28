import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import TellingView from '../TellingView.vue'

const countId = '0193a1c2-7d4e-7f00-8a00-0000000000c1'
const lineId = '0193a1c2-7d4e-7f00-8a00-0000000000c2'
const count = {
  id: countId, number: 'VT2026-01', kind: 'tussentijds', status: 'tellen', reference_date: '2026-12-12', frozen_at: '2026-12-12T08:00:00+01:00', locations: [],
  threshold_cents: 5000, threshold_pct: 10, note: '', created_by: 'Eigenaar', closed_at: null, closed_by: '',
}
const totals = { lines: 2, counted: 1, open: 1, recount: 0, with_difference: 1, recount_needed: 0, value_before_cents: 2880, value_counted_cents: 1320, difference_cents: -120, no_cost_lines: 0 }
const line = {
  id: lineId, article_id: '0193a1c2-7d4e-7f00-8a00-0000000000c3', code: 'KBI.20.12', name: 'Koppeling', unit: 'st', location: 'A-01', expected_qty: '12', unit_cost_cents: 120,
  cost_source: 'fifo', counted_qty: null, counted_at: null, counted_by: '', status: 'open', resolution: null, expected_at_count: null, moved_since: null, off_shelf_qty: '0', off_shelf: [], difference: null,
  difference_cents: 0, value_before_cents: 1440, value_counted_cents: 0, recount_needed: false,
}
const detailRoute = `GET /api/stock-counts/${countId}`
const linesRoute = `GET /api/stock-counts/${countId}/lines?per_page=100`

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({
    [detailRoute]: [200, { ...count, totals, summary: [], location_list: [{ location: 'A-01', lines: 2, open: 1 }] }],
    [linesRoute]: [200, { data: [line], total: 1, page: 1, per_page: 100 }],
    ...routes,
  })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/artikelen/telling', name: 'stock-counts', component: { template: '<div />' } },
      { path: '/artikelen/telling/:id', name: 'stock-count', component: TellingView },
    ],
  })
  await router.push(`/artikelen/telling/${countId}`)
  const wrapper = mount(TellingView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, calls }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('TellingView', () => {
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

  it('shows the totals and the lines of a running count', async () => {
    const { wrapper } = await mountWith()
    expect(wrapper.text()).toContain('Telling VT2026-01')
    expect(wrapper.findAll('.ui-stat')[0]?.text()).toContain('1 van 2')
    expect(wrapper.findAll('tbody tr')[0]?.text()).toContain('KBI.20.12')
  })

  it('shows per article what is with jobs and orders', async () => {
    const goods = [
      { type: 'job', id: '0193a1c2-7d4e-7f00-8a00-0000000000d1', number: 'WO2026-0004', quantity: '4' },
      { type: 'order', id: '0193a1c2-7d4e-7f00-8a00-0000000000d2', number: 'W2026-0007', quantity: '1.5' },
    ]
    const { wrapper } = await mountWith({ [linesRoute]: [200, { data: [{ ...line, off_shelf_qty: '5.5', off_shelf: goods }], total: 1, page: 1, per_page: 100 }] })
    const row = wrapper.findAll('tbody tr')[0]?.text() ?? ''
    expect(row).toContain('5,5')
    expect(row).toContain('Werkorder WO2026-0004: 4')
    expect(row).toContain('Order W2026-0007: 1,5')
  })

  it('offers the statement, the blank form and the report as downloads', async () => {
    const { wrapper } = await mountWith()
    expect(wrapper.get('[data-test="statement"]').attributes('href')).toBe(`/api/stock-counts/${countId}/statement.pdf`)
    expect(wrapper.get('[data-test="statement-differences"]').attributes('href')).toBe(`/api/stock-counts/${countId}/statement.pdf?only=differences`)
    expect(wrapper.get('[data-test="form"]').attributes('href')).toBe(`/api/stock-counts/${countId}/form.pdf`)
    expect(wrapper.get('[data-test="report"]').attributes('href')).toBe(`/api/stock-counts/${countId}/report.xlsx`)
  })

  it('records a count with a client key', async () => {
    const post = `POST /api/stock-counts/${countId}/lines/${lineId}/count`
    const { wrapper, calls } = await mountWith({ [post]: [200, { ...line, counted_qty: '11', status: 'geteld', difference: '-1' }] })
    await button(wrapper, 'Tellen').trigger('click')
    await flushPromises()
    const form = wrapper.get('#count-line-form')
    await form.get('input').setValue('11')
    await form.trigger('submit')
    await flushPromises()
    expect(calls).toContain(post)
    expect(wrapper.text()).toContain('KBI.20.12: 11 geteld.')
  })

  it('shows the readable reason when closing is refused', async () => {
    const post = `POST /api/stock-counts/${countId}/close`
    const { wrapper } = await mountWith({ [post]: [409, { message: '1 regels zijn niet geteld: kies of ze als 0 tellen of ongewijzigd blijven.', code: 'open_lines' }] })
    await button(wrapper, 'Afsluiten').trigger('click')
    await flushPromises()
    const form = wrapper.get('#close-count-form')
    await form.get('input[type="password"]').setValue('Geheim-wachtwoord-1')
    await form.trigger('submit')
    await flushPromises()
    expect(form.text()).toContain('1 regels zijn niet geteld')
  })
})
