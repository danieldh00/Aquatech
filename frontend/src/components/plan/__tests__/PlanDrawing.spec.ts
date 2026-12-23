import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import PlanDrawing from '../PlanDrawing.vue'

describe('PlanDrawing', () => {
  it('draws the areas, the sector of every head and the points, with a legend', () => {
    const wrapper = mount(PlanDrawing, { props: { drawing: {
      areas: [{ type: 'lawn', points: [[0, 0], [10, 0], [10, 10]] }],
      elements: [{ kind: 'valvebox', x: 1, y: 1 }],
      heads: [{ nr: 1, x: 0, y: 0, r: 5, arc: 90, start: 0 }, { nr: 2, x: 5, y: 5, r: 0, arc: 0, start: 0 }],
    } } })
    expect(wrapper.find('svg').attributes('viewBox')).toBe('-0.5 -0.5 11 11')
    const [quarter, strip] = wrapper.findAll('path')
    // From its left edge (0° = to the right) clockwise to 90° (down).
    expect(quarter?.attributes('d')).toMatch(/^M 0 0 L 5 0 A 5 5 0 0 1 3\.\d+e-16 5 Z$/)
    expect(strip?.attributes('d')).toBe('')
    expect(wrapper.text()).toContain('Gazon')
    expect(wrapper.text()).toContain('Ventielkast')
  })
})
