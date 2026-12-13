import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch } from '@/__tests__/fake-api'

import SidebarSearch from '../SidebarSearch.vue'

const hit = { id: 'c1', title: 'Jan Jansen', subtitle: 'jan@example.com', href: '/klanten/c1' }

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      { path: '/klanten/:id', component: { template: '<div />' } },
    ],
  })
}

describe('SidebarSearch', () => {
  beforeEach(() => vi.useFakeTimers())
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('searches after a pause and lists the groups', async () => {
    const calls = stubFetch({ 'GET /api/search?q=jansen': [200, { groups: [{ key: 'klanten', title: 'Klanten', items: [hit] }] }] })
    const wrapper = mount(SidebarSearch, { global: { plugins: [makeRouter()] } })
    await wrapper.get('input').setValue('jansen')
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()
    expect(calls).toEqual(['GET /api/search?q=jansen'])
    expect(wrapper.text()).toContain('Klanten')
    expect(wrapper.get('a.at-search-item').attributes('href')).toBe('/klanten/c1')
  })

  it('does not search for a single character', async () => {
    const calls = stubFetch({})
    const wrapper = mount(SidebarSearch, { global: { plugins: [makeRouter()] } })
    await wrapper.get('input').setValue('j')
    await vi.advanceTimersByTimeAsync(300)
    expect(calls).toEqual([])
  })

  it('says so when nothing is found', async () => {
    stubFetch({ 'GET /api/search?q=xyz': [200, { groups: [] }] })
    const wrapper = mount(SidebarSearch, { global: { plugins: [makeRouter()] } })
    await wrapper.get('input').setValue('xyz')
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()
    expect(wrapper.text()).toContain('Niets gevonden.')
  })
})
