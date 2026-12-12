import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiFormGrid from '../UiFormGrid.vue'

describe('UiFormGrid', () => {
  it('renders the slot with two columns by default', () => {
    const wrapper = mount(UiFormGrid, { slots: { default: '<div class="full">x</div>' } })
    expect(wrapper.classes()).toContain('ui-form-grid--2')
    expect(wrapper.find('.full').exists()).toBe(true)
  })

  it('applies the columns prop', () => {
    expect(mount(UiFormGrid, { props: { columns: 4 } }).classes()).toContain('ui-form-grid--4')
    expect(mount(UiFormGrid, { props: { columns: 3 } }).classes()).toContain('ui-form-grid--3')
  })
})
