import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiInput from '../UiInput.vue'

describe('UiInput', () => {
  it('supports v-model', async () => {
    const wrapper = mount(UiInput, { props: { modelValue: 'a', 'onUpdate:modelValue': (value: string | undefined) => wrapper.setProps({ modelValue: value }) } })
    expect(wrapper.get('input').element.value).toBe('a')
    await wrapper.get('input').setValue('b')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['b'])
  })

  it('sets the a11y and input attributes', () => {
    const wrapper = mount(UiInput, {
      props: { id: 'x', describedBy: 'x-hint', invalid: true, type: 'email', autocomplete: 'email', inputmode: 'email', placeholder: 'p' },
    })
    const input = wrapper.get('input')
    expect(input.attributes('id')).toBe('x')
    expect(input.attributes('aria-describedby')).toBe('x-hint')
    expect(input.attributes('aria-invalid')).toBe('true')
    expect(input.attributes('type')).toBe('email')
    expect(input.attributes('autocomplete')).toBe('email')
    expect(input.attributes('inputmode')).toBe('email')
    expect(input.attributes('placeholder')).toBe('p')
  })

  it('defaults to text, valid and enabled; forwards attrs and disabled', () => {
    const wrapper = mount(UiInput, { props: { disabled: true }, attrs: { 'data-test': 'yes' } })
    expect(wrapper.get('input').attributes('type')).toBe('text')
    expect(wrapper.get('input').attributes('aria-invalid')).toBeUndefined()
    expect(wrapper.get('input').attributes('disabled')).toBeDefined()
    expect(wrapper.get('input').attributes('data-test')).toBe('yes')
  })
})
