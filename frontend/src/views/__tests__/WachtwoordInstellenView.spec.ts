import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import WachtwoordInstellenView from '../WachtwoordInstellenView.vue'

const stub = { template: '<div />' }

async function mountAt(path: string, routes: Routes = {}) {
  const calls = stubFetch({ 'GET /sanctum/csrf-cookie': [204], ...routes })
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/inloggen', name: 'login', component: stub },
      { path: '/wachtwoord-instellen', name: 'set-password', component: WachtwoordInstellenView },
    ],
  })
  await router.push(path)
  const wrapper = mount(WachtwoordInstellenView, { global: { plugins: [router] } })
  await flushPromises()
  return { router, wrapper, calls, fetchSpy }
}

async function fill(wrapper: ReturnType<typeof mount>) {
  const inputs = wrapper.findAll('input[type="password"]')
  await inputs[0]?.setValue('een heel lang wachtwoord')
  await inputs[1]?.setValue('een heel lang wachtwoord')
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

describe('WachtwoordInstellenView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
  })

  it('takes the token out of the address and keeps it in memory only', async () => {
    const { router, wrapper, fetchSpy } = await mountAt('/wachtwoord-instellen?token=geheim&email=bram%40example.com', {
      'POST /api/team/set-password': [200, { message: 'Je wachtwoord is ingesteld.' }],
    })
    expect(router.currentRoute.value.fullPath).toBe('/wachtwoord-instellen')
    expect(wrapper.text()).toContain('bram@example.com')

    await fill(wrapper)
    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([url]) => url === '/api/team/set-password')
    const body = call?.[1]?.body
    expect(typeof body === 'string' ? JSON.parse(body) : null).toEqual({
      token: 'geheim',
      email: 'bram@example.com',
      password: 'een heel lang wachtwoord',
      password_confirmation: 'een heel lang wachtwoord',
    })
    expect(router.currentRoute.value.fullPath).toBe('/inloggen?wachtwoord=ingesteld')
  })

  it('shows the password rules and a refused password at the field', async () => {
    const { wrapper } = await mountAt('/wachtwoord-instellen?token=t&email=a%40example.com', {
      'POST /api/team/set-password': [422, { message: 'x', errors: { password: ['Het wachtwoord moet minstens 12 tekens hebben.'] } }],
    })
    expect(wrapper.text()).toContain('Minimaal 12 tekens.')
    await fill(wrapper)
    expect(wrapper.text()).toContain('Het wachtwoord moet minstens 12 tekens hebben.')
    expect((wrapper.findAll('input[type="password"]')[0]?.element as HTMLInputElement).value).toBe('')
  })

  it('reports an expired link as a message, not as a field', async () => {
    const { wrapper } = await mountAt('/wachtwoord-instellen?token=t&email=a%40example.com', {
      'POST /api/team/set-password': [422, { message: 'x', errors: { email: ['Deze link is ongeldig of verlopen.'] } }],
    })
    await fill(wrapper)
    expect(wrapper.get('[role="alert"]').text()).toBe('Deze link is ongeldig of verlopen.')
  })

  it('explains an incomplete link and offers no form', async () => {
    const { wrapper, calls } = await mountAt('/wachtwoord-instellen?email=a%40example.com')
    expect(wrapper.text()).toContain('Deze link is onvolledig.')
    expect(wrapper.findAll('input')).toHaveLength(0)
    expect(calls).toEqual([])
  })
})
