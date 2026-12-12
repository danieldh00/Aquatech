import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiTextarea from '../UiTextarea.vue'

describe('UiTextarea', () => {
  it('supports v-model', async () => {
    const wrapper = mount(UiTextarea, { props: { modelValue: 'a', 'onUpdate:modelValue': (value: string | undefined) => wrapper.setProps({ modelValue: value }) } })
    expect(wrapper.get('textarea').element.value).toBe('a')
    await wrapper.get('textarea').setValue('regel\nregel')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['regel\nregel'])
  })

  it('sets the a11y attributes, rows and maximum length', () => {
    const wrapper = mount(UiTextarea, { props: { id: 'x', describedBy: 'x-hint', invalid: true, rows: 3, maxlength: 10, placeholder: 'p', disabled: true } })
    const textarea = wrapper.get('textarea')
    expect(textarea.attributes('id')).toBe('x')
    expect(textarea.attributes('aria-describedby')).toBe('x-hint')
    expect(textarea.attributes('aria-invalid')).toBe('true')
    expect(textarea.attributes('rows')).toBe('3')
    expect(textarea.attributes('maxlength')).toBe('10')
    expect(textarea.attributes('placeholder')).toBe('p')
    expect(textarea.attributes('disabled')).toBeDefined()
  })

  it('defaults to six rows and valid', () => {
    const textarea = mount(UiTextarea).get('textarea')
    expect(textarea.attributes('rows')).toBe('6')
    expect(textarea.attributes('aria-invalid')).toBeUndefined()
    expect(textarea.attributes('maxlength')).toBeUndefined()
  })
})
