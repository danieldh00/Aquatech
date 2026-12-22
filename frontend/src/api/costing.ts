import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { sensitiveNullable, sensitiveNumber } from './sensitive'

/**
 * Nacalculatie per werkorder (ADR 0084): begroting naast geboekte uren, materiaalverbruik en facturen, met kosten en
 * marge. Bedragen in centen excl. btw, aantallen in honderdsten. Alleen met het recht `nacalculatie`.
 */

const totalsSchema = z.object({
  labour_cents: z.int(),
  materials_cents: z.int(),
  other_cents: z.int(),
  subtotal_cents: z.int(),
  discount_cents: z.int(),
  net_cents: z.int(),
})

const materialSchema = z.object({
  code: z.string(),
  description: z.string(),
  unit: z.string(),
  planned_hundredths: z.int(),
  used_hundredths: z.int(),
  diff_hundredths: z.int(),
  price_cents: z.int(),
  cost_price_cents: sensitiveNullable(z.int()),
  planned_cents: z.int(),
  used_cents: z.int(),
  used_cost_cents: sensitiveNullable(z.int()),
  extra: z.boolean(),
})

export const costingSchema = z.object({
  work_order: z.object({ id: z.guid(), number: z.string(), title: z.string() }),
  quote: z.nullable(z.object({ id: z.guid(), number: z.string() })),
  source: z.string(),
  labour: z.object({
    planned_hundredths: z.int(),
    actual_hundredths: z.int(),
    diff_hundredths: z.int(),
    rate_cents: z.int(),
    cost_rate_cents: sensitiveNumber(),
    planned_cents: z.int(),
    actual_cents: z.int(),
    cost_cents: sensitiveNumber(),
  }),
  materials: z.array(materialSchema),
  discount_note: z.string(),
  has_discount: z.boolean(),
  budget: totalsSchema,
  actual: totalsSchema,
  cost: z.object({ labour_cents: z.int(), materials_cents: z.int(), total_cents: z.int(), complete: z.boolean() }),
  invoiced: z.object({ amount_cents: z.int(), count: z.int(), concepts: z.int(), numbers: z.array(z.string()) }),
  revenue_cents: z.int(),
  revenue_source: z.string(),
  margin_cents: sensitiveNumber(),
  margin_bp: sensitiveNullable(z.int()),
  warnings: z.array(z.string()),
})

export type Costing = z.infer<typeof costingSchema>
export type CostingMaterial = z.infer<typeof materialSchema>

export const REVENUE_SOURCES: Record<string, string> = {
  factuur: 'gefactureerd',
  offerte: 'volgens offerte',
  schatting: 'schatting uit de werkorder',
}

export function fetchCosting(workOrderId: string, client: ApiClient = api): Promise<Costing> {
  return client.request(`/api/workorders/${encodeURIComponent(workOrderId)}/costing`, { schema: costingSchema })
}

export function downloadCosting(workOrderId: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/workorders/${encodeURIComponent(workOrderId)}/costing.xlsx`)
}
