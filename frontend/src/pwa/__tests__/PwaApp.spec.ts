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

  it('shows only the screens of the app: menu, shortcuts and search hits the app can open', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const article = '0193b3a0-0000-7000-8000-000000000001'
    const wrapper = await mountApp({
      'GET /api/me': [200, { ...owner, rights: ['pwa', 'voorraad', 'pwa.inkoop', 'pwa.artikel', 'orderpick'], modules: {} }],
      'GET /api/purchasing/attention': [200, { attention: [], recent: [] }],
      'GET /api/search?q=dru': [200, { groups: [
        { key: 'artikelen', title: 'Artikelen', items: [{ id: article, title: 'Druppelslang', subtitle: '073018', href: `/artikelen/artikel/${article}` }] },
        { key: 'klanten', title: 'Klanten', items: [{ id: 'k1', title: 'Jansen', subtitle: '', href: '/klanten/k1' }] },
      ] }],
    })
    await vi.waitFor(() => {
      expect(wrapper.find('#app-sidebar').exists()).toBe(true)
    })
    const menu = wrapper.get('#app-sidebar')
    expect(menu.findAll('a.at-nav-item').map((link) => link.text())).toEqual(['Start', 'Gesprek vastleggen', 'Inkooporders', 'Picken', 'Tellen'])
    expect(menu.findAll('a').every((link) => !(link.attributes('href') ?? '').startsWith('/app'))).toBe(true)
    expect(wrapper.findAll('.pwa-tile').map((tile) => tile.find('strong').text())).toEqual(['Gesprek vastleggen', 'Inkooporders', 'Picken', 'Tellen'])
    expect(wrapper.get('a.brand').attributes('href')).toBe('/')

    await wrapper.get('.pwa-search-input').setValue('dru')
    vi.advanceTimersByTime(300)
    await flushPromises()
    expect(wrapper.findAll('.pwa-result').map((hit) => hit.attributes('href'))).toEqual([`/artikelen/${article}`])
    expect(wrapper.text()).not.toContain('Jansen')
  })

  it('explains once how to put the app on the home screen', async () => {
    window.localStorage.removeItem('aquatech_pwa_install_tip_seen')
    const wrapper = await mountApp({ 'GET /api/me': [200, { ...owner, rights: ['pwa'], modules: {} }] })
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('Zet de app op je beginscherm')
    })
    const done = wrapper.findAll('button').find((button) => button.text() === 'Begrepen')
    await done?.trigger('click')
    expect(wrapper.text()).not.toContain('Zet de app op je beginscherm')
    expect(window.localStorage.getItem('aquatech_pwa_install_tip_seen')).not.toBeNull()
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
