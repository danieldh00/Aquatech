import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { fakeApi, owner, stubFetch, type Routes } from '@/__tests__/fake-api'
import { settingsMap } from '@/__tests__/settings-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'

import InstellingenView from '../InstellingenView.vue'

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(InstellingenView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

function sentBody(fetchSpy: ReturnType<typeof vi.spyOn>): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
  const body = call?.[1]?.body
  return typeof body === 'string' ? JSON.parse(body) : null
}

describe('InstellingenView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the settings per section and never the secret itself', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/settings': [200, { data: settingsMap }] })
    expect(wrapper.text()).toContain('Bewaartermijnen')
    expect(wrapper.text()).not.toContain('Anthropic')
    expect(wrapper.text()).not.toContain('Microsoft Graph')
    // Melding: TAK-0328: Mollie lives under Beheer > Koppelingen > Betalen (Mollie) now.
    expect(wrapper.text()).not.toContain('Mollie')
    expect(wrapper.text()).not.toContain('Webadres van de webshop')
    expect(wrapper.find('input[type="password"]').exists()).toBe(false)
  })

  it('sends only what changed', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'PUT /api/admin/settings': [200, { data: settingsMap }],
    })
    await wrapper.get('input[name="debugMode"]').setValue(true)
    await wrapper.get('input[type="number"]').setValue('400')
    await wrapper.get('#settings-form').trigger('submit')
    await flushPromises()
    expect(sentBody(fetchSpy)).toEqual({ debugMode: true, auditRetentionDays: 400 })
    expect(wrapper.text()).toContain('De instellingen zijn opgeslagen.')
  })

  it('shows a field error from the server', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'PUT /api/admin/settings': [422, { message: 'Ongeldig', errors: { auditRetentionDays: ['Te laag.'] } }],
    })
    await wrapper.get('input[type="number"]').setValue('1')
    await wrapper.get('#settings-form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Te laag.')
    expect(wrapper.text()).toContain('Controleer de gemarkeerde velden.')
  })

  it('shows a load error', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/settings': [500, { message: 'Kapot' }] })
    expect(wrapper.text()).toContain('De instellingen konden niet worden geladen')
  })

  it('offers the colleagues as default for customer notes and sends the chosen one', async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, modules: { pwa: true, 'pwa-klantnotities': true } }] }))
    const justin = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/settings': [
        200,
        {
          data: {
            ...settingsMap,
            pwaAttentionDays: { type: 'int', value: 7, default: 7, set: false, hint: null, min: 1, max: 60, options: [] },
            customerNoteDefaultUser: { type: 'text', value: '', default: '', set: false, hint: null, min: null, max: null, options: [] },
          },
        },
      ],
      'GET /api/team/users?status=actief&page=1&per_page=100': [200, { data: [{ id: justin, name: 'Justin', email: 'j@example.nl', phone: null, role: { key: 'beheerder', name: 'Beheerder' }, rights_added: [], rights_removed: [], disabled: false, disabled_at: null, invite_pending: false, two_factor_enabled: false }], total: 1, page: 1, per_page: 100 }],
      'PUT /api/admin/settings': [200, { data: settingsMap }],
    })
    expect(wrapper.text()).toContain('Standaard collega voor klantnotities')
    await wrapper.findAll('select')[wrapper.findAll('select').length - 1]?.setValue(justin)
    await wrapper.get('#settings-form').trigger('submit')
    await flushPromises()
    expect(sentBody(fetchSpy)).toEqual({ customerNoteDefaultUser: justin })
  })
})
