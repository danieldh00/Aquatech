import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import HomeView from '../HomeView.vue'

async function open() {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', name: 'home', component: HomeView }, { path: '/facturen', component: { template: '<p />' } }] })
  await router.push('/')
  await router.isReady()
  const replace = vi.spyOn(router, 'replace')
  const wrapper = mount(HomeView, { global: { plugins: [router] } })
  await flushPromises()
  await new Promise((resolve) => setTimeout(resolve, 20))
  await flushPromises()
  wrapper.unmount()
  return replace
}

describe('HomeView start page', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetSessionForTests()
  })

  it('goes to the start page of Mijn profiel on the first visit of a tab, once', async () => {
    sessionStorage.clear()
    stubFetch({ 'GET /api/me': [200, { ...owner, start_page: 'facturen' }] })
    await refreshSession()
    expect(await open()).toHaveBeenCalledWith({ path: '/facturen' })
    expect(await open()).not.toHaveBeenCalled()
  })
})
