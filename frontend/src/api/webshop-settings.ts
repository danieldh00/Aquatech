import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Settings of the webshop in Beheer > Webshop: discounts per article category for business customers (ADR 0045) and
 * delivery methods per category (ADR 0093). Both lists are replaced as a whole on saving.
 */

export const DELIVERY_METHODS = ['dpd', 'eigen', 'pallet'] as const

const discountSchema = z.object({ category_id: z.guid(), discount_bp: z.int() })
export type CategoryDiscountRule = z.infer<typeof discountSchema>

const deliveryRuleSchema = z.object({ method: z.string(), min_qty: z.int(), max_qty: z.nullable(z.int()) })
export type DeliveryRule = z.infer<typeof deliveryRuleSchema>

const deliveryCategorySchema = z.object({ category_id: z.guid(), rules: z.array(deliveryRuleSchema) })
export type DeliveryCategory = z.infer<typeof deliveryCategorySchema>

export async function fetchCategoryDiscounts(client: ApiClient = api): Promise<CategoryDiscountRule[]> {
  return (await client.request('/api/webshop/category-discounts', { schema: z.object({ rules: z.array(discountSchema) }) })).rules
}

export async function saveCategoryDiscounts(rules: CategoryDiscountRule[], client: ApiClient = api): Promise<CategoryDiscountRule[]> {
  return (await client.request('/api/webshop/category-discounts', { method: 'PUT', body: { rules }, schema: z.object({ rules: z.array(discountSchema) }) })).rules
}

export async function fetchDeliveryRules(client: ApiClient = api): Promise<DeliveryCategory[]> {
  return (await client.request('/api/webshop/delivery-rules', { schema: z.object({ categories: z.array(deliveryCategorySchema) }) })).categories
}

export async function saveDeliveryRules(categories: DeliveryCategory[], client: ApiClient = api): Promise<DeliveryCategory[]> {
  return (await client.request('/api/webshop/delivery-rules', { method: 'PUT', body: { categories }, schema: z.object({ categories: z.array(deliveryCategorySchema) }) })).categories
}

/** Rules as the text of the old screen, for example "dpd:1-99, pallet:100-". */
export function rulesText(rules: readonly DeliveryRule[]): string {
  return rules.map((rule) => `${rule.method}:${String(rule.min_qty)}-${rule.max_qty === null ? '' : String(rule.max_qty)}`).join(', ')
}

/**
 * Reads that text back. Returns null when a part cannot be read (the screen then shows a message); an empty minimum is 1,
 * an empty maximum means no upper limit.
 */
export function parseRulesText(text: string): DeliveryRule[] | null {
  const rules: DeliveryRule[] = []
  for (const part of text.split(',').map((piece) => piece.trim()).filter((piece) => piece !== '')) {
    const match = /^([a-z]+)\s*:\s*(\d*)\s*-?\s*(\d*)$/i.exec(part)
    if (match === null) return null
    const method = (match[1] ?? '').toLowerCase()
    if (!(DELIVERY_METHODS as readonly string[]).includes(method)) return null
    const min = match[2] === undefined || match[2] === '' ? 1 : Number(match[2])
    const max = match[3] === undefined || match[3] === '' ? null : Number(match[3])
    rules.push({ method, min_qty: min, max_qty: max })
  }
  return rules
}

/** A percentage as typed ("12,5") in basis points (1250); null when it is not a number between 0,01 and 90. */
export function percentToBp(text: string): number | null {
  const value = Number(text.trim().replace(',', '.'))
  if (!Number.isFinite(value) || text.trim() === '') return null
  const bp = Math.round(value * 100)
  return bp >= 1 && bp <= 9000 ? bp : null
}

/** Basis points as a Dutch percentage ("12,5"). */
export function bpToPercent(bp: number): string {
  return (bp / 100).toLocaleString('nl-NL', { maximumFractionDigits: 2 })
}

/*
 * Shipping methods, rates per country and lead times of the shop (ADR 0123): `GET|PUT /api/webshop/shipping`. Amounts in
 * cents incl. VAT; a lead time of null means "on request". Whether search engines may index the shop: `/api/webshop/seo`.
 */

export const CARRIERS = ['dpd', 'pallet', 'eigen'] as const
export type Carrier = (typeof CARRIERS)[number]

const leadSchema = z.nullable(z.object({ min: z.int(), max: z.int() }))
const zoneSchema = z.object({
  country: z.string(),
  name: z.string(),
  free_from_cents: z.int(),
  tiers: z.array(z.object({ up_to_grams: z.int(), price_cents: z.int() })),
  qty_tiers: z.array(z.object({ up_to_qty: z.int(), price_cents: z.int() })),
})
export type ShippingZone = z.infer<typeof zoneSchema>
const carrierSchema = z.object({ enabled: z.boolean(), label: z.string(), lead_days: leadSchema, day_type: z.string(), zones: z.array(zoneSchema) })
export type ShippingCarrier = z.infer<typeof carrierSchema>
const shippingSchema = z.object({
  pickup: z.object({ enabled: z.boolean(), label: z.string(), note: z.string(), lead_days: leadSchema, day_type: z.string() }),
  default_weight_grams: z.int(),
  carriers: z.object({ dpd: carrierSchema, pallet: carrierSchema, eigen: carrierSchema }),
})
export type ShippingSettings = z.infer<typeof shippingSchema>

export async function fetchShipping(client: ApiClient = api): Promise<ShippingSettings> {
  return (await client.request('/api/webshop/shipping', { schema: z.object({ shipping: shippingSchema }) })).shipping
}

export async function saveShipping(shipping: ShippingSettings, client: ApiClient = api): Promise<ShippingSettings> {
  return (await client.request('/api/webshop/shipping', { method: 'PUT', body: shipping, schema: z.object({ shipping: shippingSchema }) })).shipping
}

const seoSchema = z.object({ seo: z.object({ indexing: z.boolean() }) })

export async function fetchSeo(client: ApiClient = api): Promise<boolean> {
  return (await client.request('/api/webshop/seo', { schema: seoSchema })).seo.indexing
}

export async function saveSeo(indexing: boolean, client: ApiClient = api): Promise<boolean> {
  return (await client.request('/api/webshop/seo', { method: 'PUT', body: { indexing }, schema: seoSchema })).seo.indexing
}

const measurementSchema = z.object({
  measurement: z.object({ analytics_id: z.string(), clarity_id: z.string(), analytics_on: z.boolean(), clarity_on: z.boolean() }),
})
export type MeasurementSettings = z.infer<typeof measurementSchema>['measurement']

/** The Google Analytics and Clarity IDs of the shop and whether their modules are on (the switch is in Beheer > Modules). */
export async function fetchMeasurement(client: ApiClient = api): Promise<MeasurementSettings> {
  return (await client.request('/api/webshop/measurement', { schema: measurementSchema })).measurement
}

/** Saves both IDs; an empty text clears one. */
export async function saveMeasurement(analyticsId: string, clarityId: string, client: ApiClient = api): Promise<MeasurementSettings> {
  return (await client.request('/api/webshop/measurement', {
    method: 'PUT', body: { analytics_id: analyticsId.trim(), clarity_id: clarityId.trim() }, schema: measurementSchema,
  })).measurement
}

/** Cents as a Dutch amount without currency sign ("6,95"). */
export function centsToEuros(cents: number): string {
  return (cents / 100).toLocaleString('nl-NL', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: false })
}

/** An amount as typed ("6,95" or "150") in cents; null when it is no amount of 0 or more. */
export function eurosToCents(text: string): number | null {
  const clean = text.trim().replace(',', '.')
  if (!/^\d+(\.\d{1,2})?$/.test(clean)) return null
  return Math.round(Number(clean) * 100)
}

/** Rate classes as the text of the old screen: "2000=6,95; 5000=8,95" (up to weight or quantity = price incl. VAT). */
export function tiersText(tiers: readonly { bound: number; cents: number }[]): string {
  return tiers.map((tier) => `${String(tier.bound)}=${centsToEuros(tier.cents)}`).join('; ')
}

/** Reads that text back; null when a part cannot be read. */
export function parseTiersText(text: string): { bound: number; cents: number }[] | null {
  const tiers: { bound: number; cents: number }[] = []
  for (const part of text.split(';').map((piece) => piece.trim()).filter((piece) => piece !== '')) {
    const match = /^(\d+)\s*=\s*(\S+)$/.exec(part)
    const cents = match === null ? null : eurosToCents(match[2] ?? '')
    if (match === null || cents === null || Number(match[1]) < 1) return null
    tiers.push({ bound: Number(match[1]), cents })
  }
  return tiers
}

const onAccountSchema = z.enum(['iedereen', 'zakelijk', 'nooit'])
const paymentSchema = z.object({ payment: z.object({ online: z.boolean(), on_account: onAccountSchema, hold_hours: z.number(), payment_reminder: z.boolean(), account_hold_days: z.number() }) })

export type PaymentOptions = z.infer<typeof paymentSchema>['payment']

/** How customers may pay in the shop (Beheer > Webshop > Betalen): `/api/webshop/payment`. */
export async function fetchPaymentOptions(client: ApiClient = api): Promise<PaymentOptions> {
  return (await client.request('/api/webshop/payment', { schema: paymentSchema })).payment
}

export async function savePaymentOptions(options: PaymentOptions, client: ApiClient = api): Promise<PaymentOptions> {
  return (await client.request('/api/webshop/payment', { method: 'PUT', body: options, schema: paymentSchema })).payment
}

const keywordItemSchema = z.object({ article_id: z.guid(), code: z.string(), name: z.string(), seo_description: z.string(), keywords_after: z.string() })
const keywordPreviewSchema = z.object({ total: z.int(), shown: z.int(), items: z.array(keywordItemSchema) })
/** Articles whose description for search engines is a keyword list, with what Zoekwoorden would become (TAK-0039). */
export type KeywordPreview = z.infer<typeof keywordPreviewSchema>

/** The preview of the keyword lists that would move from the description for search engines to Zoekwoorden. */
export function fetchKeywordLists(client: ApiClient = api): Promise<KeywordPreview> {
  return client.request('/api/webshop/keyword-lists', { schema: keywordPreviewSchema })
}

/** Moves the keyword lists of the chosen articles; the server checks each one again. Returns how many changed. */
export async function moveKeywordLists(ids: string[], client: ApiClient = api): Promise<number> {
  return (await client.request('/api/webshop/keyword-lists', { method: 'POST', body: { ids }, schema: z.object({ changed: z.int() }) })).changed
}
