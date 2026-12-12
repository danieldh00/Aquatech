import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiAlert from '../UiAlert.vue'

describe('UiAlert', () => {
  it('is a status message by default', () => {
    const wrapper = mount(UiAlert, { slots: { default: 'Info' } })
    expect(wrapper.attributes('role')).toBe('status')
    expect(wrapper.classes()).toContain('ui-alert--info')
    expect(wrapper.text()).toBe('Info')
  })

  it.each([
    ['success', 'status'],
    ['warning', 'alert'],
    ['error', 'alert'],
  ] as const)('tone %s has role %s', (tone, role) => {
    const wrapper = mount(UiAlert, { props: { tone } })
    expect(wrapper.attributes('role')).toBe(role)
    expect(wrapper.classes()).toContain(`ui-alert--${tone}`)
  })
})
