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
    expect(wrapper.text()).toContain('Ingesteld (…wxyz)')
    expect(wrapper.text()).not.toContain('Anthropic')
    expect(wrapper.text()).not.toContain('Microsoft Graph')
    const secret = wrapper.get('input[type="password"]').element as HTMLInputElement
    expect(secret.value).toBe('')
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
    expect(sentBody(fetchSpy)).toEqual({ mollieApiKey: '' })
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
