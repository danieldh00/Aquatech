import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch } from '@/__tests__/fake-api'

import NieuweAanmeldingenView from '../NieuweAanmeldingenView.vue'
import { klantenRouter } from './klanten-router'

const BASIS = '0193a1c2-7d4e-7f00-8a00-00000000d001'
const INSTALLER = '0193a1c2-7d4e-7f00-8a00-00000000d002'
const VALID = '0193a1c2-7d4e-7f00-8a00-00000000a001'
const ERROR = '0193a1c2-7d4e-7f00-8a00-00000000a002'

const signUp = (id: string, fields: Record<string, unknown>) => ({
  id, name: 'Jan', company_name: null, email: null, kvk_number: null, vat_number: null, vat_status: null,
  requested_at: '2026-12-13T09:00:00Z', customer_group: 'particulier', price_group_id: null, ...fields,
})

const list = {
  groups: [{ id: BASIS, name: 'Basis' }, { id: INSTALLER, name: 'Installateur S' }],
  data: [
    signUp(VALID, { company_name: 'Groen Installatie B.V.', kvk_number: '12345678', vat_number: 'NL001234567B01', vat_status: 'geldig', customer_group: 'zakelijk', price_group_id: BASIS }),
    signUp(ERROR, { name: 'J. Jansen', vat_number: 'NL009999999B01', vat_status: 'onbereikbaar' }),
  ],
}

beforeEach(() => signIn())

describe('NieuweAanmeldingenView', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('shows each sign-up with its VIES status and current price and places it with one choice', async () => {
    stubFetch({ 'GET /api/price-agreements/sign-ups': [200, list], [`POST /api/price-agreements/sign-ups/${ERROR}`]: [200, { data: [list.data[0]] }] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const router = await klantenRouter('/klanten/aanmeldingen')
    const wrapper = mount(NieuweAanmeldingenView, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()

    const text = wrapper.text()
    expect(text).toContain('In te delen (2)')
    expect(text).toContain('Groen Installatie B.V.')
    expect(text).toContain('geldig')
    expect(text).toContain('VIES niet bereikbaar')
    expect(text).toContain('Particulier')
    // The valid one shows its group; a new one is proposed Basis.
    expect((wrapper.get(`#signup-${VALID}`).element as HTMLSelectElement).value).toBe(BASIS)
    await wrapper.get(`#signup-${ERROR}`).setValue(INSTALLER)

    const buttons = wrapper.findAll('button').filter((button) => button.text() === 'Indelen')
    await buttons[1]?.trigger('click')
    await flushPromises()

    const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'POST')
    expect(JSON.parse(call?.[1]?.body as string)).toEqual({ price_group_id: INSTALLER })
    expect(wrapper.text()).toContain('In te delen (1)')
    expect(wrapper.text()).toContain('J. Jansen is ingedeeld.')
    wrapper.unmount()
  })
})
