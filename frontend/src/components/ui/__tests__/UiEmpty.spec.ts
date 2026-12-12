import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiEmpty from '../UiEmpty.vue'

describe('UiEmpty', () => {
  it('shows the text without an action', () => {
    const wrapper = mount(UiEmpty, { slots: { default: 'Niets gevonden.' } })
    expect(wrapper.text()).toBe('Niets gevonden.')
    expect(wrapper.find('.ui-empty__action').exists()).toBe(false)
  })

  it('renders the action slot', () => {
    const wrapper = mount(UiEmpty, { slots: { default: 'Leeg', action: '<button>Toevoegen</button>' } })
    expect(wrapper.get('.ui-empty__action button').text()).toBe('Toevoegen')
  })
})
