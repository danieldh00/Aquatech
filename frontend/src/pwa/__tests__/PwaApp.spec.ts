import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { resetSessionForTests } from '@/session'

import PwaApp from '../PwaApp.vue'
import { keepPushInStep } from '../push'
import { pwaRoutes } from '../router'

vi.mock('../push', async (original) => ({ ...await original<typeof import('../push')>(), keepPushInStep: vi.fn(() => Promise.resolve()), pausePush: vi.fn(() => Promise.resolve()) }))

enableAutoUnmount(afterEach)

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

/** The app on the screen Notities; signing out fails at the server. */
async function openNotes() {
  const calls = stubFetch({ 'GET /api/me': [200, { ...owner, modules: {} }], 'GET /api/pwa/notes': [200, { open: [], done: [] }], 'POST /api/auth/logout': [500, {}] })
  const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
  await router.push('/notities')
  const wrapper = mount(PwaApp, { global: { plugins: [router] }, attachTo: document.body })
  await vi.waitFor(() => { expect(wrapper.find('textarea').exists()).toBe(true) })
  return { wrapper, router, calls }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('PwaApp', () => {
  let restoreDialog: () => void

  beforeEach(() => {
    restoreDialog = stubDialogMethods()
    resetSessionForTests()
  })

  afterEach(() => {
    restoreDialog()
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

  it.each([
    ['the session has ended', [401, { message: 'Unauthenticated.' }], '/app/inloggen?terug=%2Fpwa%2F'],
    ['2FA has to be set up first', [200, { ...owner, two_factor_missing: true }], '/app/beveiliging'],
  ] as const)('leaves when the app comes back and %s', async (_, answer, address) => {
    await mountApp({ 'GET /api/me': [200, { ...owner, modules: {} }] })
    const replace = vi.fn()
    vi.stubGlobal('location', { pathname: '/pwa/', search: '', replace })
    stubFetch({ 'GET /api/me': [...answer] })
    document.dispatchEvent(new Event('visibilitychange'))
    await vi.waitFor(() => { expect(replace).toHaveBeenCalledWith(address) })
  })

  it('updates the number at Aanvragen on every screen when the app comes back, but not over unsaved text (Melding: TAK-0691)', async () => {
    const { wrapper } = await openNotes()
    expect(wrapper.find('.pwa-tab-count').exists()).toBe(false)
    // Without planning and work orders Aanvragen is in the bar.
    const me = (count: number) => stubFetch({ 'GET /api/me': [200, { ...owner, modules: { planning: false, werkorders: false }, inquiries_shop: count }], 'GET /api/pwa/notes': [200, { open: [], done: [] }] })
    me(2)
    document.dispatchEvent(new Event('visibilitychange'))
    await vi.waitFor(() => { expect(wrapper.get('.pwa-tab-count').text()).toBe('2 te beantwoorden') })

    await wrapper.get('textarea').setValue('Bel de leverancier')
    const calls = me(5)
    document.dispatchEvent(new Event('visibilitychange'))
    await flushPromises()
    expect(calls).not.toContain('GET /api/me')
  })

  it('says so when the role has no right Mobiele app', async () => {
    const wrapper = await mountApp({ 'GET /api/me': [200, { ...owner, rights: ['artikelen.inzien'] }] })
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('Geen toegang tot de mobiele app')
    })
    expect(wrapper.find('.pwa-tabs').exists()).toBe(false)
  })

  it('says so when the module is off', async () => {
    const wrapper = await mountApp({ 'GET /api/me': [200, { ...owner, modules: { pwa: false } }] })
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('Mobiele app staat uit')
    })
  })

  it('shows only the screens of the app: menu, shortcuts and search hits the app can open', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const article = '0193b3a0-0000-7000-8000-000000000001'
    const wrapper = await mountApp({
      'GET /api/me': [200, { ...owner, rights: ['mobiel.app', 'mobiel.inkoop', 'mobiel.artikelen', 'inkoop.bewerken', 'mobiel.magazijn', 'mobiel.voorraad', 'voorraad.bewerken'], modules: {} }],
      'GET /api/purchasing/attention': [200, { attention: [], recent: [] }],
      'GET /api/search?q=dru': [200, { groups: [
        { key: 'artikelen', title: 'Artikelen', items: [{ id: article, title: 'Druppelslang', subtitle: '073018', href: `/artikelen/artikel/${article}` }] },
        { key: 'klanten', title: 'Klanten', items: [{ id: 'k1', title: 'Jansen', subtitle: '', href: '/klanten/k1' }] },
      ] }],
    })
    await vi.waitFor(() => {
      expect(wrapper.find('.pwa-tabs').exists()).toBe(true)
    })
    const menu = wrapper.get('.pwa-tabs')
    expect(menu.findAll('a.pwa-tab').map((link) => link.text())).toEqual(['Start', 'Voorraad', 'Inkoop', 'Picken'])
    expect(menu.findAll('a').every((link) => !(link.attributes('href') ?? '').startsWith('/app'))).toBe(true)
    expect(wrapper.findAll('.pwa-tile').map((tile) => tile.find('strong').text())).toEqual(['Gesprek vastleggen', 'Ontvangen', 'Tellen', 'Notities'])
    expect(wrapper.get('a.brand').attributes('href')).toBe('/')
    expect(wrapper.get('a.brand').text()).toBe('AquaTech Hub')

    await wrapper.get('.pwa-search-input').setValue('dru')
    vi.advanceTimersByTime(300)
    await flushPromises()
    expect(wrapper.findAll('.pwa-result').map((hit) => hit.attributes('href'))).toEqual([`/artikelen/${article}`])
    expect(wrapper.text()).not.toContain('Jansen')
  })

  it('explains once how to put the app on the home screen', async () => {
    window.localStorage.removeItem('aquatech_pwa_install_tip_seen')
    const wrapper = await mountApp({ 'GET /api/me': [200, { ...owner, rights: ['mobiel.app'], modules: {} }] })
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('Zet de app op je beginscherm')
    })
    const done = wrapper.findAll('button').find((button) => button.text() === 'Begrepen')
    await done?.trigger('click')
    expect(wrapper.text()).not.toContain('Zet de app op je beginscherm')
    expect(window.localStorage.getItem('aquatech_pwa_install_tip_seen')).not.toBeNull()
  })

  it('opens the account popup with Uitloggen from the user name', async () => {
    const wrapper = await mountApp({ 'GET /api/me': [200, { ...owner, modules: {} }] })
    await vi.waitFor(() => {
      expect(wrapper.find('.pwa-user').exists()).toBe(true)
    })
    expect(wrapper.find('.pwa-account').exists()).toBe(false)
    await wrapper.get('.pwa-user').trigger('click')
    expect(wrapper.get('.pwa-account').text()).toContain('Uitloggen')
  })

  it('asks before leaving a screen with typed input, also when signing out', async () => {
    const { wrapper, router, calls } = await openNotes()
    await wrapper.get('textarea').setValue('Slang bestellen')

    const left = router.push('/')
    await flushPromises()
    expect(wrapper.text()).toContain('Nieuwe taak of notitie')
    await button(wrapper, 'Blijven').trigger('click')
    await left
    expect(router.currentRoute.value.name).toBe('pwa-notes')
    expect(wrapper.get<HTMLTextAreaElement>('textarea').element.value).toBe('Slang bestellen')

    await wrapper.get('.pwa-user').trigger('click')
    await button(wrapper, 'Uitloggen').trigger('click')
    await flushPromises()
    await button(wrapper, 'Blijven').trigger('click')
    await flushPromises()
    expect(calls).not.toContain('POST /api/auth/logout')
  })

  it('says that signing out failed and turns the notifications on again, once more when the connection is back', async () => {
    const { wrapper } = await openNotes()
    const again = vi.mocked(keepPushInStep)
    again.mockClear()
    await wrapper.get('.pwa-user').trigger('click')
    await button(wrapper, 'Uitloggen').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toContain('Uitloggen is niet gelukt. Je bent nog ingelogd.')
    expect(again).toHaveBeenCalledTimes(1)
    window.dispatchEvent(new Event('online'))
    window.dispatchEvent(new Event('online'))
    expect(again).toHaveBeenCalledTimes(2)
  })
})
