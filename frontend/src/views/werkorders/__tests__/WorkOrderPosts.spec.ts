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

interface Sent { data?: { workshop_hours?: number | null; materials?: { id: string; prefab: boolean }[]; posts?: { id: string; no_material: boolean }[]; crew_days?: { days: number[] }[] } }

async function mountView(rights?: readonly string[], data: Record<string, unknown> = {}): Promise<{ wrapper: VueWrapper; saved: Sent[] }> {
  await signIn(rights)
  const saved: Sent[] = []
  stubFetch({
    [`GET /api/workorders/${ID}`]: [200, { ...workOrder, data: { ...workOrder.data, ...data } }], [`PUT /api/workorders/${ID}`]: [200, workOrder], 'GET /api/workorder-staff': [200, { data: [] }],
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

  const step = { id: 's1', phase: 'uitvoering', title: 'Montage', details: '', hours: 10, actual_hours: null, done: false }
  const planned = { workshop_hours: 3, steps: [step], travel: { km_hundredths: 6000, minutes_hundredths: 9000, installers: 1 }, posts: [] }

  it('splits the hours into workshop and site, lists what is Prefab and saves both', async () => {
    const { wrapper, saved } = await mountView(undefined, planned)
    const tiles = () => wrapper.findAll('.wo-tile').map((tile) => tile.text().replace(/\s+/g, ' '))
    // Two working days of 1,5 h there and back.
    expect(tiles()).toEqual(['Verwachte uren10,0', 'In de werkplaats3,0', 'Op locatie7,0', 'Reistijd3,0', 'Totaal voor de planning10,0'])
    expect(wrapper.text()).toContain('Voorbereiden in werkplaats (3,0 u)')
    await wrapper.get('input[aria-label="Pop-up voorbereiden in de werkplaats"]').setValue(true)
    expect(wrapper.text()).toContain('4 × Pop-up')

    const field = wrapper.get('.wo-workshop input')
    await field.setValue('12')
    expect(wrapper.text()).toContain('meer dan de verwachte uren')
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(saved[saved.length - 1]?.data).toMatchObject({ workshop_hours: 12, materials: [{ id: 'm1', prefab: true }] })
  })

  it('shows the time in the workshop, without a field, to who is no Beheerder', async () => {
    const { wrapper, saved } = await mountView(ALL_RIGHTS.filter((right) => right !== 'beheer'), { ...planned, materials: [{ ...workOrder.data.materials[0], prefab: true }] })
    expect(wrapper.text()).toContain('Voorbereiden in werkplaats (3,0 u)')
    expect(wrapper.text()).toContain('4 × Pop-up')
    expect(wrapper.find('.wo-workshop').exists()).toBe(false)
    expect(wrapper.find('input[aria-label="Pop-up voorbereiden in de werkplaats"]').exists()).toBe(false)
    await wrapper.get('textarea[aria-label="Werkinstructies"]').setValue('Eerst de put zoeken')
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(saved[saved.length - 1]?.data).not.toHaveProperty('workshop_hours')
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
