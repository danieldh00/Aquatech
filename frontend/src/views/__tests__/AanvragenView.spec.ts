import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch } from '@/__tests__/fake-api'

import AanvragenView from '../AanvragenView.vue'

const request = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000d001',
  plan_id: '0193a1c2-7d4e-7f00-8a00-00000000d002',
  action: 'bijgewerkt',
  title: 'Tuin Jansen',
  customer: 'Jansen',
  address: 'Dorpsstraat 1',
  user: { id: '0193a1c2-7d4e-7f00-8a00-00000000d003', displayName: 'Piet Planner' },
  summary: { areas: 3, totalM2: 182.5, sprinklers: 12, zones: 4 },
  has_snapshot: true,
  plan_deleted: false,
  created_at: '2026-12-13T09:00:00Z',
  updated_at: '2026-12-13T10:00:00Z',
}
const empty = { data: [], total: 0, page: 1, per_page: 50 }

async function mountView(query: Record<string, string> = {}) {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: AanvragenView }] })
  await router.push({ path: '/', query })
  await router.isReady()
  return mount(AanvragenView, { attachTo: document.body, global: { plugins: [router] } })
}

describe('AanvragenView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('lists the steps with user, action, customer and numbers', async () => {
    stubFetch({ 'GET /api/admin/plan-requests?page=1&per_page=50': [200, { data: [request], total: 1, page: 1, per_page: 50 }] })
    const wrapper = await mountView()
    await flushPromises()
    expect(wrapper.text()).toContain('Tuin Jansen')
    expect(wrapper.text()).toContain('Piet Planner')
    expect(wrapper.text()).toContain('Bijgewerkt')
    expect(wrapper.text()).toContain('Jansen')
    expect(wrapper.text()).toContain('182,5')
    expect(wrapper.text()).toContain('Kopie openen')
  })

  it('searches with the chosen filters', async () => {
    const calls = stubFetch({
      'GET /api/admin/plan-requests?page=1&per_page=50': [200, empty],
      'GET /api/admin/plan-requests?action=verwijderd&q=jansen&page=1&per_page=50': [200, { data: [request], total: 1, page: 1, per_page: 50 }],
    })
    const wrapper = await mountView()
    await flushPromises()
    await wrapper.get('select').setValue('verwijderd')
    await wrapper.get('input[type="search"]').setValue('jansen')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('GET /api/admin/plan-requests?action=verwijderd&q=jansen&page=1&per_page=50')
    expect(wrapper.text()).toContain('Tuin Jansen')
  })

  it('opens filtered on one user from the address', async () => {
    const calls = stubFetch({ 'GET /api/admin/plan-requests?user=u-1&page=1&per_page=50': [200, empty] })
    await mountView({ user: 'u-1' })
    await flushPromises()
    expect(calls).toContain('GET /api/admin/plan-requests?user=u-1&page=1&per_page=50')
  })

  it('shows a message when the list cannot be read', async () => {
    stubFetch({ 'GET /api/admin/plan-requests?page=1&per_page=50': [403, { message: 'Geen toegang.' }] })
    const wrapper = await mountView()
    await flushPromises()
    expect(wrapper.text()).toContain('De aanvragen konden niet worden geladen')
  })
})
