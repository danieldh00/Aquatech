import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiRowMenu from '../UiRowMenu.vue'

describe('UiRowMenu', () => {
  function mountIt() {
    return mount(UiRowMenu, {
      props: { label: 'Acties voor ART-1' },
      slots: { default: '<button type="button">Kopiëren</button>' },
      attachTo: document.body,
    })
  }

  it('names its button for screen readers and closes after a choice', async () => {
    const wrapper = mountIt()
    const details = wrapper.get('details').element as HTMLDetailsElement
    expect(wrapper.get('summary').attributes('aria-label')).toBe('Acties voor ART-1')

    details.open = true
    await wrapper.get('button').trigger('click')
    expect(details.open).toBe(false)
    wrapper.unmount()
  })

  it('closes on Escape and on a click elsewhere', () => {
    const wrapper = mountIt()
    const details = wrapper.get('details').element as HTMLDetailsElement

    details.open = true
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    expect(details.open).toBe(false)

    details.open = true
    document.body.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    expect(details.open).toBe(false)
    wrapper.unmount()
  })
})
