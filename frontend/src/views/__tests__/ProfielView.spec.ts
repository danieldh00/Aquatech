import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import TwoFactorSetup from '@/components/security/TwoFactorSetup.vue'
import { refreshSession, resetSessionForTests } from '@/session'

import ProfielView from '../ProfielView.vue'

const profile = { name: 'Bea', email: 'bea@example.com', phone: '', start_page: '', mail_copy: false }

async function mountView() {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', name: 'home', component: { template: '<p />' } }, { path: '/facturen', name: 'invoices', component: { template: '<p />' } }, { path: '/profiel', name: 'security', component: { template: '<p />' } }] })
  const wrapper = mount(ProfielView, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('ProfielView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetSessionForTests()
  })

  it('asks for the current password only when the e-mail address changes, and saves', async () => {
    const calls = stubFetch({ 'GET /api/me': [200, owner], 'GET /api/account/profile': [200, profile], 'PUT /api/account/profile': [200, { ...profile, email: 'nieuw@example.com' }] })
    await refreshSession()
    const wrapper = await mountView()
    expect(wrapper.text()).not.toContain('Huidig wachtwoord (nodig bij een ander e-mailadres)')
    await wrapper.find('input[type="email"]').setValue('nieuw@example.com')
    expect(wrapper.text()).toContain('Huidig wachtwoord (nodig bij een ander e-mailadres)')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('PUT /api/account/profile')
    expect(wrapper.text()).toContain('Je gegevens zijn opgeslagen.')
  })

  it('shows only the 2FA setup, without loading the profile, while 2FA is not confirmed', async () => {
    const calls = stubFetch({ 'GET /api/me': [200, { ...owner, two_factor_enabled: false, two_factor_missing: true }] })
    await refreshSession()
    const wrapper = await mountView()
    expect(calls).not.toContain('GET /api/account/profile')
    expect(wrapper.text()).not.toContain('kon niet worden geladen')
    expect(wrapper.find('form').exists()).toBe(false)
  })

  it('loads the profile and offers 2FA to someone who does not need it', async () => {
    const calls = stubFetch({ 'GET /api/me': [200, { ...owner, two_factor_enabled: false, two_factor_missing: false }], 'GET /api/account/profile': [200, profile] })
    await refreshSession()
    const wrapper = await mountView()
    expect(calls).toContain('GET /api/account/profile')
    expect(wrapper.text()).toContain('Tweestapsverificatie instellen')
    expect(wrapper.text()).not.toContain('is verplicht')
    expect(wrapper.find('#new-password').exists()).toBe(true)
    expect(wrapper.text()).toContain('Overal elders uitloggen')
  })

  it('loads the profile once 2FA gets confirmed on this page', async () => {
    const me = { ...owner, two_factor_enabled: false, two_factor_missing: true }
    const calls = stubFetch({ 'GET /api/me': [200, me], 'GET /api/account/profile': [200, profile] })
    await refreshSession()
    const wrapper = await mountView()
    expect(calls).not.toContain('GET /api/account/profile')
    me.two_factor_enabled = true
    me.two_factor_missing = false
    wrapper.findComponent(TwoFactorSetup).vm.$emit('changed')
    await flushPromises()
    expect(calls).toContain('GET /api/account/profile')
    expect((wrapper.find('input[type="email"]').element as HTMLInputElement).value).toBe('bea@example.com')
  })

  it('shows the read-only info rows and saves the preferences card without the unsaved personal data', async () => {
    const info = { ...profile, username: 'bea@example.com', role: 'Beheerder', created_at: '2026-10-19T10:00:00+00:00', version: '1.77.7', recovery_codes_left: 8 }
    const bodies: unknown[] = []
    const calls = stubFetch({ 'GET /api/me': [200, owner], 'GET /api/account/profile': [200, info], 'PUT /api/account/profile': [200, { ...info, mail_copy: true }] })
    const stubbed = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT') bodies.push(init.body)
      return stubbed(input, init)
    })
    await refreshSession()
    const wrapper = await mountView()
    expect(wrapper.text()).toContain('Gebruikersnaam')
    expect(wrapper.text()).toContain('19 oktober 2026')
    expect(wrapper.text()).toContain('1.77.7')
    expect(wrapper.text()).toContain('Nog 8 herstelcodes over.')
    await wrapper.find('input[type="text"]').setValue('Onopgeslagen naam')
    await wrapper.find('input[type="checkbox"]').setValue(true)
    await wrapper.findAll('form')[1]?.trigger('submit')
    await flushPromises()
    expect(calls.filter((call) => call === 'PUT /api/account/profile')).toHaveLength(1)
    expect(JSON.parse(String(bodies[0]))).toMatchObject({ name: 'Bea', mail_copy: true })
    expect(wrapper.text()).toContain('Je voorkeuren zijn opgeslagen.')
  })

  it.each([true, false])('asks for a new password first when the server demands it, and opens the profile after that (2FA: %s)', async (enabled) => {
    const routes: Routes = { 'GET /api/me': [200, { ...owner, two_factor_enabled: enabled, two_factor_missing: false }], 'GET /api/account/profile': [403, { message: 'Kies eerst een nieuw wachtwoord.', code: 'password_change_required' }], 'PUT /api/auth/user/password': [200, {}] }
    stubFetch(routes)
    await refreshSession()
    const wrapper = await mountView()
    expect(wrapper.text()).toContain('Kies eerst een eigen wachtwoord.')
    expect(wrapper.text()).not.toContain('kon niet worden geladen')
    expect(wrapper.find('input[type="email"]').exists()).toBe(false)

    routes['GET /api/account/profile'] = [200, profile]
    await wrapper.get('#current-password').setValue('tijdelijk-wachtwoord')
    await wrapper.get('#new-password').setValue('een-lang-nieuw-wachtwoord')
    await wrapper.get('#repeat-password').setValue('een-lang-nieuw-wachtwoord')
    await wrapper.get('.pw-form').trigger('submit')
    await flushPromises()

    expect(wrapper.text()).not.toContain('Kies eerst een eigen wachtwoord.')
    expect(wrapper.text()).toContain('Je wachtwoord is gewijzigd.')
    expect(wrapper.find('input[type="email"]').exists()).toBe(true)
  })
})
