import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import GoExpressView from '../GoExpressView.vue'

const carrierId = '0193a1c2-7d4e-7f00-8a00-0000000c0001'
const carriers = { data: [{ id: carrierId, name: 'GO! Express', code: null, contact_name: null, email: null, phone: null, city: null, archived: false }], total: 1, page: 1, per_page: 200 }
const address = { name: '', street: '', house_number: '', postcode: '', city: '', country: 'NL', phone: '', email: '' }
const service = (key: string, label: string, code: string) => ({ key, label, code, max_girth_mm: null, max_length_mm: null, max_weight_grams: null, max_pallet_weight_grams: null })
const link = {
  enabled: false, test: true, username: '', customer_id: '', responsible_station: '', supplier_id: null, default_service: 'overnight',
  pickup_from: '13:00', pickup_to: '17:00', address, services: [service('overnight', 'Overnight', 'ON'), service('worldwide', 'Worldwide', 'INT'), service('letter', 'Letter', 'LET')],
  password_set: false, missing: ['gebruikersnaam'], ready: false,
}

describe('GO! Express', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('saves the link with limits in mm and grams and never shows the password back', async () => {
    const bodies: unknown[] = []
    const calls = stubFetch({
      'GET /api/admin/go-express': [200, { go: link }],
      'GET /api/suppliers?page=1&per_page=200': [200, carriers],
      'PUT /api/admin/go-express': [200, { go: { ...link, enabled: true, password_set: true, ready: true, missing: [] } }],
    })
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body))
      return realFetch(input, init)
    })
    const wrapper = mount(GoExpressView)
    await flushPromises()
    expect(wrapper.text()).toContain('Uit: transportopdrachten gaan niet naar GO!.')
    await wrapper.find('input[name="enabled"]').setValue(true)
    await wrapper.find('input[type="password"]').setValue('geheim')
    await wrapper.findAll('select')[0]?.setValue(carrierId)
    const girth = wrapper.findAll('input').find((input) => input.attributes('inputmode') === 'decimal')
    await girth?.setValue('300')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain('PUT /api/admin/go-express')
    expect(bodies[0]).toMatchObject({ enabled: true, password: 'geheim', supplier_id: carrierId })
    expect((bodies[0] as { services: unknown[] }).services[0]).toMatchObject({ key: 'overnight', code: 'ON', max_girth_mm: 3000, max_weight_grams: null })
    expect(JSON.stringify(bodies[0])).not.toContain('"label"')
    expect(wrapper.text()).toContain('De GO!-koppeling is opgeslagen.')
    expect((wrapper.find('input[type="password"]').element as HTMLInputElement).value).toBe('')
  })

  it('refuses a limit it cannot read instead of saving no limit', async () => {
    const calls = stubFetch({
      'GET /api/admin/go-express': [200, { go: link }],
      'GET /api/suppliers?page=1&per_page=200': [200, carriers],
      'PUT /api/admin/go-express': [200, { go: link }],
    })
    const wrapper = mount(GoExpressView)
    await flushPromises()
    await wrapper.findAll('input').find((input) => input.attributes('inputmode') === 'decimal')?.setValue('drie meter')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(calls).not.toContain('PUT /api/admin/go-express')
    expect(wrapper.text()).toContain('Geen geldig getal')
  })
})
