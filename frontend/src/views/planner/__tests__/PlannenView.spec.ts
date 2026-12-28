import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import PlannenView from '../PlannenView.vue'

const planId = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const otherId = '0193a1c2-7d4e-7f00-8a00-0000000000a2'
const historyId = '0193a1c2-7d4e-7f00-8a00-0000000000a3'

const review = { status: 'ter_controle', question: 'Klopt de haag?', requestedAt: '2026-12-01T10:00:00Z', reviewedAt: null, reviewedBy: null, via: 'account' }
const plan = {
  id: planId, title: 'Tuin Jansen', customer: 'Jansen', address: 'Dorpsstraat 1', createdAt: '2026-12-01T09:00:00Z', updatedAt: '2026-12-01T10:00:00Z', revision: 3,
  owner: { id: owner.id, displayName: 'Eigenaar' }, review,
  summary: { areas: 2, totalM2: 120.5, m2ByType: { lawn: 100, bed: 20.5 }, sprinklers: 8, zones: 2, elements: 1 },
  deletedAt: null, archivedAt: null, historyCount: 3,
}
const other = { ...plan, id: otherId, title: 'Voortuin Pietersen', customer: 'Pietersen', review: { ...review, status: 'concept' }, owner: null }

async function mountWith(routes: Routes = {}) {
  const calls = stubFetch({
    'GET /api/plans?all=1': [200, { items: [plan, other], truncated: false }],
    [`GET /api/plans/${planId}/history`]: [200, { items: [{ id: historyId, action: 'bijgewerkt', title: 'Tuin Jansen', user: null, summary: { areas: 2, sprinklers: 8 }, hasSnapshot: true, createdAt: '2026-12-01T10:00:00Z', updatedAt: '2026-12-01T10:00:00Z' }] }],
    ...routes,
  })
  const wrapper = mount(PlannenView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, calls }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('PlannenView', () => {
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

  it('lists the plans of the organisation and searches in them', async () => {
    const { wrapper } = await mountWith()
    expect(wrapper.findAll('tbody tr')).toHaveLength(2)
    expect(wrapper.text()).toContain('Tuin Jansen')
    expect(wrapper.text()).toContain('Zonder account')
    await wrapper.find('input[type="search"], input').setValue('pietersen')
    expect(wrapper.findAll('tbody tr')).toHaveLength(1)
    expect(wrapper.text()).toContain('Voortuin Pietersen')
  })

  it('shows the newest version when the plan changed before the approval', async () => {
    const routes: Routes = {
      [`POST /api/plans/${planId}/review`]: [409, { message: 'Dit plan is intussen gewijzigd, bekijk het opnieuw.', code: 'plan_changed' }],
      'GET /api/plans?all=1': [200, { items: [plan, other], truncated: false }],
    }
    const calls = stubFetch(routes)
    const wrapper = mount(PlannenView, { attachTo: document.body })
    await flushPromises()
    routes['GET /api/plans?all=1'] = [200, { items: [{ ...plan, title: 'Grotere tuin', revision: 4 }, other], truncated: false }]
    await button(wrapper, 'Tuin Jansen').trigger('click')
    await flushPromises()
    await button(wrapper, 'Goedkeuren').trigger('click')
    await flushPromises()
    expect(document.body.textContent).toContain('bekijk het opnieuw')
    expect(document.querySelector('dialog')?.textContent).toContain('Grotere tuin')
    expect(calls.filter((call) => call === 'GET /api/plans?all=1')).toHaveLength(2)
  })

  it('shows the details with the timeline and approves a plan', async () => {
    const { wrapper, calls } = await mountWith({
      [`POST /api/plans/${planId}/review`]: [200, { review: { ...review, status: 'goedgekeurd', reviewedAt: '2026-12-02T10:00:00Z', reviewedBy: 'Eigenaar' } }],
    })
    await button(wrapper, 'Tuin Jansen').trigger('click')
    await flushPromises()
    expect(document.body.textContent).toContain('Klopt de haag?')
    expect(document.body.textContent).toContain('Bijgewerkt')
    await button(wrapper, 'Goedkeuren').trigger('click')
    await flushPromises()
    expect(calls.sent(`POST /api/plans/${planId}/review`)).toEqual({ action: 'approve', revision: 3 })
    expect(document.body.textContent).toContain('is goedgekeurd')
    await button(wrapper, 'Goedkeuring intrekken').trigger('click')
    await flushPromises()
    expect(calls.sent(`POST /api/plans/${planId}/review`)).toEqual({ action: 'reopen', revision: 3 })
  })

  it('does not show the history of a plan that was closed again (TAK-0384)', async () => {
    let answer: (response: Response) => void = () => undefined
    const { wrapper } = await mountWith({ [`GET /api/plans/${otherId}/history`]: [200, { items: [] }] })
    const network = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) =>
      typeof input === 'string' && input.includes(`${planId}/history`) ? new Promise<Response>((resolve) => { answer = resolve }) : network(input, init))
    await button(wrapper, 'Tuin Jansen').trigger('click')
    await button(wrapper, 'Voortuin Pietersen').trigger('click')
    await flushPromises()
    answer(new Response(JSON.stringify({ items: [{ id: historyId, action: 'bijgewerkt', title: 'Oude titel', user: null, summary: {}, hasSnapshot: true, createdAt: '2026-12-01T10:00:00Z', updatedAt: '2026-12-01T10:00:00Z' }] }), { headers: { 'Content-Type': 'application/json' } }))
    await flushPromises()
    expect(document.body.textContent).not.toContain('Oude titel')
    expect(document.body.textContent).not.toContain('Bijgewerkt')
  })

  it('pairs every detail label with its own value', async () => {
    const { wrapper } = await mountWith({})
    await button(wrapper, 'Tuin Jansen').trigger('click')
    await flushPromises()
    const list = document.querySelector('dl.details')
    expect(list).not.toBeNull()
    const children = Array.from(list?.children ?? [])
    expect(children.length).toBeGreaterThan(0)
    children.forEach((child, index) => {
      expect(child.tagName).toBe(index % 2 === 0 ? 'DT' : 'DD')
    })
  })

  it('purges a plan only after a second click', async () => {
    const { wrapper, calls } = await mountWith({ [`DELETE /api/plans/${planId}/purge`]: [200, { ok: true }] })
    await button(wrapper, 'Tuin Jansen').trigger('click')
    await flushPromises()
    await button(wrapper, 'Definitief wissen').trigger('click')
    expect(calls).not.toContain(`DELETE /api/plans/${planId}/purge`)
    await button(wrapper, 'Ja, definitief wissen').trigger('click')
    await flushPromises()
    expect(calls).toContain(`DELETE /api/plans/${planId}/purge`)
    expect(wrapper.text()).toContain('is definitief gewist')
  })

  it('reports a failing list', async () => {
    const { wrapper } = await mountWith({ 'GET /api/plans?all=1': [500, { message: 'Kapot' }] })
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })
})
