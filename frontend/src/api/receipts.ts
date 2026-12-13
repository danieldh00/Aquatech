import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Goods receipt in the orderpick app (ADR 0141): the ordered purchase orders, a lookup on a scanned code, one order with
 * its lines and the receipt itself. The API never sends prices here. Quantities are decimal text.
 */

const summarySchema = z.object({
  id: z.uuid(),
  number: z.string(),
  supplier_name: z.string(),
  supplier_reference: z.string(),
  expected_on: z.nullable(z.string()),
  ordered_at: z.nullable(z.string()),
  line_count: z.int(),
  open_quantity: z.string(),
  partial: z.boolean(),
})
export type ReceiptSummary = z.infer<typeof summarySchema>

const lineSchema = z.object({
  id: z.uuid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  supplier_sku: z.string(),
  location: z.string(),
  ordered: z.string(),
  received: z.string(),
  open: z.string(),
  scan_codes: z.array(z.string()),
})
export type ReceiptLine = z.infer<typeof lineSchema>

const orderSchema = z.extend(summarySchema, { lines: z.array(lineSchema) })
export type ReceiptOrder = z.infer<typeof orderSchema>

const lookupSchema = z.object({ kind: z.enum(['order', 'article', 'none']), orders: z.array(summarySchema) })
export type ReceiptLookup = z.infer<typeof lookupSchema>

const resultSchema = z.object({
  number: z.string(),
  status: z.string(),
  complete: z.boolean(),
  pieces: z.string(),
  lines: z.array(z.object({ line_id: z.uuid(), quantity: z.string() })),
})
export type ReceiptResult = z.infer<typeof resultSchema>

export async function fetchReceipts(client: ApiClient = api): Promise<ReceiptSummary[]> {
  const result = await client.request('/api/orderpick/receipts', { schema: z.object({ data: z.array(summarySchema) }) })
  return result.data
}

export function lookupReceipt(code: string, client: ApiClient = api): Promise<ReceiptLookup> {
  return client.request(`/api/orderpick/receipts/lookup?code=${encodeURIComponent(code)}`, { schema: lookupSchema })
}

export async function fetchReceipt(id: string, client: ApiClient = api): Promise<ReceiptOrder> {
  const result = await client.request(`/api/orderpick/receipts/${encodeURIComponent(id)}`, { schema: z.object({ order: orderSchema }) })
  return result.order
}

/** Books what was counted; `seen` is the received quantity the screen knew (a changed order is refused with 409). */
export function receiveReceipt(
  id: string,
  lines: { line_id: string; quantity: string; seen: string }[],
  allowOver: boolean,
  client: ApiClient = api,
): Promise<ReceiptResult> {
  return client.request(`/api/orderpick/receipts/${encodeURIComponent(id)}/receive`, {
    method: 'POST',
    body: allowOver ? { lines, allow_over: true } : { lines },
    schema: resultSchema,
  })
}
