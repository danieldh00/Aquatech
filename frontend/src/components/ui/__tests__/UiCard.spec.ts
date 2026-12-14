import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { reactive } from 'vue'

import { COLLAPSIBLE_CARDS } from '../collapsible-cards'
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

  it('starts closed below a collapsible screen and opens on the title or on openAllToken', async () => {
    const state = reactive({ enabled: true, openAllToken: 0 })
    const wrapper = mount(UiCard, { props: { title: 'Prijs' }, slots: { default: '<p id="body">Inhoud</p>' }, attachTo: document.body, global: { provide: { [COLLAPSIBLE_CARDS as symbol]: state } } })
    expect(wrapper.get('#body').isVisible()).toBe(false)
    await wrapper.get('button').trigger('click')
    expect(wrapper.get('#body').isVisible()).toBe(true)
    await wrapper.get('button').trigger('click')
    expect(wrapper.get('#body').isVisible()).toBe(false)
    state.openAllToken += 1
    await wrapper.vm.$nextTick()
    expect(wrapper.get('#body').isVisible()).toBe(true)
  })

  it('starts open with startOpen but can still be closed', async () => {
    const state = reactive({ enabled: true, openAllToken: 0 })
    const wrapper = mount(UiCard, { props: { title: 'Basis', startOpen: true }, slots: { default: '<p id="body">Inhoud</p>' }, attachTo: document.body, global: { provide: { [COLLAPSIBLE_CARDS as symbol]: state } } })
    expect(wrapper.get('#body').isVisible()).toBe(true)
    await wrapper.get('button').trigger('click')
    expect(wrapper.get('#body').isVisible()).toBe(false)
  })

  it('is not collapsible without the provider', () => {
    const wrapper = mount(UiCard, { props: { title: 'Prijs' }, slots: { default: 'Inhoud' } })
    expect(wrapper.find('button').exists()).toBe(false)
  })
})
