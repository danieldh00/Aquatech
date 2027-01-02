import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import { expect, it } from 'vitest'

import RichField from '../RichField.vue'

const stored = '<p style="text-align: center">Water<br /></p>'

it('leaves a text alone that nobody touches, and gives back what is typed (TAK-0635)', async () => {
  const wrapper = mount(RichField, { props: { id: 'a', label: 'Tekst 1', modelValue: stored }, attachTo: document.body })
  await nextTick()
  const area = wrapper.get('[contenteditable]')
  expect(area.element.textContent).toBe('Water')
  await area.trigger('blur')
  expect(wrapper.emitted('update:modelValue')).toBeUndefined()

  area.element.innerHTML = '<p>Bron</p>'
  await area.trigger('input')
  expect(wrapper.emitted('update:modelValue')).toEqual([['<p>Bron</p>']])
  area.element.innerHTML = '<br>'
  await area.trigger('input')
  expect(wrapper.emitted('update:modelValue')?.[1]).toEqual([''])
  wrapper.unmount()
})

it('shows the HTML itself too', async () => {
  const wrapper = mount(RichField, { props: { id: 'a', label: 'Tekst 1', modelValue: stored } })
  await wrapper.get('button[aria-label="Tekst 1: HTML"]').trigger('click')
  expect(wrapper.get('textarea').element.value).toBe(stored)
})
