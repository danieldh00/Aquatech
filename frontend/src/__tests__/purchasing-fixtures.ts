/** Purchase orders as the purchasing API returns them, for the client and screen tests. */

export const orderId = '0193a1c2-7d4e-7f00-8a00-0000000f0001'
export const lineId = '0193a1c2-7d4e-7f00-8a00-0000000f0002'
export const articleId = '0193a1c2-7d4e-7f00-8a00-0000000f0003'
export const supplierId = '0193a1c2-7d4e-7f00-8a00-0000000f0004'

export const orderSummary = {
  id: orderId,
  number: 'IO2026-0001',
  status: 'besteld',
  origin: 'handmatig',
  supplier: { id: supplierId, name: 'Groothandel Noord' },
  expected_on: '2026-12-20',
  supplier_reference: 'GN-77',
  created_at: '2026-12-10T09:00:00+00:00',
  ordered_at: '2026-12-10T10:00:00+00:00',
  closed_at: null,
  line_count: 1,
  total_cents: 1200,
  open_quantity: '10',
}

export const orderLine = {
  id: lineId,
  article_id: articleId,
  code: 'UD.KBI.20.12',
  name: 'Koppeling binnendraad',
  unit: 'st',
  supplier_sku: 'GN-4711',
  quantity: '10',
  received_quantity: '0',
  open_quantity: '10',
  unit_cost_cents: 120,
  amount_cents: 1200,
  backup: null,
  pack: null,
}

export function orderDetail(extra: Record<string, unknown> = {}, lineExtra: Record<string, unknown> = {}) {
  return { ...orderSummary, notes: null, document: null, lines: [{ ...orderLine, ...lineExtra }], ...extra }
}
