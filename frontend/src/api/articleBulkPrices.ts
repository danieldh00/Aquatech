import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the bulk price change of articles (domain Articles, right `voorraad`): a preview with old and new per
 * article, then the change itself. The server calculates both from the same input.
 */

export type BulkPriceMode = 'set' | 'raise' | 'lower'
export type BulkPriceUnit = 'amount' | 'pct'

/** One field: "set to", "raise by" or "lower by"; `value` is cents for an amount, a number for a percentage or a factor. */
export interface BulkPriceSpec {
  mode: BulkPriceMode
  unit: BulkPriceUnit
  value: string
}

export interface BulkPriceChanges {
  cost?: BulkPriceSpec
  sale?: BulkPriceSpec
  factor?: BulkPriceSpec
}

const valuesSchema = z.object({ cost: z.nullable(z.int()), sale: z.nullable(z.int()), factor: z.nullable(z.string()) })

const previewSchema = z.object({
  changing: z.int(),
  skipped: z.int(),
  unknown: z.int(),
  rows: z.array(z.object({ id: z.uuid(), code: z.string(), name: z.string(), before: valuesSchema, after: valuesSchema, skip: z.nullable(z.string()) })),
  deviating: z.object({
    common: z.nullable(z.string()),
    items: z.array(z.object({ code: z.string(), name: z.string(), factor: z.string() })),
  }),
})
export type BulkPricePreview = z.infer<typeof previewSchema>

const appliedSchema = z.object({ done: z.int(), skipped: z.int() })
export type BulkPriceApplied = z.infer<typeof appliedSchema>

export function previewBulkPrices(ids: readonly string[], changes: BulkPriceChanges, client: ApiClient = api): Promise<BulkPricePreview> {
  return client.request('/api/articles/bulk-prices/preview', { method: 'POST', body: { ids, ...changes }, schema: previewSchema })
}

export function applyBulkPrices(ids: readonly string[], changes: BulkPriceChanges, client: ApiClient = api): Promise<BulkPriceApplied> {
  return client.request('/api/articles/bulk-prices', { method: 'POST', body: { ids, ...changes }, schema: appliedSchema })
}
