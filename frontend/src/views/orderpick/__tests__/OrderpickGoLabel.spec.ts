import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import { prepareGoLabel, registerGoLabel, type GoState } from '@/api/orderpick'

import OrderpickGoLabel from '../OrderpickGoLabel.vue'

vi.mock('@/api/orderpick', async (original) => ({ ...(await original<typeof import('@/api/orderpick')>()), prepareGoLabel: vi.fn(), registerGoLabel: vi.fn() }))

const open: GoState = { available: true, registered: false, reference: '', has_label: false, pending: false, shipment: null }

describe('OrderpickGoLabel (Melding: TAK-0530)', () => {
  beforeEach(() => {
    vi.mocked(prepareGoLabel).mockReset()
    vi.mocked(registerGoLabel).mockReset()
  })

  it('asks for one colli when no article has shipping data, and registers what is filled in', async () => {
    vi.mocked(prepareGoLabel).mockResolvedValue({ ...open, units: [], missing: ['KLEP-1 Magneetklep'], warnings: [] })
    vi.mocked(registerGoLabel).mockResolvedValue({ ...open, registered: true, reference: '123456789012', has_label: true })
    const wrapper = mount(OrderpickGoLabel, { props: { orderId: 'o1', go: open, picked: [{ line_id: 'l1', qty: 2 }], ready: true } })
    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('KLEP-1 Magneetklep')
    const fields = wrapper.findAll('input')
    expect(fields).toHaveLength(5)
    for (const [index, value] of ['1', '40', '30', '20', '2,5'].entries()) await fields[index]?.setValue(value)
    await wrapper.findAll('button').find((button) => button.text() === 'Aanmelden bij GO!')?.trigger('click')
    await flushPromises()

    expect(vi.mocked(registerGoLabel).mock.calls[0]?.[1]).toEqual([
      { kind: 'colli', quantity: 1, length_mm: 400, width_mm: 300, height_mm: 200, weight_grams: 2500, contents: '' },
    ])
    expect(wrapper.emitted('registered')).toEqual([['123456789012']])
  })
})
