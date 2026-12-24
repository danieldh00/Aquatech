import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the webshop terms of one article (ADR 0045, Melding: TAK-0013): whether it is in the shop, the temporary
 * price change for private customers and the wholesale terms, under /api/webshop/articles/{id}/terms (right
 * `voorraad`). promo.value is signed: basis points for `pct` (-2000 = 20% lower), cents excluding VAT for `amount`.
 */

export const PROMO_STATUSES = ['gepland', 'actief', 'verlopen'] as const
export type PromoStatus = (typeof PROMO_STATUSES)[number]

const promoSchema = z.object({
  kind: z.enum(['pct', 'amount']),
  value: z.int(),
  from: z.nullable(z.string()),
  until: z.nullable(z.string()),
  status: z.enum(PROMO_STATUSES),
})
export type Promo = z.infer<typeof promoSchema>

export const articleTermsSchema = z.object({
  article_id: z.guid(),
  published: z.boolean(),
  brand: z.optional(z.string()),
  seo_title: z.optional(z.string()),
  seo_description: z.optional(z.string()),
  keywords: z.optional(z.string()),
  promo: z.nullable(promoSchema),
  pack_size: z.int(),
  min_qty: z.int(),
  price_tiers: z._default(z.array(z.object({ min_qty: z.int(), discount_bp: z.int() })), []),
  /** What a sub-article takes over from its main product in the shop; null for an article without one. */
  inherited: z.optional(z.nullable(z.object({ brand: z.string(), seo_description: z.string(), description: z.string() }))),
})
export type ArticleTerms = z.infer<typeof articleTermsSchema>

export interface ArticleTermsInput {
  published: boolean
  brand: string
  seo_title: string
  seo_description: string
  keywords: string
  promo: { kind: 'pct' | 'amount'; value: number; from: string | null; until: string | null } | null
  pack_size: number
  min_qty: number
  price_tiers: { min_qty: number; discount_bp: number }[]
}

/** The terms of an article (defaults when it never had any). */
export function fetchArticleTerms(articleId: string, client: ApiClient = api): Promise<ArticleTerms> {
  return client.request(`/api/webshop/articles/${articleId}/terms`, { schema: articleTermsSchema })
}

/** Saves all terms of an article at once. */
export function updateArticleTerms(articleId: string, input: ArticleTermsInput, client: ApiClient = api): Promise<ArticleTerms> {
  return client.request(`/api/webshop/articles/${articleId}/terms`, { method: 'PUT', body: input, schema: articleTermsSchema })
}

const seoSuggestionSchema = z.object({
  keywords: z.string(),
  added: z.array(z.string()),
  seo_description: z.string(),
  seo_title: z.string(),
  brand: z.string(),
  /** Empty unless the article has no or hardly any product text. */
  product_text: z.string(),
})
export type SeoSuggestion = z.infer<typeof seoSuggestionSchema>

/** An AI concept of search keywords, title, description, brand and product text (TAK-0039, TAK-0463); nothing is saved on the server. */
export function suggestSeo(articleId: string, client: ApiClient = api): Promise<SeoSuggestion> {
  return client.request(`/api/webshop/articles/${articleId}/seo-suggestion`, { method: 'POST', schema: seoSuggestionSchema })
}

/** "Actie actief", "Aanpassing gepland", ...; empty for no promo or one that ended. */
export function promoLabel(promo: { lowered: boolean; status: PromoStatus } | null): string {
  if (promo === null || promo.status === 'verlopen') return ''
  return `${promo.lowered ? 'Actie' : 'Aanpassing'} ${promo.status}`
}
