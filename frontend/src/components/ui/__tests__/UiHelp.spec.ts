import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'

import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import UiHelp from '../UiHelp.vue'

const show = vi.fn()
const hide = vi.fn()

// jsdom has no popovers.
beforeEach(() => {
  vi.useFakeTimers()
  HTMLElement.prototype.showPopover = show
  HTMLElement.prototype.hidePopover = hide
})
afterEach(() => {
  vi.useRealTimers()
  vi.clearAllMocks()
  document.body.innerHTML = ''
})

function build(text: string | undefined = 'Te koop zolang de voorraad strekt.') {
  return mount(UiHelp, {
    attachTo: document.body,
    props: { text, id: 'phase-out-hint' },
    slots: { default: '<label><input type="checkbox"> Uitlopend</label>' },
  })
}
const mouse = (type: string): Event => Object.assign(new Event(type), { pointerType: 'mouse' })
const isOpen = (wrapper: ReturnType<typeof build>): boolean => wrapper.get('[role=button]').attributes('aria-expanded') === 'true'

describe('UiHelp', () => {
  it('gives the slot the id of the text, and nothing without a text', () => {
    const slots = { default: '<template #default="{ describedBy }"><input :aria-describedby="describedBy"></template>' }
    const wrapper = mount(UiHelp, { props: { text: 'Uitleg.' }, slots })
    const id = wrapper.get('input').attributes('aria-describedby')
    expect(id).toBeTruthy()
    expect(wrapper.get('[popover]').attributes('id')).toBe(id)
    expect(mount(UiHelp, { slots }).get('input').attributes('aria-describedby')).toBeUndefined()
  })

  // Melding: TAK-0602: without the link a screen reader reads only the name of the field.
  it.each([
    ['input in UiHelp', /<UiHelp\b(?:"[^"]*"|[^>"])*>(.*?)<\/UiHelp>/gs, /<(input|select|textarea)\b/],
    ['UiField with a hint or status', /<UiField\b(?=(?:"[^"]*"|[^>"])*\s:?(?:hint|status)=)(?:"[^"]*"|[^>"])*>(.*?)<\/UiField>/gs, /<\w/],
  ])('is linked on every screen: %s', (_name, block, control) => {
    const blocks = readdirSync('src', { recursive: true, encoding: 'utf8' })
      .filter((path) => path.endsWith('.vue'))
      .flatMap((path) => [...readFileSync(join('src', path), 'utf8').matchAll(block)].map(([, content = '']) => ({ path, content })))
      .filter(({ content }) => control.test(content))
    expect(blocks.length).toBeGreaterThan(5)
    // v-bind="field" passes on all slot props of UiField, describedBy included.
    expect(blocks.filter(({ content }) => !/described-?by="|v-bind="field"/i.test(content)).map(({ path }) => path)).toEqual([])
  })

  it('shows the text on a click without changing the checkbox, and closes on a click elsewhere', async () => {
    const wrapper = build()
    expect(isOpen(wrapper)).toBe(false)
    await wrapper.get('[role=button]').trigger('click')
    expect(isOpen(wrapper)).toBe(true)
    expect(show).toHaveBeenCalledOnce()
    expect(wrapper.get('input').element.checked).toBe(false)
    expect(wrapper.get('#phase-out-hint').text()).toBe('Te koop zolang de voorraad strekt.')

    document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }))
    await wrapper.vm.$nextTick()
    expect(isOpen(wrapper)).toBe(false)
  })

  it('opens with the keyboard and closes with Escape, without closing the dialog around it', async () => {
    const wrapper = build()
    await wrapper.get('[role=button]').trigger('keydown', { key: 'Enter' })
    expect(isOpen(wrapper)).toBe(true)
    const outer = vi.fn()
    document.addEventListener('keydown', outer)
    const escape = new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true })
    document.body.dispatchEvent(escape)
    document.removeEventListener('keydown', outer)
    await wrapper.vm.$nextTick()
    expect(isOpen(wrapper)).toBe(false)
    expect(outer).not.toHaveBeenCalled()
    expect(escape.defaultPrevented).toBe(true)
  })

  it('closes when the keyboard moves on to the field', async () => {
    const wrapper = build()
    const icon = wrapper.get<HTMLElement>('[role=button]')
    icon.element.focus()
    await icon.trigger('keydown', { key: 'Enter' })
    expect(isOpen(wrapper)).toBe(true)
    wrapper.get('input').element.focus()
    await wrapper.vm.$nextTick()
    expect(isOpen(wrapper)).toBe(false)
  })

  it('follows the mouse, but stays open after a click', async () => {
    const wrapper = build()
    const icon = wrapper.get('[role=button]')
    icon.element.dispatchEvent(mouse('pointerenter'))
    await wrapper.vm.$nextTick()
    expect(isOpen(wrapper)).toBe(true)
    icon.element.dispatchEvent(mouse('pointerleave'))
    vi.runAllTimers()
    await wrapper.vm.$nextTick()
    expect(isOpen(wrapper)).toBe(false)

    icon.element.dispatchEvent(mouse('pointerenter'))
    await icon.trigger('click')
    icon.element.dispatchEvent(mouse('pointerleave'))
    vi.runAllTimers()
    await wrapper.vm.$nextTick()
    expect(isOpen(wrapper)).toBe(true)
  })

  it('has one explanation open at a time', async () => {
    const first = build()
    const second = build()
    await first.get('[role=button]').trigger('click')
    await second.get('[role=button]').trigger('click')
    expect([isOpen(first), isOpen(second)]).toEqual([false, true])
  })

  it('shows only the label without a text', () => {
    const wrapper = mount(UiHelp, { slots: { default: '<label>Naam</label>' } })
    expect(wrapper.text()).toBe('Naam')
    expect(wrapper.find('[role=button]').exists()).toBe(false)
  })
})
