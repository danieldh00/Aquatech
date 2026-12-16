import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the shipping classes of the webshop (Melding: TAK-0080, ADR 0152): the classes with rate and free-shipping
 * threshold per customer type (cents excl. VAT, null = never free), the Wadden Islands rule, the island postcodes and
 * the default class per category, under /api/webshop/shipping-classes; and the class of one article under
 * /api/articles/{id}/shipping-class.
 */

export const ISLAND_RULES = [
  { value: 'normaal', label: 'Normaal' },
  { value: 'toeslag', label: 'Toeslag' },
  { value: 'niet', label: 'Niet mogelijk' },
] as const
export type IslandRule = (typeof ISLAND_RULES)[number]['value']

const classSchema = z.object({
  id: z.guid(),
  name: z.string(),
  sort: z.int(),
  rate_cents: z.int(),
  free_private_cents: z.nullable(z.int()),
  free_business_cents: z.nullable(z.int()),
  free_wholesale_cents: z.nullable(z.int()),
  pickup_only: z.boolean(),
  island_rule: z.enum(['normaal', 'toeslag', 'niet']),
  island_surcharge_cents: z.int(),
})
export type ShippingClass = z.infer<typeof classSchema>

const islandSchema = z.object({ name: z.string(), from: z.int(), to: z.int() })
export type IslandRange = z.infer<typeof islandSchema>

const categorySchema = z.object({ id: z.guid(), parent_id: z.nullable(z.guid()), level: z.int(), name: z.string(), shipping_class_id: z.nullable(z.guid()) })
export type ClassCategory = z.infer<typeof categorySchema>

const settingsSchema = z.object({ data: z.object({ classes: z.array(classSchema), islands: z.array(islandSchema), categories: z.array(categorySchema) }) })
export type ShippingClassSettings = z.infer<typeof settingsSchema>['data']

/** A class as it is sent back: a new class has no id yet. */
export type ShippingClassInput = Omit<ShippingClass, 'id' | 'sort'> & { id: string | null }

/** The shipping classes, island postcodes and category defaults. */
export async function fetchShippingClasses(client: ApiClient = api): Promise<ShippingClassSettings> {
  return (await client.request('/api/webshop/shipping-classes', { schema: settingsSchema })).data
}

/** Replaces the classes (in this order), the island postcodes and the category defaults. */
export async function saveShippingClasses(
  body: { classes: ShippingClassInput[]; islands: IslandRange[]; categories: { id: string; shipping_class_id: string | null }[] },
  client: ApiClient = api,
): Promise<ShippingClassSettings> {
  return (await client.request('/api/webshop/shipping-classes', { method: 'PUT', body, schema: settingsSchema })).data
}

const articleClassSchema = z.object({
  data: z.object({
    article_id: z.guid(),
    is_sub_item: z.boolean(),
    shipping_class_id: z.nullable(z.guid()),
    switch_qty: z.nullable(z.int()),
    switch_class_id: z.nullable(z.guid()),
    packagings: z.array(z.object({ code: z.string(), name: z.string(), factor: z.int(), shipping_class_id: z.nullable(z.guid()) })),
    applies: z.object({ class_id: z.nullable(z.guid()), source: z.enum(['artikel', 'artikelgroep', 'categorie', 'geen']), source_name: z.nullable(z.string()) }),
    classes: z.array(z.object({ id: z.guid(), name: z.string(), pickup_only: z.boolean() })),
  }),
})
export type ArticleShippingClass = z.infer<typeof articleClassSchema>['data']

/** The shipping class of an article, its quantity switch and the class per packaging. */
export async function fetchArticleShippingClass(articleId: string, client: ApiClient = api): Promise<ArticleShippingClass> {
  return (await client.request(`/api/articles/${articleId}/shipping-class`, { schema: articleClassSchema })).data
}

/** Sets the shipping class of an article (null = follows article group or category). */
export async function saveArticleShippingClass(
  articleId: string,
  body: { shipping_class_id: string | null; switch_qty: number | null; switch_class_id: string | null; packagings: { code: string; shipping_class_id: string | null }[] },
  client: ApiClient = api,
): Promise<ArticleShippingClass> {
  return (await client.request(`/api/articles/${articleId}/shipping-class`, { method: 'PUT', body, schema: articleClassSchema })).data
}

const classQuoteSchema = z.object({
  shipping_class: z.object({
    active: z.boolean(),
    class: z.nullable(z.object({ id: z.guid(), name: z.string() })),
    rate_cents: z.int(),
    free_from_cents: z.nullable(z.int()),
    free: z.boolean(),
    remaining_cents: z.nullable(z.int()),
    shipping_excl_cents: z.int(),
    island: z.nullable(z.string()),
    island_surcharge_cents: z.int(),
    total_excl_cents: z.int(),
    delivery_possible: z.boolean(),
    blocked_reason: z.nullable(z.enum(['alleen_afhalen', 'eiland'])),
    blocked_articles: z.array(z.string()),
  }),
})
/** The shipping-class cost of a set of lines (inactive = no line has a class). */
export type ClassQuote = z.infer<typeof classQuoteSchema>['shipping_class']

/** Where the lines come from: a quote (right offertes) or a manual order (right beheer). */
export type ClassQuoteSource = 'quote' | 'manual-order'

/**
 * The shipping-class cost for the lines of a quote or a manual order. Nothing is saved; codes without an article
 * count for nothing.
 */
export async function calculateClassShipping(
  source: ClassQuoteSource,
  body: { customer_id: string | null; lines: { code: string; qty: number }[]; subtotal_excl_cents: number; postcode: string | null },
  client: ApiClient = api,
): Promise<ClassQuote> {
  const path = source === 'quote' ? '/api/quotes/shipping-class' : '/api/webshop/manual-orders/shipping-class'
  return (await client.request(path, { method: 'POST', body, schema: classQuoteSchema })).shipping_class
}

/** The four digits of the first Dutch postcode (1234 AB) in an address text, or null (enough for the islands). */
export function postcodeIn(text: string): string | null {
  const match = /\b(\d{4})\s?[A-Za-z]{2}\b/.exec(text)
  return match?.[1] ?? null
}
