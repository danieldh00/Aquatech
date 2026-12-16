import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the shipping data of one article (Melding: TAK-0035): per unit (base unit, then each packaging) a shape
 * with its measures in whole millimetres and a weight in grams, under /api/articles/{id}/shipping.
 */

export const SHIPPING_SHAPES = [
  { value: 'stuk', label: 'Stuk' },
  { value: 'doos', label: 'Doos' },
  { value: 'zak', label: 'Zak' },
  { value: 'rol', label: 'Rol' },
] as const
export type ShippingShape = (typeof SHIPPING_SHAPES)[number]['value']

const specSchema = z.object({
  packaging_code: z.nullable(z.string()),
  shape: z.enum(['stuk', 'doos', 'zak', 'rol']),
  length_mm: z.nullable(z.int()),
  width_mm: z.nullable(z.int()),
  height_mm: z.nullable(z.int()),
  outer_diameter_mm: z.nullable(z.int()),
  inner_diameter_mm: z.nullable(z.int()),
  weight_grams: z.nullable(z.int()),
})
export type ShippingSpec = z.infer<typeof specSchema>

const shippingSchema = z.object({
  data: z.object({
    article_id: z.guid(),
    inherits_from_group: z.boolean(),
    units: z.array(z.object({
      packaging_code: z.nullable(z.string()),
      name: z.string(),
      factor: z.int(),
      own: z.nullable(specSchema),
      applies: z.nullable(z.extend(specSchema, { source: z.string() })),
    })),
  }),
})
export type ArticleShipping = z.infer<typeof shippingSchema>['data']
export type ShippingUnit = ArticleShipping['units'][number]

/** The shipping data per unit of an article. */
export async function fetchArticleShipping(articleId: string, client: ApiClient = api): Promise<ArticleShipping> {
  return (await client.request(`/api/articles/${articleId}/shipping`, { schema: shippingSchema })).data
}

/** Replaces the shipping data of an article. */
export async function updateArticleShipping(articleId: string, units: ShippingSpec[], client: ApiClient = api): Promise<ArticleShipping> {
  return (await client.request(`/api/articles/${articleId}/shipping`, { method: 'PUT', body: { units }, schema: shippingSchema })).data
}
