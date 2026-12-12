import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Settings of the webshop in Beheer > Webshop: discounts per article category for business customers (ADR 0045) and
 * delivery methods per category (ADR 0093). Both lists are replaced as a whole on saving.
 */

export const DELIVERY_METHODS = ['dpd', 'eigen', 'pallet'] as const

const discountSchema = z.object({ category_id: z.uuid(), discount_bp: z.int() })
export type CategoryDiscountRule = z.infer<typeof discountSchema>

const deliveryRuleSchema = z.object({ method: z.string(), min_qty: z.int(), max_qty: z.nullable(z.int()) })
export type DeliveryRule = z.infer<typeof deliveryRuleSchema>

const deliveryCategorySchema = z.object({ category_id: z.uuid(), rules: z.array(deliveryRuleSchema) })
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
