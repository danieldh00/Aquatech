import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import { orderDetail, orderId } from '@/__tests__/purchasing-fixtures'
import { orderSchema } from '@/api/purchasing'

import OrderFreightPanel from '../OrderFreightPanel.vue'

/** Freight in the cost price of a received order, with booking of the carrier's invoice. */

const received = orderSchema.parse(orderDetail({
  status: 'ontvangen',
  freight: { declared_cents: 4000, note: 'pallet', amount_cents: 4000, sources: ['handmatig'], invoices: [] },
}))

describe('OrderFreightPanel', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows nothing for an order without received goods', () => {
    const wrapper = mount(OrderFreightPanel, { props: { order: orderSchema.parse(orderDetail({})) } })
    expect(wrapper.text()).toBe('')
  })

  it('shows the freight now in the cost price and books an invoice', async () => {
    const booked = { ...received, freight: { declared_cents: 4000, note: 'pallet', amount_cents: 5550, sources: ['factuur'], invoices: ['F-1'] } }
    const calls = stubFetch({ [`POST /api/purchasing/orders/${orderId}/freight-invoices`]: [201, { order: booked }] })
    const fetchSpy = vi.fn(fetch)
    vi.stubGlobal('fetch', fetchSpy)
    const wrapper = mount(OrderFreightPanel, { props: { order: received }, attachTo: document.body })
    expect(wrapper.text()).toContain('Nu in de kostprijs')
    expect(wrapper.text()).toContain('op de bon')

    const button = wrapper.findAll('button').find((item) => item.text() === 'Vrachtfactuur boeken')
    await button?.trigger('click')
    expect(wrapper.text()).toContain('Vul het bedrag')

    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('55,50')
    await inputs[2]?.setValue('F-1')
    await button?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`POST /api/purchasing/orders/${orderId}/freight-invoices`)
    const post = fetchSpy.mock.calls.find((call) => (call[1])?.method === 'POST')
    expect(JSON.parse((post?.[1] as { body: string }).body)).toMatchObject({ amount_cents: 5550, invoice_number: 'F-1' })
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })
})
