import { mount } from '@vue/test-utils'
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import AppHeader from '../AppHeader.vue'

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: { template: '<div />' } },
      { path: '/beveiliging', name: 'security', component: { template: '<div />' } },
      { path: '/inloggen', name: 'login', component: { template: '<div />' } },
    ],
  })
}

describe('AppHeader', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('hides the navigation for guests', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [401, {}] }))
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })
    expect(wrapper.find('nav').exists()).toBe(false)
  })

  it('renders a labelled main navigation with the active page marked', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    expect(wrapper.get('nav').attributes('aria-label')).toBe('Hoofdmenu')
    const active = wrapper.get('[aria-current="page"]')
    expect(active.text()).toBe('Overzicht')
    expect(wrapper.text()).toContain('Uitloggen')
  })

  it('goes to the sign-in page after the server ended the session', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    stubFetch({ 'POST /api/auth/logout': [204] })
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    await wrapper.findAll('button').find((b) => b.text() === 'Uitloggen')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('stays and says so when signing out fails', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    stubFetch({ 'POST /api/auth/logout': [500, {}] })
    const router = makeRouter()
    await router.push('/')
    const wrapper = mount(AppHeader, { global: { plugins: [router] } })

    await wrapper.findAll('button').find((b) => b.text() === 'Uitloggen')?.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('home')
    expect(wrapper.get('[role="alert"]').text()).toContain('Uitloggen mislukt')
  })
})
