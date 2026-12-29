import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import type { SettingsMap } from '@/api/settings'

import MicrosoftInloggenView from '../MicrosoftInloggenView.vue'

const SESSION = 'b'.repeat(32)
const base = '/api/admin/microsoft-login'
const text = { type: 'text' as const, value: '', default: '', set: false, hint: null, min: null, max: 64, options: [] }
const settings: SettingsMap = {
  microsoftLoginTenantId: text,
  microsoftLoginClientId: text,
  microsoftLoginSecret: { ...text, type: 'secret', value: null, default: null },
  microsoftLoginSecretUntil: text,
  microsoftLoginTrustMfa: { ...text, type: 'bool', value: false, default: false },
}
const off = { configured: false, redirect_uri: 'https://hub.example.nl/app/microsoft', secret_until: null }

async function mountWith(routes: Routes) {
  const calls = stubFetch({ 'GET /api/admin/settings': [200, { data: settings }], ...routes })
  const wrapper = mount(MicrosoftInloggenView, { attachTo: document.body })
  await flushPromises()
  return { calls, wrapper }
}

describe('MicrosoftInloggenView', () => {
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows that it is off, the four fields and the address for an own registration', async () => {
    const { wrapper } = await mountWith({ [`GET ${base}`]: [200, off] })
    expect(wrapper.text()).toContain('Inloggen met Microsoft staat uit')
    expect(wrapper.text()).toContain('https://hub.example.nl/app/microsoft')
    for (const label of ['Tenant-id', 'Client-id', 'Clientgeheim', 'Geheim geldig tot']) expect(wrapper.text()).toContain(label)
  })

  it('leaves the second step to Microsoft only after a tick, with the condition next to it', async () => {
    const { calls, wrapper } = await mountWith({ [`GET ${base}`]: [200, off], 'PUT /api/admin/settings': [200, { data: settings }] })
    const tick = wrapper.get<HTMLInputElement>('input[name="microsoftLoginTrustMfa"]')
    expect(tick.element.checked).toBe(false)
    expect(wrapper.text()).toContain('Zet dit alleen aan als Microsoft voor al je accounts een tweede stap (MFA) verplicht.')
    await tick.setValue(true)
    await wrapper.get('form#settings-form').trigger('submit')
    await flushPromises()
    expect(calls.sent('PUT /api/admin/settings')).toEqual({ microsoftLoginTrustMfa: true })
  })

  it('warns in the last month of the secret and when the day is unknown', async () => {
    vi.useFakeTimers({ now: new Date('2026-12-28T10:00:00Z'), toFake: ['Date'] })
    const shown = async (until: string | null) => (await mountWith({ [`GET ${base}`]: [200, { ...off, configured: true, secret_until: until }] })).wrapper.get('.ui-alert')
    expect((await shown('2027-12-12')).text()).toContain('geldig tot 12 december 2027.')
    expect((await shown('2027-12-12')).classes()).toContain('ui-alert--success')
    expect((await shown('2027-01-10')).classes()).toContain('ui-alert--warning')
    expect((await shown(null)).text()).toContain('is niet bekend')
  })

  it('sets itself up with its own registration and reloads the state', async () => {
    vi.useFakeTimers()
    const routes: Routes = {
      [`GET ${base}`]: [200, off],
      [`POST ${base}/setup`]: [200, { id: SESSION, userCode: 'WXYZ-1234', verificationUri: 'https://microsoft.com/devicelogin', expiresIn: 900, interval: 5 }],
      [`POST ${base}/setup/${SESSION}/poll`]: [200, { status: 'done', expiresAt: '2027-12-14T10:00:00Z', organization: 'Voorbeeld BV' }],
    }
    const { wrapper } = await mountWith(routes)
    await wrapper.findAll('button').find((button) => button.text() === 'Automatisch inrichten met Microsoft')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('WXYZ-1234')

    routes[`GET ${base}`] = [200, { ...off, configured: true, secret_until: '2027-12-14' }]
    await vi.advanceTimersByTimeAsync(5000)
    await flushPromises()
    expect(wrapper.text()).toContain('Ingesteld voor Voorbeeld BV')
    expect(wrapper.text()).toContain('Koppel nu je eigen account in Mijn profiel.')
  })
})
