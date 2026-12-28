import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

import UiDialog from '../UiDialog.vue'

describe('UiDialog', () => {
  // jsdom may lack showModal/close; define stubs that toggle the open attribute.
  const proto = HTMLDialogElement.prototype
  const descriptors = {
    showModal: Object.getOwnPropertyDescriptor(proto, 'showModal'),
    close: Object.getOwnPropertyDescriptor(proto, 'close'),
  }
  const showModal = vi.fn()
  const close = vi.fn()

  beforeEach(() => {
    showModal.mockReset()
    close.mockReset()
    Object.defineProperty(proto, 'showModal', {
      configurable: true,
      value(this: HTMLDialogElement) {
        showModal()
        this.setAttribute('open', '')
      },
    })
    Object.defineProperty(proto, 'close', {
      configurable: true,
      value(this: HTMLDialogElement) {
        close()
        this.removeAttribute('open')
      },
    })
  })

  afterEach(() => {
    for (const [name, descriptor] of Object.entries(descriptors)) {
      if (descriptor) Object.defineProperty(proto, name, descriptor)
      else Reflect.deleteProperty(proto, name)
    }
  })

  it('renders title, content and actions with an accessible name', () => {
    const wrapper = mount(UiDialog, { props: { title: 'Weet je het zeker?' }, slots: { default: 'Tekst', actions: '<button>Ja</button>' } })
    expect(wrapper.get('h2').text()).toBe('Weet je het zeker?')
    expect(wrapper.get('dialog').attributes('aria-label')).toBe('Weet je het zeker?')
    expect(wrapper.text()).toContain('Tekst')
    expect(wrapper.get('.ui-dialog__actions button').text()).toBe('Ja')
  })

  it('opens after its new content is there, so the focus never lands on a button that goes away', async () => {
    const seen: string[] = []
    showModal.mockImplementation(() => seen.push(document.querySelector('.ui-dialog__actions')?.textContent ?? ''))
const Question = (props: { open: boolean }) => h(UiDialog, { title: 'Prijzen', open: props.open }, {
      default: () => 'Tekst',
      actions: () => [props.open ? null : h('button', 'Annuleren'), h('button', 'Nee')],
    })
    Question.props = { open: Boolean }
    const wrapper = mount(Question, { attachTo: document.body, props: { open: false } })
    await wrapper.setProps({ open: true })
    expect(seen).toEqual(['Nee'])
    wrapper.unmount()
  })

  it('opens modally when open is true on mount and when it becomes true', async () => {
    const closed = mount(UiDialog, { props: { title: 'T', open: false } })
    expect(showModal).not.toHaveBeenCalled()
    await closed.setProps({ open: true })
    expect(showModal).toHaveBeenCalledTimes(1)
    mount(UiDialog, { props: { title: 'T', open: true } })
    expect(showModal).toHaveBeenCalledTimes(2)
  })

  it('closes natively when open becomes false', async () => {
    const wrapper = mount(UiDialog, { props: { title: 'T', open: true } })
    await wrapper.setProps({ open: false })
    expect(close).toHaveBeenCalledTimes(1)
  })

  it('never closes on Escape, a backdrop click or a drag ending on the backdrop', async () => {
    const wrapper = mount(UiDialog, { props: { title: 'T', open: true } })
    const event = new Event('cancel', { cancelable: true })
    wrapper.get('dialog').element.dispatchEvent(event)
    expect(event.defaultPrevented).toBe(true)
    await wrapper.get('dialog').trigger('click')
    await wrapper.get('.ui-dialog__body').trigger('mousedown')
    await wrapper.get('dialog').trigger('click')
    expect(wrapper.emitted('update:open')).toBeUndefined()
  })

  it('syncs the model when the native dialog closes itself', async () => {
    const wrapper = mount(UiDialog, { props: { title: 'T', open: true } })
    await wrapper.get('dialog').trigger('close')
    expect(wrapper.emitted('update:open')?.[0]).toEqual([false])
  })
})
