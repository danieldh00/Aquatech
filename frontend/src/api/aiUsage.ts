import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/** AI-kosten (Beheer > Systeem > AI-kosten): requests to the AI service with tokens and cost, per period. */

const groupSchema = z.object({
  key: z.string(),
  label: z.string(),
  requests: z.int(),
  input_tokens: z.int(),
  output_tokens: z.int(),
  cost_eur: z.number(),
  cost_usd: z.number(),
})
export type AiUsageGroup = z.infer<typeof groupSchema>

const requestSchema = z.object({
  id: z.string(),
  at: z.string(),
  user: z.nullable(z.string()),
  feature: z.string(),
  model: z.string(),
  input_tokens: z.int(),
  output_tokens: z.int(),
  cost_eur: z.number(),
})
export type AiUsageRequest = z.infer<typeof requestSchema>

const totalSchema = z.object({
  requests: z.int(),
  input_tokens: z.int(),
  output_tokens: z.int(),
  cost_eur: z.number(),
  cost_usd: z.number(),
})

const aiUsageSchema = z.object({
  from: z.string(),
  to: z.string(),
  eur_cents_per_usd: z.int(),
  model: z.string(),
  total: totalSchema,
  by_feature: z.array(groupSchema),
  by_model: z.array(groupSchema),
  by_user: z.array(groupSchema),
  requests: z.object({ data: z.array(requestSchema), total: z.int(), page: z.int(), per_page: z.int() }),
})
export type AiUsage = z.infer<typeof aiUsageSchema>

export interface AiUsageQuery {
  from: string
  to: string
  page: number
  perPage: number
}

function params(query: Partial<AiUsageQuery>): string {
  const search = new URLSearchParams()
  if (query.from) search.set('from', query.from)
  if (query.to) search.set('to', query.to)
  if (query.page !== undefined) search.set('page', String(query.page))
  if (query.perPage !== undefined) search.set('per_page', String(query.perPage))
  return search.toString()
}

export function fetchAiUsage(query: AiUsageQuery, client: ApiClient = api): Promise<AiUsage> {
  return client.request(`/api/admin/ai-usage?${params(query)}`, { schema: aiUsageSchema })
}

export function downloadAiUsage(query: Pick<AiUsageQuery, 'from' | 'to'>, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/admin/ai-usage/export?${params(query)}`)
}
