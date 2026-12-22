import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { ALL_RIGHTS } from '@/__tests__/all-rights'
import { signIn, stubFetch } from '@/__tests__/fake-api'

import WerkorderView from '../WerkorderView.vue'
import WerkordersView from '../WerkordersView.vue'

/** A work order from an Installatie quote (Melding: TAK-0361 and TAK-0365): material per post and the crew per day. */
const ID = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const post = { id: 'p1', name: 'Zone gazon', kind: 'materiaal_werk', situation: 'Gazon', situation_text: 'nat', note: 'Let op de kabels', normal_hours: 6, expected_hours: 8, reason: 'veel wortels', no_material: false }
const crew = { id: 'c1', kind: 'hulp', name: 'Sam', days: [1], tempo_pct: 50, cost_rate_cents: 2500, hours_hundredths: 0, hired_cents: 0 }
const workOrder = {
  id: ID, number: 'WO-2026-0001', status: 'gepland', status_label: 'Gepland', title: 'Aanleg', customer_name: 'Jan Tuin', address: null, customer_id: null,
  quote_id: null, quote_number: null, web_order_id: null, web_order_number: null, assignee_id: null, assignee_name: null, planned_date: null, start_time: null, end_time: null,
  days: 2, summary: '', progress: { steps: 0, done: 0, pct: 0, hours: 0, actual_hours: 0, materials: 0, picked: 0 }, logged: { minutes: 0, materials: 0 }, revision: 1,
  updated_at: null, deleted_at: null, owner_id: null, plan_id: null, plan_title: null, customer: { name: 'Jan Tuin' }, crew: null, instructions: null, site_notes: null, internal_note: null,
  data: {
    steps: [], materials: [{ id: 'm1', article_id: null, code: 'RB1804', description: 'Pop-up', quantity_hundredths: 400, unit: 'st', picked: false, post_id: 'p1', note: 'langs de haag' }],
    other_costs: [], posts: [post, { ...post, id: 'p2', name: 'Ventielkast', note: '' }], travel: { km_hundredths: 6000, minutes_hundredths: 5000 }, crew_days: [crew],
    report: { notes: '', completed_on: null, signed_by: '' },
  },
  locked: false, work_days: [], hours: [], materials: [], invoices: [], created_at: null, sales_kind: 'installatie',
}

interface Sent { data?: { posts?: { id: string; no_material: boolean }[]; crew_days?: { days: number[] }[] } }

async function mountView(rights?: readonly string[]): Promise<{ wrapper: VueWrapper; saved: Sent[] }> {
  await signIn(rights)
  const saved: Sent[] = []
  stubFetch({
    [`GET /api/workorders/${ID}`]: [200, workOrder], [`PUT /api/workorders/${ID}`]: [200, workOrder], 'GET /api/workorder-staff': [200, { data: [] }],
  })
  const inner = globalThis.fetch
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    if (init?.method === 'PUT' && typeof init.body === 'string') saved.push(JSON.parse(init.body) as Sent)
    return inner(input, init)
  })
  const empty = { render: () => null }
  const names = ['quote', 'quotes', 'customer', 'invoice', 'order', 'planner', 'planning', 'timesheet', 'workorder-new', 'project-results', 'orders']
  const router = createRouter({ history: createMemoryHistory(), routes: [
    { path: '/werkorders', name: 'workorders', component: empty }, { path: '/werkorders/:id', name: 'workorder', component: empty },
    ...names.map((name) => ({ path: `/${name}/:id?`, name, component: empty })),
  ] })
  await router.push(`/werkorders/${ID}`)
  const wrapper = mount(WerkorderView, { attachTo: document.body, props: { id: ID }, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, saved }
}

describe('work order with posts', () => {
  beforeEach(() => { vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] }) })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('groups the material per post with its situation and note, and saves "Geen materiaal nodig" and the crew', async () => {
    const { wrapper, saved } = await mountView()
    expect(wrapper.text()).toContain('Materialen per post')
    const [first, second] = wrapper.findAll('.wo-post')
    expect(first?.text()).toContain('Gazon · nat · verwacht 8 u, normaal 6 u (veel wortels)')
    expect(first?.text()).toContain('Let op de kabels')
    expect(first?.text()).toContain('RB1804 · langs de haag')
    expect(first?.text()).not.toContain('Nog geen materiaal')
    expect(second?.text()).toContain('Nog geen materiaal')

    await second?.get('.wo-check input').setValue(true)
    await wrapper.get('input[aria-label="Sam op dag 2"]').trigger('change')
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await vi.advanceTimersByTimeAsync(3000)
    await flushPromises()
    expect(saved[saved.length - 1]?.data?.posts).toMatchObject([{ id: 'p1', no_material: false }, { id: 'p2', no_material: true }])
    expect(saved[saved.length - 1]?.data?.crew_days).toMatchObject([{ days: [1, 2] }])
  })

  it('shows no crew without the right nacalculatie', async () => {
    const { wrapper } = await mountView(ALL_RIGHTS.filter((right) => !right.includes('nacalculatie') && right !== 'beheer'))
    expect(wrapper.text()).toContain('Materialen per post')
    expect(wrapper.text()).not.toContain('Ploeg per dag')
  })

  it('filters the list on Soort', async () => {
    await signIn()
    const calls = stubFetch({})
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:all(.*)*', name: 'workorders', component: { render: () => null } }] })
    const wrapper = mount(WerkordersView, { attachTo: document.body, global: { plugins: [router], stubs: { RouterLink: true } } })
    await flushPromises()
    const select = wrapper.findAll('select').find((found) => found.text().includes('Alle soorten'))
    await select?.setValue('installatie')
    await vi.advanceTimersByTimeAsync(1000)
    await flushPromises()
    expect(calls.some((call) => call.includes('sales_kind=installatie'))).toBe(true)
  })
})
