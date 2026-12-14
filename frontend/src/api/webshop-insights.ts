import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { record } from './record'

/** Own insight counters of the webshop: search terms without a result and the purchase funnel. Only counters. */

const searchMissesSchema = z.object({
  items: z.array(z.object({ term: z.string(), hits: z.int(), first_at: z.string(), last_at: z.string() })),
  max_age_days: z.int(),
})
export type SearchMisses = z.infer<typeof searchMissesSchema>

const stepSchema = z.object({ key: z.string(), label: z.string(), count: z.int() })
const funnelSchema = z.object({
  days: z.int(),
  from: z.string(),
  to: z.string(),
  steps: z.array(z.extend(stepSchema, { of_previous: z.nullable(z.number()) })),
  extra: z.array(stepSchema),
  per_day: z.array(record(z.union([z.string(), z.number()]))),
})
export type FunnelReport = z.infer<typeof funnelSchema>

export function fetchSearchMisses(client: ApiClient = api): Promise<SearchMisses> {
  return client.request('/api/webshop/search-misses', { schema: searchMissesSchema })
}

export function downloadSearchMisses(client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/webshop/search-misses.xlsx')
}

export function fetchFunnel(days: number, client: ApiClient = api): Promise<FunnelReport> {
  return client.request(`/api/webshop/funnel?days=${String(days)}`, { schema: funnelSchema })
}

export function downloadFunnel(days: number, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/webshop/funnel.xlsx?days=${String(days)}`)
}
