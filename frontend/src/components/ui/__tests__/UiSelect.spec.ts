import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiSelect from '../UiSelect.vue'

const options = [
  { value: 'a', label: 'Optie A' },
  { value: 'b', label: 'Optie B' },
] as const

describe('UiSelect', () => {
  it('renders the options and supports v-model', async () => {
    const wrapper = mount(UiSelect, { props: { options, modelValue: 'a' } })
    expect(wrapper.findAll('option').map((option) => option.text())).toEqual(['Optie A', 'Optie B'])
    await wrapper.get('select').setValue('b')
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['b'])
  })

  it('sets the a11y attributes', () => {
    const wrapper = mount(UiSelect, { props: { options, id: 's', describedBy: 's-hint', invalid: true, disabled: true } })
    const select = wrapper.get('select')
    expect(select.attributes('id')).toBe('s')
    expect(select.attributes('aria-describedby')).toBe('s-hint')
    expect(select.attributes('aria-invalid')).toBe('true')
    expect(select.attributes('disabled')).toBeDefined()
  })

  it('is valid by default', () => {
    const wrapper = mount(UiSelect, { props: { options } })
    expect(wrapper.get('select').attributes('aria-invalid')).toBeUndefined()
  })
})
