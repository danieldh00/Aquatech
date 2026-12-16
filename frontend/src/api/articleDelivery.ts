import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the delivery terms of one article (ADR 0093, Melding: TAK-0101): the delivery rules (method with a
 * quantity range in the base unit) and the own lead time in days, under /api/articles/{id}/delivery.
 */

export const DELIVERY_METHODS = [
  { value: 'dpd', label: 'DPD' },
  { value: 'pallet', label: 'Pallet' },
  { value: 'eigen', label: 'Eigen transport' },
] as const

const ruleSchema = z.object({
  method: z.enum(['dpd', 'eigen', 'pallet']),
  min_qty: z.int(),
  max_qty: z.nullable(z.int()),
})
export type DeliveryRule = z.infer<typeof ruleSchema>

const deliverySchema = z.object({
  data: z.object({
    article_id: z.guid(),
    delivery_rules: z.array(ruleSchema),
    lead_days_min: z.nullable(z.int()),
    lead_days_max: z.nullable(z.int()),
  }),
})
export type ArticleDelivery = z.infer<typeof deliverySchema>['data']

export interface ArticleDeliveryInput {
  delivery_rules: DeliveryRule[]
  lead_days_min: number | null
  lead_days_max: number | null
}

/** The own delivery rules and lead time of an article. */
export async function fetchArticleDelivery(articleId: string, client: ApiClient = api): Promise<ArticleDelivery> {
  return (await client.request(`/api/articles/${articleId}/delivery`, { schema: deliverySchema })).data
}

/** Replaces the delivery rules and lead time of an article. */
export async function updateArticleDelivery(articleId: string, input: ArticleDeliveryInput, client: ApiClient = api): Promise<ArticleDelivery> {
  return (await client.request(`/api/articles/${articleId}/delivery`, { method: 'PUT', body: input, schema: deliverySchema })).data
}
