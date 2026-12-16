import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Prijsafspraken (ADR 0150): price groups and the matrix of discounts and surcharges per group and article category,
 * `GET /api/price-agreements` and friends. Adjustments are signed basis points: -1500 = 15% discount, +1000 = 10%
 * surcharge, 0 = explicitly nothing. A category without a value inherits from its parent.
 */

const groupSchema = z.object({ id: z.guid(), name: z.string(), sort: z.int(), customer_count: z.int() })
export type PriceGroup = z.infer<typeof groupSchema>

const ruleSchema = z.object({ price_group_id: z.guid(), category_id: z.guid(), adjustment_bp: z.int() })
export type PriceGroupRule = z.infer<typeof ruleSchema>

const overviewSchema = z.object({ groups: z.array(groupSchema), rules: z.array(ruleSchema) })
export type PriceAgreementsOverview = z.infer<typeof overviewSchema>

/** Largest discount and largest surcharge in basis points (the server checks the same bounds). */
export const MIN_BP = -9000
export const MAX_BP = 10000

export function fetchPriceAgreements(client: ApiClient = api): Promise<PriceAgreementsOverview> {
  return client.request('/api/price-agreements', { schema: overviewSchema })
}

export function savePriceGroupRules(rules: PriceGroupRule[], client: ApiClient = api): Promise<PriceAgreementsOverview> {
  return client.request('/api/price-agreements/rules', { method: 'PUT', body: { rules }, schema: overviewSchema })
}

export function createPriceGroup(name: string, client: ApiClient = api): Promise<PriceAgreementsOverview> {
  return client.request('/api/price-agreements/groups', { method: 'POST', body: { name }, schema: overviewSchema })
}

export function renamePriceGroup(id: string, name: string, client: ApiClient = api): Promise<PriceAgreementsOverview> {
  return client.request(`/api/price-agreements/groups/${id}`, { method: 'PATCH', body: { name }, schema: overviewSchema })
}

/** Deletes a group; `moveTo` is where its customers go (null = no group, normal price). */
export function deletePriceGroup(id: string, moveTo: string | null, client: ApiClient = api): Promise<PriceAgreementsOverview> {
  return client.request(`/api/price-agreements/groups/${id}`, { method: 'DELETE', body: { move_to: moveTo }, schema: overviewSchema })
}

/**
 * A typed cell as signed basis points. "+10" is a 10% surcharge; "15", "-15" and "−15" are a 15% discount (the screen
 * proposal shows discounts without a sign); "0" is explicitly nothing. Empty = no own value (inherit): undefined.
 * Null when the text is not a percentage within the bounds.
 */
export function parseAdjustment(text: string): number | null | undefined {
  const clean = text.trim().replace(/−/g, '-').replace(/%/g, '').replace(/,/g, '.').trim()
  if (clean === '') return undefined
  const surcharge = clean.startsWith('+')
  const value = Number(clean.replace(/^[+-]/, '').trim())
  if (!Number.isFinite(value) || value < 0) return null
  const bp = Math.round(value * 100) * (surcharge ? 1 : -1)
  if (bp === 0) return 0
  return bp >= MIN_BP && bp <= MAX_BP ? bp : null
}

/** Signed basis points as the screen shows them: "−15" for a discount, "+10" for a surcharge, "0" for nothing. */
export function formatAdjustment(bp: number): string {
  const percent = (Math.abs(bp) / 100).toLocaleString('nl-NL', { maximumFractionDigits: 2 })
  if (bp === 0) return '0'
  return bp < 0 ? `−${percent}` : `+${percent}`
}

/**
 * The value a category gets from its parents in one group: the own value of the nearest parent, or null when no
 * parent has one (normal price).
 */
export function inheritedAdjustment(
  categoryId: string,
  parents: ReadonlyMap<string, string | null>,
  own: ReadonlyMap<string, number>,
): number | null {
  let current = parents.get(categoryId) ?? null
  for (let steps = 0; current !== null && steps < 6; steps++) {
    const value = own.get(current)
    if (value !== undefined) return value
    current = parents.get(current) ?? null
  }
  return null
}
