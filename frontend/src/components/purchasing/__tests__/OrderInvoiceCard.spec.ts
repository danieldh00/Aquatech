import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch } from '@/__tests__/fake-api'
import { lineId, orderDetail, orderId } from '@/__tests__/purchasing-fixtures'
import { orderSchema } from '@/api/purchasing'

import OrderInvoiceCard from '../OrderInvoiceCard.vue'

/** Melding: TAK-0021. A later invoice on a received purchase order. */

const received = orderSchema.parse(orderDetail({ status: 'ontvangen' }, { received_quantity: '10', open_quantity: '0' }))
const otherLine = '0193a1c2-7d4e-7f00-8a00-0000000f0009'

function comparison(extra: Record<string, unknown> = {}) {
  return {
    comparison: {
      order_id: orderId, kind: 'factuur', document_number: 'F-9001', document_date: '2026-12-10', freight_cents: 1250, booked_freight_cents: 0,
      rows: [
        { line_id: lineId, article_id: '0193a1c2-7d4e-7f00-8a00-0000000f0003', code: 'UD.KBI.20.12', name: 'Koppeling', unit: 'st', match: 'sure',
          booked_quantity: '10', document_quantity: '12', quantity_diff: '2', booked_cost_cents: 120, document_cost_cents: 150, cost_diff_cents: 30,
          document_pack: null },
        { line_id: otherLine, article_id: '0193a1c2-7d4e-7f00-8a00-0000000f0008', code: 'B-2', name: 'Bocht', unit: 'st', match: 'suggestion',
          booked_quantity: '2', document_quantity: '2', quantity_diff: '0', booked_cost_cents: 300, document_cost_cents: 280, cost_diff_cents: -20,
          document_pack: { name: 'set', qty: 2, quantity: '1', unit_cost_cents: 560 } },
      ],
      extra: [{ code: 'X-1', name: 'Extra', quantity: '1', unit_cost_cents: 100 }],
      unmatched: [{ description: 'Iets', supplier_sku: 'ONBEKEND', quantity: '1', unit_cost_cents: 100 }],
      missing: [{ line_id: otherLine, code: 'C-3', name: 'Ontbreekt' }],
      ...extra,
    },
    model: 'test',
  }
}

/** Picks a PDF in the file input of the card. */
async function choose(wrapper: ReturnType<typeof mount>): Promise<void> {
  const input = wrapper.find('input[type="file"]')
  Object.defineProperty(input.element, 'files', { value: [new File(['%PDF-1.4'], 'factuur.pdf', { type: 'application/pdf' })], configurable: true })
  await input.trigger('change')
  await flushPromises()
}

describe('OrderInvoiceCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('compares, ticks only sure price differences and applies the ticked prices', async () => {
    const calls = stubFetch({
      [`POST /api/purchasing/orders/${orderId}/invoice/read`]: [200, comparison()],
      [`POST /api/purchasing/orders/${orderId}/invoice/apply`]: [200, { order: orderDetail({ status: 'ontvangen' }), changed: 1 }],
    })
    const wrapper = mount(OrderInvoiceCard, { props: { order: received } })
    await choose(wrapper)

    const text = wrapper.text()
    expect(text).toContain('Document F-9001')
    expect(text).toContain('voorstel, controleer')
    expect(text).toContain('Een aantal wijkt af')
    expect(text).toContain('Vracht op de factuur')
    expect(text).toContain('Niet op deze order: X-1, ONBEKEND.')
    expect(text).toContain('Niet op de factuur: C-3.')
    expect(text).toMatch(/Factuur: 1 × set van 2 à €\s5,60, omgerekend per stuk/)
    const boxes = wrapper.findAll<HTMLInputElement>('input[type="checkbox"]')
    expect(boxes.map((box) => box.element.checked)).toEqual([true, false])
    expect(text).toContain('Prijzen bijwerken (1)')

    const apply = wrapper.findAll('button').find((button) => button.text().startsWith('Prijzen bijwerken'))
    await apply?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`POST /api/purchasing/orders/${orderId}/invoice/apply`)
    expect(wrapper.text()).toContain('1 prijs bijgewerkt.')
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('refuses an invalid price and shows a reading error', async () => {
    stubFetch({ [`POST /api/purchasing/orders/${orderId}/invoice/read`]: [200, comparison()] })
    const wrapper = mount(OrderInvoiceCard, { props: { order: received } })
    await choose(wrapper)
    await wrapper.findAll('input[inputmode="decimal"]')[0]?.setValue('abc')
    const apply = wrapper.findAll('button').find((button) => button.text().startsWith('Prijzen bijwerken'))
    await apply?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Vul een geldige prijs in bij UD.KBI.20.12.')

    await wrapper.findAll('button').find((button) => button.text() === 'Sluiten')?.trigger('click')
    expect(wrapper.text()).not.toContain('Document F-9001')

    stubFetch({ [`POST /api/purchasing/orders/${orderId}/invoice/read`]: [409, { code: 'disabled', message: 'Inlezen met AI staat uit.' }] })
    await choose(wrapper)
    expect(wrapper.text()).toContain('Inlezen met AI staat uit.')
  })

  it('keeps the invoice with the order, but not one without a line of this order (TAK-0677)', async () => {
    await signIn()
    const files = `POST /api/stock/files/orders/${orderId}`
    const read = `POST /api/purchasing/orders/${orderId}/invoice/read`
    const calls = stubFetch({ [read]: [200, comparison()], [files]: [201, { data: [] }] })
    const wrapper = mount(OrderInvoiceCard, { props: { order: received } })
    await choose(wrapper)
    expect(calls.sent(files)).toMatchObject({ block: 'inkoop', kind: 'factuur' })
    expect(wrapper.emitted('kept')).toHaveLength(1)

    const other = stubFetch({ [read]: [200, comparison({ rows: [] })], [files]: [201, { data: [] }] })
    const second = mount(OrderInvoiceCard, { props: { order: received } })
    await choose(second)
    expect(other).not.toContain(files)
  })
})
