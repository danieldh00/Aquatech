import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { resetSessionForTests } from '@/session'

import LoginView from '../LoginView.vue'

const stub = { template: '<div />' }

async function mountAt(path: string, routes: Routes) {
  const calls = stubFetch(routes)
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: stub },
      { path: '/beveiliging', name: 'security', component: stub },
      { path: '/projecten', name: 'projects', component: stub },
      { path: '/inloggen', name: 'login', component: LoginView },
      { path: '/eerste-start', name: 'first-start', component: stub },
    ],
  })
  await router.push(path)
  const wrapper = mount(LoginView, { global: { plugins: [router] }, attachTo: document.body })
  return { calls, router, wrapper }
}

async function signIn(wrapper: ReturnType<typeof mount>) {
  await wrapper.get('#email').setValue('eigenaar@example.com')
  await wrapper.get('#password').setValue('een lang wachtwoord')
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

describe('LoginView', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('starts with Ingelogd blijven ticked when coming from the mobile app, and unticked otherwise', async () => {
    const fromApp = await mountAt('/inloggen?terug=%2Fpwa%2F', {})
    expect(fromApp.wrapper.get<HTMLInputElement>('input[type="checkbox"]').element.checked).toBe(true)
    fromApp.wrapper.unmount()
    const plain = await mountAt('/inloggen?terug=%2Fprojecten', {})
    expect(plain.wrapper.get<HTMLInputElement>('input[type="checkbox"]').element.checked).toBe(false)
  })

  it('confirms a password that was just set with an invitation', async () => {
    const { wrapper } = await mountAt('/inloggen?wachtwoord=ingesteld', {})
    expect(wrapper.get('[role="status"]').text()).toContain('Je wachtwoord is ingesteld.')
  })

  it('goes to the first-start screen while the server has no account yet', async () => {
    const { router } = await mountAt('/inloggen', { 'GET /api/setup': [200, { data: { open: true } }] })
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('first-start')
  })

  it('stays on the sign-in page when the first start is closed', async () => {
    const { router } = await mountAt('/inloggen', { 'GET /api/setup': [200, { data: { open: false } }] })
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('offers Microsoft only when the organisation uses it, and passes on where the person was going', async () => {
    const without = await mountAt('/inloggen', { 'GET /api/auth/microsoft': [200, { enabled: false }] })
    await flushPromises()
    expect(without.wrapper.text()).not.toContain('Inloggen met Microsoft')
    without.wrapper.unmount()

    const assign = vi.fn()
    vi.stubGlobal('location', { assign })
    const { calls, wrapper } = await mountAt('/inloggen?terug=/projecten', {
      'GET /api/auth/microsoft': [200, { enabled: true }],
      'POST /api/auth/microsoft': [200, { url: 'https://login.microsoftonline.com/t/oauth2/v2.0/authorize' }],
    })
    await flushPromises()
    await wrapper.get('input[type="checkbox"]').setValue(true)
    await wrapper.findAll('button').find((button) => button.text() === 'Inloggen met Microsoft')?.trigger('click')
    await flushPromises()
    expect(calls.sent('POST /api/auth/microsoft')).toEqual({ remember: true, choose: false, back: '/projecten' })
    expect(assign).toHaveBeenCalledWith('https://login.microsoftonline.com/t/oauth2/v2.0/authorize')
  })

  it('opens at the code after Microsoft without a second step, once', async () => {
    const { calls, router, wrapper } = await mountAt('/inloggen?stap=code&terug=/projecten', {
      'POST /api/auth/two-factor-challenge': [204],
      'GET /api/me': [200, owner],
    })
    await flushPromises()
    expect(document.activeElement?.id).toBe('code')
    expect(router.currentRoute.value.fullPath).toBe('/inloggen?terug=/projecten')
    await wrapper.get('#code').setValue('123456')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls.sent('POST /api/auth/two-factor-challenge')).toEqual({ code: '123456' })
    expect(router.currentRoute.value.fullPath).toBe('/projecten')
  })

  it('asks for the code, then returns to the requested page', async () => {
    const { router, wrapper } = await mountAt('/inloggen?terug=/projecten', {
      'POST /api/auth/login': [200, { two_factor: true }],
      'POST /api/auth/two-factor-challenge': [204],
      'GET /api/me': [200, owner],
    })
    await signIn(wrapper)
    expect(document.activeElement?.id).toBe('code')

    await wrapper.get('#code').setValue('123 456')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/projecten')
  })

  it('returns to the mobile app with a full page load', async () => {
    const assign = vi.fn()
    vi.stubGlobal('location', { assign })
    const { wrapper } = await mountAt('/inloggen?terug=/pwa/', {
      'POST /api/auth/login': [200, { two_factor: true }],
      'POST /api/auth/two-factor-challenge': [204],
      'GET /api/me': [200, owner],
    })
    await signIn(wrapper)
    await wrapper.get('#code').setValue('123 456')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(assign).toHaveBeenCalledWith('/pwa/')
  })

  it('sends the choice "Ingelogd blijven" along with the password', async () => {
    const { wrapper } = await mountAt('/inloggen', {
      'POST /api/auth/login': [200, { two_factor: true }],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    await wrapper.get('.remember input').setValue(true)
    await signIn(wrapper)

    const loginCall = fetchSpy.mock.calls.find(([url]) => typeof url === 'string' && url.endsWith('/api/auth/login'))
    const body = loginCall?.[1]?.body
    expect(typeof body === 'string' ? JSON.parse(body) : null).toMatchObject({ email: 'eigenaar@example.com', remember: true })
  })

  it('sends an owner without 2FA straight to the security page', async () => {
    const { router, wrapper } = await mountAt('/inloggen?terug=/projecten', {
      'POST /api/auth/login': [200, { two_factor: false }],
      'GET /api/me': [200, { ...owner, two_factor_enabled: false, two_factor_missing: true }],
    })
    await signIn(wrapper)
    expect(router.currentRoute.value.name).toBe('security')
  })

  it('shows a message when loading the session after sign-in fails', async () => {
    const { router, wrapper } = await mountAt('/inloggen', {
      'POST /api/auth/login': [200, { two_factor: false }],
      'GET /api/me': [500, {}],
    })
    await signIn(wrapper)
    expect(router.currentRoute.value.name).toBe('login')
    expect(wrapper.get('[role="alert"]').text()).not.toBe('')
    expect(wrapper.get('button[type="submit"]').attributes('disabled')).toBeUndefined()
  })

  it('switches to a recovery code', async () => {
    const { wrapper } = await mountAt('/inloggen', { 'POST /api/auth/login': [200, { two_factor: true }] })
    await signIn(wrapper)
    await wrapper.findAll('button').find((b) => b.text() === 'Een herstelcode gebruiken')?.trigger('click')
    expect(wrapper.get('label[for="code"]').text()).toBe('Herstelcode')
  })

  it('no longer speaks of Microsoft after going back to the password', async () => {
    const { wrapper } = await mountAt('/inloggen?stap=code', { 'POST /api/auth/login': [200, { two_factor: true }] })
    expect(wrapper.text()).toContain('Microsoft vroeg niet om een tweede stap')
    await wrapper.findAll('button').find((b) => b.text() === 'Terug naar inloggen')?.trigger('click')
    await signIn(wrapper)
    expect(wrapper.find('#code').exists()).toBe(true)
    expect(wrapper.text()).not.toContain('Microsoft vroeg niet')
  })

  it('goes back from the code to the password', async () => {
    const { wrapper } = await mountAt('/inloggen', { 'POST /api/auth/login': [200, { two_factor: true }] })
    await signIn(wrapper)
    await wrapper.findAll('button').find((b) => b.text() === 'Terug naar inloggen')?.trigger('click')
    expect(wrapper.find('#code').exists()).toBe(false)
    expect(wrapper.get<HTMLInputElement>('#password').element.value).toBe('')
  })

  it('shows a password field error under the password field', async () => {
    const { wrapper } = await mountAt('/inloggen', {
      'POST /api/auth/login': [422, { message: 'Invalid.', errors: { password: ['Vul je wachtwoord in.'] } }],
    })
    await signIn(wrapper)
    expect(wrapper.get('#password-error').text()).toBe('Vul je wachtwoord in.')
    expect(wrapper.get('#password').attributes('aria-describedby')).toBe('password-error')
    expect(wrapper.get('#email').attributes('aria-describedby')).toBeUndefined()
  })
})
