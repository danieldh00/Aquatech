import * as z from 'zod/mini'

import { api, type ApiClient } from '@/api/http'

/**
 * Client for the start screen and article screen of the mobile app (Melding: TAK-0036): "Aandacht nodig" (free time,
 * late, not confirmed), "Recent vastgelegd" (the last conversations and photos) and what of an article is on the way.
 * No prices.
 */

const attentionSchema = z.object({
  kind: z.enum(['free_time', 'late', 'not_confirmed']),
  title: z.string(),
  meta: z.string(),
  order_id: z.nullable(z.guid()),
  shipment_id: z.nullable(z.guid()),
})
export type AttentionItem = z.infer<typeof attentionSchema>

const recentSchema = z.object({
  id: z.guid(),
  kind: z.string(),
  topic: z.string(),
  channel: z.string(),
  body: z.string(),
  occurred_at: z.string(),
  by: z.string(),
  supplier: z.string(),
  order_id: z.nullable(z.guid()),
  order_number: z.string(),
})
export type RecentItem = z.infer<typeof recentSchema>

const overviewSchema = z.object({ attention: z.array(attentionSchema), recent: z.array(recentSchema) })
export type AttentionOverview = z.infer<typeof overviewSchema>

const incomingSchema = z.object({
  open: z.string(),
  orders: z.array(z.object({ id: z.guid(), number: z.string(), expected_on: z.nullable(z.string()), open: z.string() })),
})
export type ArticleIncoming = z.infer<typeof incomingSchema>

export function fetchAttention(client: ApiClient = api): Promise<AttentionOverview> {
  return client.request('/api/purchasing/attention', { schema: overviewSchema })
}

export function fetchIncoming(articleId: string, client: ApiClient = api): Promise<ArticleIncoming> {
  return client.request(`/api/purchasing/articles/${encodeURIComponent(articleId)}/incoming`, { schema: incomingSchema })
}
