import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiPill from '../UiPill.vue'

describe('UiPill', () => {
  it('is neutral by default and shows the slot', () => {
    const wrapper = mount(UiPill, { slots: { default: 'Open' } })
    expect(wrapper.text()).toBe('Open')
    expect(wrapper.classes()).toContain('ui-pill--neutral')
  })

  it('applies the tone', () => {
    expect(mount(UiPill, { props: { tone: 'danger' } }).classes()).toContain('ui-pill--danger')
  })
})
