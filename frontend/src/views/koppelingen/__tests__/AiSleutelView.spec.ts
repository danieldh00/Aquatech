import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { settingsMap } from '@/__tests__/settings-fixtures'

import AiSleutelView from '../AiSleutelView.vue'

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(AiSleutelView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('AiSleutelView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows only the AI settings, never the key itself', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/settings': [200, { data: settingsMap }] })
    expect(wrapper.text()).toContain('API-sleutel van Anthropic')
    expect(wrapper.text()).toContain('Ingesteld (…abcd)')
    expect(wrapper.text()).not.toContain('Mollie')
    expect((wrapper.get('input[type="password"]').element as HTMLInputElement).value).toBe('')
  })

  it('clears the key with Wissen', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/settings': [200, { data: settingsMap }],
      'PUT /api/admin/settings': [200, { data: settingsMap }],
    })
    await button(wrapper, 'Wissen').trigger('click')
    await flushPromises()
    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(typeof call?.[1]?.body === 'string' ? call[1].body : 'null')).toEqual({ anthropicApiKey: '' })
  })

  it('tests the key and shows the model it answered for, or the readable refusal', async () => {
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
})
