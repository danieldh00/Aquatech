import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiCard from '../UiCard.vue'

describe('UiCard', () => {
  it('shows the title as h2 and the content', () => {
    const wrapper = mount(UiCard, { props: { title: 'Gegevens' }, slots: { default: 'Inhoud' } })
    expect(wrapper.get('h2').text()).toBe('Gegevens')
    expect(wrapper.text()).toContain('Inhoud')
  })

  it('renders the actions slot', () => {
    const wrapper = mount(UiCard, { props: { title: 'T' }, slots: { actions: '<button>Nieuw</button>' } })
    expect(wrapper.get('.ui-card__actions button').text()).toBe('Nieuw')
  })

  it('has no header without title and actions', () => {
    const wrapper = mount(UiCard, { slots: { default: 'x' } })
    expect(wrapper.find('header').exists()).toBe(false)
  })
})
