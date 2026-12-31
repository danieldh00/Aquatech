import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import InstallatieView from '../InstallatieView.vue'

const ORDER = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const QUOTE = '0193a1c2-7d4e-7f00-8a00-0000000c0001'

const full = {
  today: '2026-03-04',
  work_orders: {
    counts: { today: 1, open: 7, unplanned: 3 },
    week: [
      { id: ORDER, number: 'WO-2026-0001', status: 'gepland', status_label: 'Gepland', title: 'Aanleg', customer_name: 'Jan Tuin', address: 'Nunspeet', assignee_name: null, day: '2026-03-04', start_time: '08:00' },
      { id: QUOTE, number: 'WO-2026-0002', status: 'open', status_label: 'Nieuw', title: 'Onderhoud', customer_name: '', address: '', assignee_name: null, day: '2026-03-06', start_time: null },
    ],
  },
  quotes: { count: 1, items: [{ id: QUOTE, number: 'OF-2026-0003', title: 'Voortuin', customer_name: 'Familie Proef', accepted_on: '2026-03-01' }] },
}

let router: Router

/** The page for a user with these rights and this answer of the API. */
async function open(rights: string[], answer: unknown, more: Parameters<typeof stubFetch>[0] = {}, modules: Record<string, boolean> = {}): Promise<VueWrapper> {
  await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights, modules }] }))
  stubFetch({ 'GET /api/installation': [200, answer], ...more })
  const empty = { render: () => null }
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/installatie', name: 'installation', component: empty },
      { path: '/werkorders', name: 'workorders', component: empty },
      { path: '/werkorders/:id', name: 'workorder', component: empty },
      { path: '/planning', name: 'planning', component: empty },
      { path: '/offertes/:id', name: 'quote', component: empty },
    ],
  })
  await router.push('/installatie')
  const wrapper = mount(InstallatieView, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

const buttons = (wrapper: VueWrapper): string[] => wrapper.findAll('.wo-buttons button').map((link) => link.text())

describe('InstallatieView', () => {
  beforeEach(() => {
    resetSessionForTests()
  })
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows the buttons, the counters and both lists, without amounts', async () => {
    const wrapper = await open(['werkorders.inzien', 'werkorders.bewerken', 'planning.inzien', 'plannen.inzien', 'offertes.inzien'], full)
    expect(buttons(wrapper)).toEqual(['+ Nieuwe werkorder', 'Werkorders', 'Planning', 'Beregeningsplanner', 'Plannen', 'Urenstaat', 'Klantdossiers', 'Meldingen'])
    expect(wrapper.findAll('.wo-tile').map((tile) => tile.text())).toEqual(['1vandaag gepland', '7open werkorders', '3nog in te plannen', '1akkoord zonder werkorder'])
    expect(wrapper.text()).toContain('Vandaag 08:00')
    expect(wrapper.text()).toContain('vr 6 mrt')
    expect(wrapper.text()).toContain('OF-2026-0003 · Familie Proef')
    expect(wrapper.text()).not.toContain('€')
  })

  it('scrolls to the quotes from their counter', async () => {
    const wrapper = await open(['werkorders.inzien', 'offertes.inzien'], full)
    const card = wrapper.get('#akkoord').element
    const scroll = vi.fn()
    card.scrollIntoView = scroll
    vi.spyOn(document, 'getElementById').mockImplementation((id) => (id === 'akkoord' ? card as HTMLElement : null))
    await wrapper.findAll('.wo-tile')[3]?.trigger('click')
    expect(scroll).toHaveBeenCalledOnce()
    vi.restoreAllMocks()
  })

  it('makes a work order of an accepted quote and opens it', async () => {
    const wrapper = await open(['werkorders.inzien', 'werkorders.bewerken', 'offertes.inzien'], full, { 'POST /api/workorders': [201, { id: ORDER }] })
    await wrapper.get('button[aria-label="Werkorder maken van OF-2026-0003"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe(`/werkorders/${ORDER}`)
  })

  it('says why no work order was made', async () => {
    const wrapper = await open(['werkorders.inzien', 'werkorders.bewerken', 'offertes.inzien'], full, { 'POST /api/workorders': [409, { message: 'Deze offerte heeft al een werkorder.', code: 'has_work_order' }] })
    await wrapper.get('button[aria-label="Werkorder maken van OF-2026-0003"]').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toContain('Deze offerte heeft al een werkorder.')
  })

  it('leaves out what the user may not use and what is switched off', async () => {
    const reader = await open(['werkorders.inzien', 'offertes.inzien'], full)
    expect(buttons(reader)).toEqual(['Werkorders', 'Urenstaat', 'Klantdossiers', 'Meldingen'])
    expect(reader.text()).not.toContain('Werkorder maken')

    const planner = await open(['plannen.inzien'], { today: '2026-03-04', work_orders: null, quotes: null })
    expect(buttons(planner)).toEqual(['Beregeningsplanner', 'Plannen'])
    expect(planner.findAll('.wo-tile')).toHaveLength(0)
    expect(planner.findAll('h2')).toHaveLength(0)

    const off = await open(['werkorders.inzien', 'planning.inzien', 'plannen.inzien'], full, {}, { planning: false, beregening: false, plannen: false })
    expect(buttons(off)).toEqual(['Werkorders', 'Urenstaat', 'Klantdossiers', 'Meldingen'])
  })
})
