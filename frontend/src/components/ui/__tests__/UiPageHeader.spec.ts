import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiPageHeader from '../UiPageHeader.vue'

describe('UiPageHeader', () => {
  it('shows the title as h1 with an optional subtitle', () => {
    const wrapper = mount(UiPageHeader, { props: { title: 'Klanten', subtitle: 'Alle klanten' } })
    expect(wrapper.get('h1').text()).toBe('Klanten')
    expect(wrapper.get('.ui-page-header__subtitle').text()).toBe('Alle klanten')
  })

  it('omits subtitle and actions when absent', () => {
    const wrapper = mount(UiPageHeader, { props: { title: 'Klanten' } })
    expect(wrapper.find('.ui-page-header__subtitle').exists()).toBe(false)
    expect(wrapper.find('.ui-page-header__actions').exists()).toBe(false)
  })

  it('renders the actions slot', () => {
    const wrapper = mount(UiPageHeader, { props: { title: 'K' }, slots: { actions: '<button>Nieuw</button>' } })
    expect(wrapper.get('.ui-page-header__actions button').text()).toBe('Nieuw')
  })
})
