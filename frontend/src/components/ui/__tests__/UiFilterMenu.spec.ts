/** Tests for UiFilterMenu: badge, outside click and Escape close the popover. */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiFilterMenu from '../UiFilterMenu.vue'

describe('UiFilterMenu', () => {
  it('shows the badge only with active filters and a custom label', () => {
    const none = mount(UiFilterMenu, { props: { count: 0 } })
    expect(none.text()).toContain('Filters')
    expect(none.find('.ui-filter-menu__badge').exists()).toBe(false)
    const some = mount(UiFilterMenu, { props: { count: 2, label: 'Status' } })
    expect(some.text()).toContain('Status')
    expect(some.find('.ui-filter-menu__badge').text()).toBe('2')
  })

  it('closes on outside click and Escape, stays open on inside click', () => {
    const wrapper = mount(UiFilterMenu, { props: { count: 0 }, slots: { default: '<input id="in">' }, attachTo: document.body })
    const details = wrapper.element as HTMLDetailsElement
    details.open = true
    wrapper.find('#in').element.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    expect(details.open).toBe(true)
    document.body.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    expect(details.open).toBe(false)
    details.open = true
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'a' }))
    expect(details.open).toBe(true)
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    expect(details.open).toBe(false)
    wrapper.unmount()
  })
})
