import * as z from 'zod/mini'

import { categoryTreeOrder } from './articles'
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
  // Limits for the automatic class (TAK-0153); null = no limit. Grams and millimetres.
  max_weight_grams: z.nullable(z.int()),
  max_girth_mm: z.nullable(z.int()),
  max_length_mm: z.nullable(z.int()),
})
export type ShippingClass = z.infer<typeof classSchema>

const islandSchema = z.object({ name: z.string(), from: z.int(), to: z.int() })
export type IslandRange = z.infer<typeof islandSchema>

const categorySchema = z.object({ id: z.guid(), parent_id: z.nullable(z.guid()), level: z.int(), sort: z.int(), name: z.string(), shipping_class_id: z.nullable(z.guid()) })
export type ClassCategory = z.infer<typeof categorySchema>

const settingsSchema = z.object({ data: z.object({ classes: z.array(classSchema), islands: z.array(islandSchema), categories: z.array(categorySchema) }) })
export type ShippingClassSettings = z.infer<typeof settingsSchema>['data']

/** A class as it is sent back: a new class has no id yet. */
export type ShippingClassInput = Omit<ShippingClass, 'id' | 'sort'> & { id: string | null }

/** The category defaults are listed as in Indeling (Melding: TAK-0368). */
function inTreeOrder(settings: ShippingClassSettings): ShippingClassSettings {
  return { ...settings, categories: categoryTreeOrder(settings.categories) }
}

/** The shipping classes, island postcodes and category defaults. */
export async function fetchShippingClasses(client: ApiClient = api): Promise<ShippingClassSettings> {
  return inTreeOrder((await client.request('/api/webshop/shipping-classes', { schema: settingsSchema })).data)
}

/** Replaces the classes (in this order), the island postcodes and the category defaults. */
export async function saveShippingClasses(
  body: { classes: ShippingClassInput[]; islands: IslandRange[]; categories: { id: string; shipping_class_id: string | null }[] },
  client: ApiClient = api,
): Promise<ShippingClassSettings> {
  return inTreeOrder((await client.request('/api/webshop/shipping-classes', { method: 'PUT', body, schema: settingsSchema })).data)
}

/** The class that applies to a unit and why ("automatisch", "handmatig gekozen", "van categorie X ..."); flagged = needs a look. */
const appliesSchema = z.object({
  class_id: z.nullable(z.guid()),
  source: z.enum(['artikel', 'artikelgroep', 'categorie', 'automatisch', 'geen']),
  source_name: z.nullable(z.string()),
  reason: z.string(),
  flagged: z.boolean(),
})
export type ClassApplies = z.infer<typeof appliesSchema>

/** A unit (base unit with code null, or a packaging) with the data the automatic class uses: mm and grams. */
const unitSchema = z.object({
  code: z.nullable(z.string()),
  shape: z.nullable(z.string()),
  length_mm: z.nullable(z.int()),
  width_mm: z.nullable(z.int()),
  height_mm: z.nullable(z.int()),
  outer_diameter_mm: z.nullable(z.int()),
  weight_grams: z.nullable(z.int()),
  girth_mm: z.nullable(z.int()),
  applies: appliesSchema,
})
export type ShippingUnit = z.infer<typeof unitSchema>

const articleClassSchema = z.object({
  data: z.object({
    article_id: z.guid(),
    is_sub_item: z.boolean(),
    shipping_class_id: z.nullable(z.guid()),
    auto: z.boolean(),
    switch_qty: z.nullable(z.int()),
    switch_class_id: z.nullable(z.guid()),
    // shipping_class_id of a packaging: a class id, 'auto' (the default) or null (follows the article).
    packagings: z.array(z.object({ code: z.string(), name: z.string(), factor: z.int(), shipping_class_id: z.nullable(z.string()) })),
    applies: appliesSchema,
    units: z.array(unitSchema),
    classes: z.array(z.object({ id: z.guid(), name: z.string(), pickup_only: z.boolean() })),
  }),
})
export type ArticleShippingClass = z.infer<typeof articleClassSchema>['data']

/** The shipping class of an article, its quantity switch and the class per packaging. */
export async function fetchArticleShippingClass(articleId: string, client: ApiClient = api): Promise<ArticleShippingClass> {
  return (await client.request(`/api/articles/${articleId}/shipping-class`, { schema: articleClassSchema })).data
}

/**
 * Sets the shipping class of an article: a class id, or null with auto (true = automatic from weight and measures,
 * false = follows article group or category). A packaging takes a class id, 'auto' or null (follows the article).
 */
export async function saveArticleShippingClass(
  articleId: string,
  body: { shipping_class_id: string | null; auto: boolean; switch_qty: number | null; switch_class_id: string | null; packagings: { code: string; shipping_class_id: string | null }[] },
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
  body: { customer_id: string | null; lines: { code: string; qty: number }[]; subtotal_excl_cents: number } & ({ address: string } | { country: string; postcode: string | null }),
  client: ApiClient = api,
): Promise<ClassQuote> {
  const path = source === 'quote' ? '/api/quotes/shipping-class' : '/api/webshop/manual-orders/shipping-class'
  return (await client.request(path, { method: 'POST', body, schema: classQuoteSchema })).shipping_class
}
