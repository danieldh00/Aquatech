import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'
import { articleId, lineId, orderDetail, orderId, orderSummary, supplierId } from '@/__tests__/purchasing-fixtures'

import { ApiError } from '../errors'
import {
  applyPriceList,
  approveProposals,
  cancelOrder,
  closeOrder,
  createOrder,
  createReceivedOrder,
  deleteOrder,
  dismissProposal,
  fetchOrder,
  fetchOrders,
  fetchPriceListFields,
  fetchProposal,
  fetchProposals,
  formatDate,
  inputToQuantity,
  orderSchema,
  ordersPath,
  placeOrder,
  previewPriceList,
  receiveOrder,
  refreshProposals,
  restoreDismissed,
  updateOrder,
  type OrderInput,
} from '../purchasing'

const base = '/api/purchasing'
const input: OrderInput = { supplier_id: supplierId, expected_on: null, notes: '', supplier_reference: '', lines: [] }

describe('ordersPath', () => {
  it('asks for open orders by default', () => {
    expect(ordersPath()).toBe(`${base}/orders?status=open&page=1&per_page=25`)
  })

  it('adds status, supplier, origin, trimmed search and paging; "alle" leaves the status out', () => {
    expect(ordersPath({ status: 'besteld', supplierId, origin: 'voorstel', search: ' IO ', page: 2, perPage: 50 })).toBe(
      `${base}/orders?status=besteld&supplier_id=${supplierId}&origin=voorstel&q=IO&page=2&per_page=50`,
    )
    expect(ordersPath({ status: 'alle', search: ' ' })).toBe(`${base}/orders?page=1&per_page=25`)
  })
})

describe('schemas', () => {
  it('accepts a detail with a backup line', () => {
    const detail = orderDetail({}, { backup: { preferred_supplier_name: 'Hunter', extra_per_unit_cents: 15, extra_cents: 150 } })
    expect(orderSchema.parse(detail).lines[0]?.backup?.extra_cents).toBe(150)
  })

  it('refuses an unknown status and an amount as a float', () => {
    expect(orderSchema.safeParse(orderDetail({ status: 'kwijt' })).success).toBe(false)
    expect(orderSchema.safeParse(orderDetail({ total_cents: 12.5 })).success).toBe(false)
  })
})

describe('purchasing client', () => {
  const proposalItem = {
    article_id: articleId, code: 'A', name: 'Artikel', unit: 'st', available: '1', min_qty: '5', target: '10', incoming: '0', backorder: '0', backorder_orders: [], pack_plan: [], order_quantity: '9',
    unit_cost_cents: null, amount_cents: null, supplier: null, supplier_sku: null,
  }
  const preview = {
    mapping: { sku: 'Artikelnummer', gross: null }, discount_pct: '0',
    results: [{ line: 2, code: 'X', name: null, status: 'onbekend', manual: false, problems: [], warnings: ['Geen artikel'], changes: [{ label: 'Inkoopprijs', from: null, to: '1,20' }],
      article_id: null, article_code: null, old_cost_price_cents: null, new_cost_price_cents: null, old_sale_price_cents: null, new_sale_price_cents: null }],
    counts: { nieuw: 0, wijzigt: 0, ongewijzigd: 0, onbekend: 1, fout: 0 },
  }
  const api = fakeApi({
    [`GET ${base}/orders?status=open&page=1&per_page=25`]: [200, { data: [orderSummary], total: 1, page: 1, per_page: 25 }],
    [`GET ${base}/orders/${orderId}`]: [200, orderDetail()],
    [`POST ${base}/orders`]: [201, orderDetail({ status: 'concept' })],
    [`POST ${base}/orders/received`]: [201, orderDetail({ status: 'ontvangen', origin: 'ontvangst' })],
    [`PUT ${base}/orders/${orderId}`]: [200, orderDetail({ status: 'concept' })],
    [`DELETE ${base}/orders/${orderId}`]: [204],
    [`POST ${base}/orders/${orderId}/place`]: [200, orderDetail()],
    [`POST ${base}/orders/${orderId}/close`]: [200, orderDetail({ status: 'ontvangen' })],
    [`POST ${base}/orders/${orderId}/cancel`]: [200, orderDetail({ status: 'geannuleerd' })],
    [`POST ${base}/orders/${orderId}/receive`]: [200, orderDetail({ status: 'ontvangen' })],
    [`GET ${base}/proposal`]: [200, { items: [proposalItem], total_cents: null }],
    [`GET ${base}/proposals`]: [200, { orders: [orderDetail({ status: 'concept', origin: 'voorstel' })], dismissed: [{ article_id: articleId, code: 'A', name: 'Artikel', dismissed_at: '2026-12-01T08:00:00+00:00' }] }],
    [`POST ${base}/proposals/refresh`]: [200, { created: 1, updated: 0, removed: 0, skipped: 0, dismissed_skipped: 2 }],
    [`POST ${base}/proposals/approve`]: [200, { placed: [{ id: orderId, number: 'IO2026-0001' }], failed: [] }],
    [`POST ${base}/proposals/${orderId}/dismiss`]: [200, { order: null, removed: true }],
    [`POST ${base}/proposals/restore`]: [200, { restored: 1 }],
    [`GET ${base}/price-lists/fields`]: [200, { fields: [{ key: 'sku', label: 'Artikelnummer leverancier' }], max_rows: 5000 }],
    [`POST ${base}/price-lists/${supplierId}/preview`]: [200, preview],
    [`POST ${base}/price-lists/${supplierId}/apply`]: [200, { changed: 1, added: 0, unchanged: 0, skipped: 1, failed: [{ line: 3, message: 'Fout' }] }],
  })

  it('calls every order route and parses the answer', async () => {
    expect((await fetchOrders({}, api)).data[0]?.number).toBe('IO2026-0001')
    expect((await fetchOrder(orderId, api)).lines).toHaveLength(1)
    expect((await createOrder(input, api)).status).toBe('concept')
    expect((await createReceivedOrder(input, api)).origin).toBe('ontvangst')
    expect((await updateOrder(orderId, input, api)).status).toBe('concept')
    await expect(deleteOrder(orderId, api)).resolves.toBeUndefined()
    expect((await placeOrder(orderId, api)).status).toBe('besteld')
    expect((await closeOrder(orderId, api)).status).toBe('ontvangen')
    expect((await cancelOrder(orderId, api)).status).toBe('geannuleerd')
    expect((await receiveOrder(orderId, [{ line_id: lineId, quantity: '10', seen: '0' }], false, api)).status).toBe('ontvangen')
  })

  it('calls the proposal and price-list routes', async () => {
    expect((await fetchProposal(api)).items[0]?.supplier).toBeNull()
    expect((await fetchProposals(api)).dismissed).toHaveLength(1)
    expect((await refreshProposals(api)).dismissed_skipped).toBe(2)
    expect((await approveProposals([orderId], api)).placed[0]?.number).toBe('IO2026-0001')
    expect((await dismissProposal(orderId, [articleId], api)).removed).toBe(true)
    expect(await restoreDismissed([articleId], api)).toBe(1)
    expect((await fetchPriceListFields(api)).max_rows).toBe(5000)
    expect((await previewPriceList(supplierId, { headers: ['a'], rows: [['x']] }, api)).counts.onbekend).toBe(1)
    expect((await applyPriceList(supplierId, { headers: ['a'], rows: [['x']], exclude: [2] }, api)).failed).toHaveLength(1)
  })

  it('gives the code and the Dutch message of a conflict', async () => {
    const conflict = fakeApi({ [`POST ${base}/orders/${orderId}/receive`]: [409, { message: 'Van X staat nog 2 open.', code: 'over_received' }] })
    const error: unknown = await receiveOrder(orderId, [], false, conflict).catch((caught: unknown) => caught)
    expect(error).toBeInstanceOf(ApiError)
    expect((error as ApiError).code).toBe('over_received')
    expect((error as ApiError).userMessage).toBe('Van X staat nog 2 open.')
  })
})

describe('helpers', () => {
  it('reads a typed quantity without calculating', () => {
    expect(inputToQuantity('2,5')).toBe('2.5')
    expect(inputToQuantity(' 10 ')).toBe('10')
    expect(inputToQuantity('0')).toBeUndefined()
    expect(inputToQuantity('1,23456')).toBeUndefined()
    expect(inputToQuantity('twee')).toBeUndefined()
  })

  it('shows a day and a moment in Dutch', () => {
    expect(formatDate(null)).toBe('–')
    expect(formatDate('2026-12-20')).toBe('20 dec 2026')
    expect(formatDate('2026-12-31T23:30:00+00:00')).toBe('1 jan 2027')
  })
})
