import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { settingsMap } from '@/__tests__/settings-fixtures'

import MollieView from '../MollieView.vue'

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(MollieView, { attachTo: document.body })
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

// Melding: TAK-0328: the Mollie settings moved from Instellingen to their own screen under Koppelingen.
describe('MollieView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the stored key as set (never the key itself) and only the Mollie settings', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/settings': [200, { data: settingsMap }] })
    expect(wrapper.text()).toContain('API-sleutel van Mollie')
    expect(wrapper.text()).toContain('Webadres van de webshop')
    expect(wrapper.text()).toContain('Ingesteld (…wxyz)')
    expect(wrapper.text()).not.toContain('Anthropic')
    expect(wrapper.text()).not.toContain('Bewaartermijnen')
    expect((wrapper.get('input[type="password"]').element as HTMLInputElement).value).toBe('')
  })

  it('saves the web address under the same setting as before', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'PUT /api/admin/settings': [200, { data: settingsMap }],
    })
    await wrapper.get('input[type="url"]').setValue('https://shop.example.nl/')
    await wrapper.get('#settings-form').trigger('submit')
    await flushPromises()
    expect(sentBody(fetchSpy)).toEqual({ shopPublicUrl: 'https://shop.example.nl/' })
  })

  it('clears the key with Wissen', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'PUT /api/admin/settings': [200, { data: settingsMap }],
    })
    await button(wrapper, 'Wissen').trigger('click')
    await flushPromises()
    expect(sentBody(fetchSpy)).toEqual({ mollieApiKey: '' })
  })
})
