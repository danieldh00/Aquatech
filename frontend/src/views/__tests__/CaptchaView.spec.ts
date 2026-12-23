import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import CaptchaView from '../CaptchaView.vue'

const setting = {
  enabled: true, provider: 'recaptcha', site_key: '6LcAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA', min_score: 0.7,
  on_unreachable: 'allow', secret_set: true, active: true, switched_off: false,
}

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(CaptchaView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

function putBody(fetchSpy: ReturnType<typeof vi.spyOn>): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
  return JSON.parse(call?.[1]?.body as string)
}

describe('CaptchaView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the taken-over setting without the secret', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/captcha': [200, { captcha: setting }] })
    expect(wrapper.text()).toContain('Actief')
    expect(wrapper.text()).toContain('Ingesteld. Leeg laten om hem te houden.')
    expect((wrapper.get('input[type="password"]').element as HTMLInputElement).value).toBe('')
  })

  it('saves with an empty secret as null and warns when the provider does not know a new one', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/captcha': [200, { captcha: setting }],
      'PUT /api/admin/captcha': [200, { captcha: setting, secret_check: 'invalid' }],
    })
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(putBody(fetchSpy)).toEqual({
      enabled: true, provider: 'recaptcha', site_key: setting.site_key, min_score: 0.7, on_unreachable: 'allow', secret: null,
    })
    expect(wrapper.text()).toContain('De captcha is opgeslagen.')
    expect(wrapper.text()).toContain('kent deze geheime sleutel niet')
  })

  it('tests the stored secret at the provider', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/captcha': [200, { captcha: setting }],
      'POST /api/admin/captcha/test': [200, { result: 'ok' }],
    })
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Sleutel testen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('De dienst kent de geheime sleutel.')

    stubFetch({ 'GET /api/admin/captcha': [200, { captcha: setting }], 'POST /api/admin/captcha/test': [200, { result: 'invalid' }] })
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Sleutel testen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('kent deze geheime sleutel niet')
  })

  it('shows a field error from the server', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/captcha': [200, { captcha: { ...setting, secret_set: false, enabled: false, active: false } }],
      'PUT /api/admin/captcha': [422, { message: 'Ongeldig', errors: { secret: ['Vul de geheime sleutel in om de captcha aan te zetten.'] } }],
    })
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Vul de geheime sleutel in')
  })

  it('refuses a score it cannot read instead of saving another one', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/captcha': [200, { captcha: setting }],
      'PUT /api/admin/captcha': [200, { captcha: setting, secret_check: null }],
    })
    const score = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '0,7')
    await score?.setValue('hoog')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(fetchSpy.mock.calls.some(([, init]) => init?.method === 'PUT')).toBe(false)
    expect(wrapper.text()).toContain('Geen geldig getal')

    await score?.setValue('0,9')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(putBody(fetchSpy)).toMatchObject({ min_score: 0.9 })
  })
})
