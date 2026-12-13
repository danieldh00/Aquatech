import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import AddressLookupFields from '../AddressLookupFields.vue'

describe('AddressLookupFields', () => {
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('fills the address by itself once postcode and house number are complete', async () => {
    vi.useFakeTimers()
    const calls = stubFetch({ 'GET /api/address-lookup?postcode=8071AB&house_number=1': [200, { found: true, text: 'Hoofdstraat 1\n8071 AB Nunspeet' }] })
    const wrapper = mount(AddressLookupFields, { props: { modelValue: '', label: 'Adres', 'onUpdate:modelValue': (value: string) => wrapper.setProps({ modelValue: value }) } })
    const [postcode, houseNumber] = wrapper.findAll('input')
    await postcode?.setValue('8071 AB')
    expect(calls).toEqual([])
    await houseNumber?.setValue('1')
    await vi.advanceTimersByTimeAsync(600)
    await flushPromises()
    expect(calls).toEqual(['GET /api/address-lookup?postcode=8071AB&house_number=1'])
    expect(wrapper.find('textarea').element.value).toBe('Hoofdstraat 1\n8071 AB Nunspeet')
  })

  it('frees the address for typing by hand, only when allowed', async () => {
    const wrapper = mount(AddressLookupFields, { props: { modelValue: '', label: 'Adres', allowManual: true, 'onUpdate:modelValue': (value: string) => wrapper.setProps({ modelValue: value }) } })
    expect(wrapper.find('textarea').attributes('readonly')).toBeDefined()
    await wrapper.find('input[type="checkbox"]').setValue(true)
    expect(wrapper.find('textarea').attributes('readonly')).toBeUndefined()
    await wrapper.find('textarea').setValue('Hauptstrasse 1\n10115 Berlin')
    expect(wrapper.props('modelValue')).toBe('Hauptstrasse 1\n10115 Berlin')
  })

  it('offers no manual address unless the caller allows it', () => {
    const wrapper = mount(AddressLookupFields, { props: { modelValue: '', label: 'Adres' } })
    expect(wrapper.find('input[type="checkbox"]').exists()).toBe(false)
  })

  it('turns manual typing off again when it is no longer allowed', async () => {
    const wrapper = mount(AddressLookupFields, { props: { modelValue: '', label: 'Adres', allowManual: true } })
    await wrapper.find('input[type="checkbox"]').setValue(true)
    expect(wrapper.find('textarea').attributes('readonly')).toBeUndefined()
    await wrapper.setProps({ allowManual: false })
    expect(wrapper.find('input[type="checkbox"]').exists()).toBe(false)
    expect(wrapper.find('textarea').attributes('readonly')).toBeDefined()
  })
})
