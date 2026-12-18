import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the rest of supplier price lists (ADR 0127): purchase discount rules per supplier (per article or
 * category) and the prices that wait for their effective date. Everything needs the right `voorraad`.
 */

const ruleSchema = z.object({
  article_id: z.nullable(z.guid()),
  article_code: z.optional(z.nullable(z.string())),
  article_name: z.optional(z.nullable(z.string())),
  category_id: z.nullable(z.guid()),
  discount_pct: z.string(),
})
export type DiscountRule = z.infer<typeof ruleSchema>

export const discountRulesSchema = z.object({ default_discount_pct: z.nullable(z.string()), rules: z.array(ruleSchema) })
export type DiscountRules = z.infer<typeof discountRulesSchema>

/** One rule as the screen sends it: an article by its code, or a category. */
export interface DiscountRuleInput {
  article_code?: string
  category_id?: string
  discount_pct: string
}

export const priceChangesSchema = z.object({
  changes: z.array(
    z.object({
      id: z.guid(),
      supplier_id: z.guid(),
      supplier_name: z.string(),
      article_id: z.guid(),
      code: z.string(),
      name: z.string(),
      effective_on: z.string(),
      gross_price_cents: z.nullable(z.int()),
      discount_pct: z.nullable(z.string()),
      cost_price_cents: z.int(),
      current_cost_price_cents: z.nullable(z.int()),
    }),
  ),
})
export type PriceChange = z.infer<typeof priceChangesSchema>['changes'][number]

function rulesPath(supplierId: string): string {
  return `/api/purchasing/suppliers/${encodeURIComponent(supplierId)}/discount-rules`
}

export function fetchDiscountRules(supplierId: string, client: ApiClient = api): Promise<DiscountRules> {
  return client.request(rulesPath(supplierId), { schema: discountRulesSchema })
}

/** Replaces all rules of the supplier. */
export function updateDiscountRules(supplierId: string, rules: DiscountRuleInput[], client: ApiClient = api): Promise<DiscountRules> {
  return client.request(rulesPath(supplierId), { method: 'PUT', body: { rules }, schema: discountRulesSchema })
}

export function fetchPriceChanges(supplierId: string, client: ApiClient = api): Promise<PriceChange[]> {
  return client
    .request(`/api/purchasing/price-changes?supplier_id=${encodeURIComponent(supplierId)}`, { schema: priceChangesSchema })
    .then((result) => result.changes)
}

/** Cancels a waiting price; the current price stays. */
export function cancelPriceChange(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/purchasing/price-changes/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

const historyRowSchema = z.object({
  id: z.guid(),
  supplier_name: z.string(),
  source: z.string(),
  file_name: z.string(),
  effective_on: z.string(),
  gross_price_cents: z.nullable(z.int()),
  discount_pct: z.nullable(z.string()),
  cost_price_cents: z.int(),
  /** Price before this change (article-level changes only). */
  old_cost_price_cents: z.optional(z.nullable(z.int())),
})
export type PriceHistoryRow = z.infer<typeof historyRowSchema>

export const priceHistorySchema = z.object({ history: z.array(historyRowSchema), pending: z.array(historyRowSchema) })
export type PriceHistory = z.infer<typeof priceHistorySchema>

/** The purchase prices of one article over time: what took effect and what waits for its date. */
export function fetchPriceHistory(articleId: string, client: ApiClient = api): Promise<PriceHistory> {
  return client.request(`/api/purchasing/articles/${encodeURIComponent(articleId)}/price-history`, { schema: priceHistorySchema })
}

/** Adds a purchase price with an effective date at one supplier of the article (today = at once, later = waits). */
export function addArticlePrice(
  articleId: string,
  input: { supplier_id: string; cost_price_cents: number; effective_on: string | null },
  client: ApiClient = api,
): Promise<{ result: string; effective_on: string }> {
  return client.request(`/api/purchasing/articles/${encodeURIComponent(articleId)}/prices`, {
    method: 'POST',
    body: input,
    schema: z.object({ result: z.string(), effective_on: z.string() }),
  })
}
