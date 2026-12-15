import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { orderSchema, type Order } from './purchasing'

/**
 * A later invoice on a received purchase order (Melding: TAK-0021): reading compares it per line with what was booked
 * (nothing changes), applying puts the confirmed prices through on the order, the remaining stock and the purchase
 * price of the article. Both under /api/purchasing and need the right `voorraad`.
 */

const comparisonRowSchema = z.object({
  line_id: z.guid(),
  article_id: z.guid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  /** `sure`: linked on a code or EAN; `suggestion`: lookalike description, to confirm. */
  match: z.enum(['sure', 'suggestion', 'none']),
  booked_quantity: z.string(),
  document_quantity: z.nullable(z.string()),
  quantity_diff: z.nullable(z.string()),
  booked_cost_cents: z.nullable(z.int()),
  document_cost_cents: z.nullable(z.int()),
  cost_diff_cents: z.nullable(z.int()),
  /**
   * Set when the invoice counted in packs of a pack line (Melding: TAK-0030): what it said before the server converted
   * quantity and price to pieces (the fields above are always per piece).
   */
  document_pack: z.nullable(z.object({ name: z.string(), qty: z.int(), quantity: z.nullable(z.string()), unit_cost_cents: z.nullable(z.int()) })),
})
export type ComparisonRow = z.infer<typeof comparisonRowSchema>

const comparisonSchema = z.object({
  comparison: z.object({
    order_id: z.guid(),
    kind: z.string(),
    document_number: z.string(),
    document_date: z.nullable(z.string()),
    freight_cents: z.nullable(z.int()),
    booked_freight_cents: z.int(),
    rows: z.array(comparisonRowSchema),
    extra: z.array(z.object({ code: z.nullable(z.string()), name: z.nullable(z.string()), quantity: z.nullable(z.string()), unit_cost_cents: z.nullable(z.int()) })),
    unmatched: z.array(z.object({ description: z.string(), supplier_sku: z.string(), quantity: z.nullable(z.string()), unit_cost_cents: z.nullable(z.int()) })),
    missing: z.array(z.object({ line_id: z.guid(), code: z.string(), name: z.string() })),
  }),
})
export type InvoiceComparison = z.infer<typeof comparisonSchema>['comparison']

const appliedSchema = z.object({ order: orderSchema, changed: z.int() })

/** Reads an invoice PDF for a received order and compares it with what was booked. */
export async function readOrderInvoice(orderId: string, file: File, client: ApiClient = api): Promise<InvoiceComparison> {
  const form = new FormData()
  form.set('file', file)
  const answer = await client.request(`/api/purchasing/orders/${orderId}/invoice/read`, { method: 'POST', body: form, schema: comparisonSchema })
  return answer.comparison
}

/** Puts confirmed purchase prices (cents per unit) through; answers the order again and how many lines changed. */
export async function applyOrderInvoice(
  orderId: string,
  lines: { line_id: string; unit_cost_cents: number }[],
  documentNumber: string,
  client: ApiClient = api,
): Promise<{ order: Order; changed: number }> {
  return client.request(`/api/purchasing/orders/${orderId}/invoice/apply`, {
    method: 'POST',
    body: { lines, document_number: documentNumber },
    schema: appliedSchema,
  })
}
