import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import BetalenView from '../webshop/BetalenView.vue'

function putBody(fetchSpy: ReturnType<typeof vi.spyOn>): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
  return JSON.parse(call?.[1]?.body as string)
}

describe('BetalenView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the stored options and saves a change', async () => {
    const stored = { payment: { online: true, hold_hours: 24, payment_reminder: true, account_hold_days: 14 } }
    stubFetch({ 'GET /api/webshop/payment': [200, stored], 'PUT /api/webshop/payment': [200, { payment: { online: false, hold_hours: 48, payment_reminder: true, account_hold_days: 7 } }] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(BetalenView, { attachTo: document.body })
    await flushPromises()
    expect((wrapper.get('input[name="online"]').element as HTMLInputElement).checked).toBe(true)

    await wrapper.get('input[name="online"]').setValue(false)
    expect(wrapper.find('select').exists()).toBe(false)
    await wrapper.get('input[name="payment_reminder"]').setValue(false)
    await wrapper.get('input[inputmode="numeric"]').setValue('48')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(putBody(fetchSpy)).toEqual({ online: false, hold_hours: 48, payment_reminder: false, account_hold_days: 14 })
    expect(wrapper.text()).toContain('De betaalinstellingen zijn opgeslagen.')
  })

  it('refuses hold hours outside 1 to 168 without calling the server', async () => {
    stubFetch({ 'GET /api/webshop/payment': [200, { payment: { online: true, hold_hours: 24, payment_reminder: true, account_hold_days: 14 } }] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(BetalenView, { attachTo: document.body })
    await flushPromises()
    await wrapper.get('input[inputmode="numeric"]').setValue('200')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('1 tot 168')
    expect((fetchSpy.mock.calls as [string, RequestInit | undefined][]).some(([, init]) => init?.method === 'PUT')).toBe(false)
  })

  it('says that customers cannot pay by bank transfer without bank details', async () => {
    const payment = { online: true, hold_hours: 24, payment_reminder: true, account_hold_days: 14 }
    stubFetch({ 'GET /api/webshop/payment': [200, { payment, transfer_ready: false }] })
    const wrapper = mount(BetalenView, { global: { stubs: { RouterLink: { template: '<a><slot /></a>' } } } })
    await flushPromises()
    expect(wrapper.text()).toContain('Klanten kunnen nu niet kiezen voor vooraf overmaken per bank')
  })
})
