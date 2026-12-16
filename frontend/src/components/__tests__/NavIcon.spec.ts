/** Tests for NavIcon: known name, unknown name and missing name. */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import NavIcon from '../NavIcon.vue'

describe('NavIcon', () => {
  it('falls back to the module icon for an unknown or missing name', () => {
    const fallback = mount(NavIcon).html()
    expect(mount(NavIcon, { props: { name: 'bestaat-niet' } }).html()).toBe(fallback)
    expect(mount(NavIcon, { props: { name: 'module' } }).html()).toBe(fallback)
    expect(fallback).toContain('<svg')
  })
})
