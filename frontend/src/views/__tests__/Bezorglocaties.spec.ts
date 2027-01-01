import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch } from '@/__tests__/fake-api'

import BezorglocatiesView from '../BezorglocatiesView.vue'
import TrackTraceView from '../koppelingen/TrackTraceView.vue'

/** Beheer > Bezorglocaties (Melding: TAK-0651) and Koppelingen > Track & trace (TAK-0649). */

const first = { id: '0193a1c2-7d4e-7f00-8a00-0000000f0201', name: 'Werkplaats', street: 'Loods 1', postcode: '8071 AB', city: 'Nunspeet', country: 'NL', contact_name: 'Kees', contact_phone: '', extra_work_days: 0, is_default: true }
const second = { ...first, id: '0193a1c2-7d4e-7f00-8a00-0000000f0202', name: 'Opslag', extra_work_days: 1, is_default: false }

beforeEach(() => {
  HTMLDialogElement.prototype.showModal = vi.fn()
  HTMLDialogElement.prototype.close = vi.fn()
  return signIn()
})
afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

describe('Bezorglocaties', () => {
  it('adds a location and moves the default', async () => {
    const calls = stubFetch({
      'GET /api/admin/delivery-locations': [200, { locations: [first] }],
      'POST /api/admin/delivery-locations': [201, { locations: [first, second] }],
      [`PUT /api/admin/delivery-locations/${second.id}`]: [200, { locations: [{ ...second, is_default: true }, { ...first, is_default: false }] }],
    })
    const wrapper = mount(BezorglocatiesView, { attachTo: document.body })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === '+ Locatie toevoegen')?.trigger('click')
    const fields = wrapper.findAll('form input')
    await fields[0]?.setValue('Opslag')
    await fields[7]?.setValue('een')
    await wrapper.get('form').trigger('submit')
    expect(wrapper.text()).toContain('Vul een heel aantal werkdagen in')
    await fields[7]?.setValue('1')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls.sent('POST /api/admin/delivery-locations')).toMatchObject({ name: 'Opslag', country: 'NL', extra_work_days: 1, is_default: false })
    await wrapper.get('input[aria-label="Opslag is de standaard"]').trigger('change')
    await flushPromises()
    expect(calls.sent(`PUT /api/admin/delivery-locations/${second.id}`)).toMatchObject({ name: 'Opslag', is_default: true })
    expect(wrapper.text()).toContain('Opslag is nu de standaard')
  })
})

describe('Track & trace', () => {
  it('stores the key, tests it and never shows it', async () => {
    const calls = stubFetch({
      'GET /api/admin/seventeen-track': [200, { key_set: false }],
      'PUT /api/admin/seventeen-track': [200, { key_set: true }],
      'POST /api/admin/seventeen-track/test': [200, { total: 100, left: 97 }],
    })
    const wrapper = mount(TrackTraceView)
    await flushPromises()
    expect(wrapper.text()).toContain('Security key')
    await wrapper.get('input').setValue(' SLEUTEL ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls.sent('PUT /api/admin/seventeen-track')).toEqual({ key: 'SLEUTEL' })
    expect(wrapper.text()).toContain('97 van de 100')
    expect((wrapper.get('input').element as HTMLInputElement).value).toBe('')
  })
})
