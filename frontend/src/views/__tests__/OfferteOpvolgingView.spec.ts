import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'

import OfferteOpvolgingView from '../OfferteOpvolgingView.vue'

const setting = { enabled: false, after_days: 7, max_reminders: 1, quotes_on: true, mail_ready: true, address_ready: true }

async function mountWith(routes: Routes) {
  stubFetch(routes)
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(OfferteOpvolgingView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

function putBody(fetchSpy: ReturnType<typeof vi.spyOn>): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
  return JSON.parse(call?.[1]?.body as string)
}

describe('OfferteOpvolgingView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the days and the number of reminders', async () => {
    const { wrapper } = await mountWith({ 'GET /api/admin/quote-follow-up': [200, setting] })
    expect(wrapper.text()).toContain('Offerte-opvolging in deze omgeving')
    expect((wrapper.get('input[type="checkbox"]').element as HTMLInputElement).checked).toBe(false)
    expect((wrapper.get('input[inputmode="numeric"]').element as HTMLInputElement).value).toBe('7')
  })

  it('saves the switch, the days and the number of reminders', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'GET /api/admin/quote-follow-up': [200, setting],
      'PUT /api/admin/quote-follow-up': [200, { ...setting, enabled: true, after_days: 10, max_reminders: 2 }],
    })
    await wrapper.get('input[type="checkbox"]').setValue(true)
    await wrapper.get('input[inputmode="numeric"]').setValue('10')
    await wrapper.get('select').setValue('2')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(putBody(fetchSpy)).toEqual({ enabled: true, after_days: 10, max_reminders: 2 })
    expect(wrapper.text()).toContain('De offerte-opvolging is opgeslagen.')
  })

  it('says what the reminders wait for and shows a field error', async () => {
    const { wrapper } = await mountWith({
      'GET /api/admin/quote-follow-up': [200, { ...setting, enabled: true, mail_ready: false, address_ready: false }],
      'PUT /api/admin/quote-follow-up': [422, { message: 'Ongeldig', errors: { after_days: ['Kies tussen 2 en 60 dagen.'] } }],
    })
    expect(wrapper.text()).toContain('er is nog geen mailaccount ingesteld')
    expect(wrapper.text()).toContain('het openbare adres van de app is nog niet ingevuld')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Kies tussen 2 en 60 dagen.')
  })
})
