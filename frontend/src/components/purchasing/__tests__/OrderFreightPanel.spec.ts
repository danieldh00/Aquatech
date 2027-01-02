import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch } from '@/__tests__/fake-api'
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

  it('reads a carrier invoice into the fields without booking', async () => {
    const calls = stubFetch({
      [`POST /api/purchasing/orders/${orderId}/freight-invoice/read`]: [200, { amount_cents: 4550, carrier: 'Transport BV', invoice_number: 'V-77', invoice_date: '2026-12-01' }],
    })
    const wrapper = mount(OrderFreightPanel, { props: { order: received }, attachTo: document.body })
    const file = wrapper.get('input[type="file"]')
    Object.defineProperty(file.element, 'files', { value: [new File(['%PDF-1.4'], 'v.pdf', { type: 'application/pdf' })], configurable: true })
    await file.trigger('change')
    await flushPromises()

    expect(calls).toContain(`POST /api/purchasing/orders/${orderId}/freight-invoice/read`)
    const values = wrapper.findAll('input').map((input) => (input.element as HTMLInputElement).value)
    expect(values).toContain('45,50')
    expect(values).toContain('Transport BV')
    expect(values).toContain('V-77')
    expect(wrapper.text()).toContain('ingelezen')
  })

  it('shows the freight now in the cost price and books an invoice', async () => {
    const booked = { ...received, freight: { declared_cents: 4000, note: 'pallet', amount_cents: 5550, sources: ['factuur'], invoices: ['F-1'] } }
    const calls = stubFetch({ [`POST /api/purchasing/orders/${orderId}/freight-invoices`]: [201, { order: booked, invoice: { id: '0193a1c2-7d4e-7f00-8a00-000000120002' } }] })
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
    await button?.trigger('click')
    expect(wrapper.text()).toContain('Vul het factuurnummer')
    await inputs[2]?.setValue('F-1')
    await button?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`POST /api/purchasing/orders/${orderId}/freight-invoices`)
    const post = fetchSpy.mock.calls.find((call) => (call[1])?.method === 'POST')
    expect(JSON.parse((post?.[1] as { body: string }).body)).toMatchObject({ amount_cents: 5550, invoice_number: 'F-1' })
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('keeps the PDF that was read with the booked invoice, and says so when that fails (TAK-0677)', async () => {
    await signIn()
    const invoice = '0193a1c2-7d4e-7f00-8a00-000000120002'
    const upload = `POST /api/stock/files/freight-invoices/${invoice}`
    const calls = stubFetch({
      [`POST /api/purchasing/orders/${orderId}/freight-invoice/read`]: [200, { amount_cents: 4550, carrier: 'Transport BV', invoice_number: 'V-77', invoice_date: '2026-12-01' }],
      [`POST /api/purchasing/orders/${orderId}/freight-invoices`]: [201, { order: received, invoice: { id: invoice } }],
      [upload]: [422, { message: 'x', errors: { file: ['Dit bestand is te groot.'] } }],
    })
    const wrapper = mount(OrderFreightPanel, { props: { order: received }, attachTo: document.body })
    const file = wrapper.get('input[type="file"]')
    Object.defineProperty(file.element, 'files', { value: [new File(['%PDF-1.4'], 'v.pdf', { type: 'application/pdf' })], configurable: true })
    await file.trigger('change')
    await flushPromises()
    await wrapper.findAll('button').find((item) => item.text() === 'Vrachtfactuur boeken')?.trigger('click')
    await flushPromises()
    expect(calls.sent(upload)).toMatchObject({ block: 'vracht', kind: 'vrachtfactuur' })
    expect(wrapper.text()).toContain('maar het bestand is niet bewaard: Dit bestand is te groot.')
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })
})
