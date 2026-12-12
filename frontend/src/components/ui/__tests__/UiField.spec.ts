import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiField from '../UiField.vue'

const slot = `<template #default="{ id, describedBy, invalid }">
  <input :id="id" :aria-describedby="describedBy" :aria-invalid="invalid" />
</template>`

describe('UiField', () => {
  it('links the label to the control through the slot id', () => {
    const wrapper = mount(UiField, { props: { label: 'Naam' }, slots: { default: slot } })
    const id = wrapper.get('input').attributes('id')
    expect(id).toBeTruthy()
    expect(wrapper.get('label').attributes('for')).toBe(id)
    expect(wrapper.get('input').attributes('aria-describedby')).toBeUndefined()
  })

  it('describes the control with hint and error', () => {
    const wrapper = mount(UiField, {
      props: { label: 'Naam', hint: 'Voor- en achternaam', error: 'Verplicht' },
      slots: { default: slot },
    })
    const describedBy = wrapper.get('input').attributes('aria-describedby') ?? ''
    const alert = wrapper.get('[role="alert"]')
    expect(alert.text()).toBe('Verplicht')
    expect(describedBy.split(' ')).toContain(alert.attributes('id'))
    expect(wrapper.get('input').attributes('aria-invalid')).toBe('true')
    expect(wrapper.text()).toContain('Voor- en achternaam')
  })

  it('shows a required marker hidden from assistive tech', () => {
    const wrapper = mount(UiField, { props: { label: 'Naam', required: true }, slots: { default: slot } })
    expect(wrapper.get('.ui-field__required').attributes('aria-hidden')).toBe('true')
  })
})
