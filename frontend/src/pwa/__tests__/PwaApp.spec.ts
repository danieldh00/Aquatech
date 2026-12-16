import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { resetSessionForTests } from '@/session'

import PwaApp from '../PwaApp.vue'
import { pwaRoutes } from '../router'

/** Mounts the mobile app at its start screen with the given API answers. */
async function mountApp(routes: Routes) {
  stubFetch(routes)
  const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
  await router.push('/')
  const wrapper = mount(PwaApp, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  await flushPromises()
  return wrapper
}

describe('PwaApp', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
    document.body.innerHTML = ''
    document.body.className = ''
  })

  it('sends a visitor without a session to the sign-in of the app and back', async () => {
    const replace = vi.fn()
    vi.stubGlobal('location', { pathname: '/pwa/', search: '', replace })
    await mountApp({ 'GET /api/me': [401, { message: 'Unauthenticated.' }] })
    await vi.waitFor(() => {
      expect(replace).toHaveBeenCalledWith('/app/inloggen?terug=%2Fpwa%2F')
    })
  })

  it('says so when the role has no right Mobiele app', async () => {
    const wrapper = await mountApp({ 'GET /api/me': [200, owner] })
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('Geen toegang tot de mobiele app')
    })
    expect(wrapper.find('#app-sidebar').exists()).toBe(false)
  })

  it('says so when the module is off', async () => {
    const wrapper = await mountApp({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights, 'pwa'], modules: { pwa: false } }] })
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('Mobiele app staat uit')
    })
  })

  it('shows the pc menu, the shortcuts and the search hits as links into the app', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const wrapper = await mountApp({
      'GET /api/me': [200, { ...owner, rights: [...owner.rights, 'pwa', 'voorraad', 'pwa.inkoop'], modules: {} }],
      'GET /api/search?q=dru': [200, { groups: [{ key: 'artikelen', title: 'Artikelen', items: [{ id: 'a1', title: 'Druppelslang', subtitle: '073018', href: '/artikelen/artikel/a1' }] }] }],
    })
    await vi.waitFor(() => {
      expect(wrapper.find('#app-sidebar').exists()).toBe(true)
    })
    const menu = wrapper.get('#app-sidebar')
    expect(menu.findAll('a.at-nav-item').every((link) => (link.attributes('href') ?? '').startsWith('/'))).toBe(true)
    expect(menu.text()).toContain('Inkooporders')
    expect(wrapper.findAll('.pwa-tile').map((tile) => tile.find('strong').text())).toEqual(['Gesprek vastleggen', 'Inkooporders', 'Bestellingen', 'Artikelen'])

    await wrapper.get('.pwa-search-input').setValue('dru')
    vi.advanceTimersByTime(300)
    await flushPromises()
    expect(wrapper.get('.pwa-result').attributes('href')).toBe('/app/artikelen/artikel/a1')
  })

  it('opens and closes the menu with the ☰ button', async () => {
    const wrapper = await mountApp({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights, 'pwa'], modules: {} }] })
    await vi.waitFor(() => {
      expect(wrapper.find('.at-nav-toggle').exists()).toBe(true)
    })
    await wrapper.get('.at-nav-toggle').trigger('click')
    expect(document.body.classList.contains('nav-open')).toBe(true)
    await wrapper.get('.at-nav-close').trigger('click')
    expect(document.body.classList.contains('nav-open')).toBe(false)
  })
})
