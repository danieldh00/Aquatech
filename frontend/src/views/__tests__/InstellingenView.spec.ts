import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { settingsMap } from '@/__tests__/settings-fixtures'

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

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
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
    expect(wrapper.text()).toContain('Ingesteld (…abcd)')
    const secret = wrapper.get('input[type="password"]').element as HTMLInputElement
    expect(secret.value).toBe('')
  })

  it('sends a test mail to the own address and shows where the mail settings come from', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'GET /api/admin/mail': [200, { source: 'settings', import: { at: '2026-12-12T10:00:00Z', complete: true, secret: 'imported' } }],
      'POST /api/admin/mail/test': [202, { message: 'Testmail in de wachtrij gezet naar beheer@example.test.', source: 'settings' }],
    })
    expect(wrapper.text()).toContain('De mail gaat via de gegevens hierboven.')
    expect(wrapper.text()).toContain('Overgenomen uit de oude app op 12-12-2026.')
    await button(wrapper, 'Testmail sturen').trigger('click')
    await flushPromises()
    expect((fetchSpy.mock.calls as [string, RequestInit | undefined][]).some(([url, init]) => url.endsWith('/api/admin/mail/test') && init?.method === 'POST')).toBe(true)
    expect(wrapper.text()).toContain('Testmail in de wachtrij gezet')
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

  it('clears a secret with Wissen', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'PUT /api/admin/settings': [200, { data: settingsMap }],
    })
    await button(wrapper, 'Wissen').trigger('click')
    await flushPromises()
    expect(sentBody(fetchSpy)).toEqual({ anthropicApiKey: '' })
  })

  it('tests the AI key and shows the model it answered for, or the readable refusal', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'POST /api/admin/settings/test-ai': [200, { model: 'claude-opus-5-5' }],
    })
    await button(wrapper, 'Sleutel testen').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('De sleutel werkt (model claude-opus-5-5).')

    stubFetch({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'POST /api/admin/settings/test-ai': [422, { message: 'Ongeldig', errors: { anthropicApiKey: ['De API-sleutel wordt geweigerd.'] } }],
    })
    await button(wrapper, 'Sleutel testen').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('De API-sleutel wordt geweigerd.')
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
})
