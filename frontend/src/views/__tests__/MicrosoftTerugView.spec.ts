import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner, signIn, stubFetch, type Routes } from '@/__tests__/fake-api'
import { resetSessionForTests } from '@/session'

import MicrosoftTerugView from '../MicrosoftTerugView.vue'

const stub = { template: '<div />' }

async function mountAt(path: string, routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: stub },
      { path: '/beveiliging', name: 'security', component: stub },
      { path: '/facturen', name: 'invoices', component: stub },
      { path: '/inloggen', name: 'login', component: stub },
      { path: '/microsoft', name: 'microsoft-return', component: MicrosoftTerugView },
    ],
  })
  await router.push(path)
  const wrapper = mount(MicrosoftTerugView, { global: { plugins: [router] } })
  await flushPromises()
  return { calls, router, wrapper }
}

const complete = 'POST /api/auth/microsoft/complete'

describe('MicrosoftTerugView', () => {
  beforeEach(() => {
    resetSessionForTests()
  })
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('hands the code over and opens the page the person came for', async () => {
    const { calls, router } = await mountAt('/microsoft?code=abc&state=xyz&session_state=1', {
      [complete]: [200, { status: 'signed_in', back: '/facturen' }],
      'GET /api/me': [200, owner],
    })
    expect(calls.sent(complete)).toEqual({ state: 'xyz', code: 'abc', error: null })
    expect(router.currentRoute.value.fullPath).toBe('/facturen')
  })

  it('never follows a return address outside the app', async () => {
    const { router } = await mountAt('/microsoft?code=abc&state=xyz', {
      [complete]: [200, { status: 'signed_in', back: '//example.com/' }],
      'GET /api/me': [200, owner],
    })
    expect(router.currentRoute.value.fullPath).toBe('/')
  })

  it('asks for the own code when Microsoft had no second step', async () => {
    const { router } = await mountAt('/microsoft?code=abc&state=xyz', { [complete]: [200, { status: 'code', back: '/facturen' }] })
    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query).toEqual({ stap: 'code', terug: '/facturen' })
  })

  it('goes back to the profile after linking', async () => {
    await signIn()
    const { router } = await mountAt('/microsoft?code=abc&state=xyz', { [complete]: [200, { status: 'linked' }] })
    expect(router.currentRoute.value.name).toBe('security')
    expect(router.currentRoute.value.query).toEqual({ microsoft: 'gekoppeld' })
  })

  it('shows a refusal, keeps the code out of the address and offers another account', async () => {
    const assign = vi.fn()
    vi.stubGlobal('location', { assign })
    const { calls, router, wrapper } = await mountAt('/microsoft?code=abc&state=xyz', {
      [complete]: [409, { message: 'Dit Microsoft-account is nog niet gekoppeld.', code: 'microsoft_not_linked' }],
      'POST /api/auth/microsoft': [200, { url: 'https://login.microsoftonline.com/t/oauth2/v2.0/authorize?x=1' }],
    })
    expect(wrapper.get('[role="alert"]').text()).toContain('nog niet gekoppeld')
    expect(wrapper.get('a').attributes('href')).toBe('/inloggen')
    expect(router.currentRoute.value.fullPath).toBe('/microsoft')

    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(calls.sent('POST /api/auth/microsoft')).toEqual({ remember: false, choose: true, back: '' })
    expect(assign).toHaveBeenCalledWith('https://login.microsoftonline.com/t/oauth2/v2.0/authorize?x=1')
  })

  it('leads a signed-in user back to the profile after a refused link', async () => {
    await signIn()
    const { wrapper } = await mountAt('/microsoft?error=access_denied&state=xyz', { [complete]: [409, { message: 'De inlog bij Microsoft is afgebroken.', code: 'microsoft_cancelled' }] })
    expect(wrapper.text()).toContain('afgebroken')
    expect(wrapper.get('a').attributes('href')).toBe('/beveiliging')
    expect(wrapper.find('button').exists()).toBe(false)
  })

  it('asks the server nothing without a state', async () => {
    const { calls, wrapper } = await mountAt('/microsoft', {})
    expect(calls).toEqual([])
    expect(wrapper.text()).toContain('geen geldige aanmelding')
  })
})
