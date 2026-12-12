import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiButton from '../UiButton.vue'

describe('UiButton', () => {
  it('renders the slot as a secondary button of type button by default', () => {
    const wrapper = mount(UiButton, { slots: { default: 'Opslaan' } })
    expect(wrapper.text()).toBe('Opslaan')
    expect(wrapper.attributes('type')).toBe('button')
    expect(wrapper.classes()).toContain('ui-button--secondary')
  })

  it('applies variant and type', () => {
    const wrapper = mount(UiButton, { props: { variant: 'primary', type: 'submit' } })
    expect(wrapper.classes()).toContain('ui-button--primary')
    expect(wrapper.attributes('type')).toBe('submit')
  })

  it('disables and sets aria-busy while busy', () => {
    const wrapper = mount(UiButton, { props: { busy: true } })
    expect(wrapper.attributes('disabled')).toBeDefined()
    expect(wrapper.attributes('aria-busy')).toBe('true')
  })

  it('disables without aria-busy when disabled', () => {
    const wrapper = mount(UiButton, { props: { disabled: true } })
    expect(wrapper.attributes('disabled')).toBeDefined()
    expect(wrapper.attributes('aria-busy')).toBeUndefined()
  })

  it('emits click', async () => {
    const wrapper = mount(UiButton)
    await wrapper.trigger('click')
    expect(wrapper.emitted('click')).toHaveLength(1)
  })
})
