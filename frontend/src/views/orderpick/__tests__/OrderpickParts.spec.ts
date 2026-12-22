import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import type { PickLine } from '@/api/orderpick'

import OrderpickParts from '../OrderpickParts.vue'

const line: PickLine = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000000a1', code: 'SET-1', name: 'Set', unit: 'st', location: '', ordered: 3, shipped: 0, remaining: 3, ready: 3,
  packaging: null, scan_codes: [],
}

describe('OrderpickParts (Melding: TAK-0373)', () => {
  it('lists what to fetch and where, and what is short', () => {
    const wrapper = mount(OrderpickParts, {
      props: { line: { ...line, to_make: 2, parts: [
        { code: 'BUIS', name: 'Buis', unit: 'm', quantity: '1.2', location: 'A-01', enough: true },
        { code: 'KRAAN', name: 'Kraan', unit: 'st', quantity: '4', location: '', enough: false },
      ] } },
    })
    expect(wrapper.text()).toContain('Nog 2 st samenstellen')
    expect(wrapper.findAll('li')[0]?.text()).toMatch(/A-01\s*·\s*1,2 m · BUIS Buis/)
    expect(wrapper.findAll('li')[1]?.text()).toContain('geen locatie')
    expect(wrapper.findAll('.parts__short')).toHaveLength(1)
  })

  it('shows nothing for a normal article', () => {
    expect(mount(OrderpickParts, { props: { line } }).text()).toBe('')
  })
})
