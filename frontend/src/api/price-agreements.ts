import * as z from 'zod/mini'

import { inputToBp } from '@/utils/number-input'

import { api, type ApiClient } from './http'
import { sensitiveNullable, sensitiveNumber } from './sensitive'

/**
 * Prijsafspraken (ADR 0150): price groups and the matrix of discounts and surcharges per group and article category,
 * `GET /api/price-agreements` and friends. Adjustments are signed basis points: -1500 = 15% discount, +1000 = 10%
 * surcharge, 0 = explicitly nothing. A category without a value inherits from its parent.
 */

const groupSchema = z.object({ id: z.guid(), name: z.string(), sort: z.int(), customer_count: z.int() })
export type PriceGroup = z.infer<typeof groupSchema>

const ruleSchema = z.object({ price_group_id: z.guid(), category_id: z.guid(), adjustment_bp: z.int() })
export type PriceGroupRule = z.infer<typeof ruleSchema>

const overviewSchema = z.object({ groups: z.array(groupSchema), rules: z.array(ruleSchema), version: z.optional(z.string()) })
export type PriceAgreementsOverview = z.infer<typeof overviewSchema>

/** Largest discount and largest surcharge in basis points (the server checks the same bounds). */
export const MIN_BP = -9000
export const MAX_BP = 10000

export function fetchPriceAgreements(client: ApiClient = api): Promise<PriceAgreementsOverview> {
  return client.request('/api/price-agreements', { schema: overviewSchema })
}

/** Replaces the whole matrix. `version` is the one the page loaded: the server refuses with code `changed` when it is another one now. */
export function savePriceGroupRules(rules: PriceGroupRule[], version: string | undefined, client: ApiClient = api): Promise<PriceAgreementsOverview> {
  return client.request('/api/price-agreements/rules', { method: 'PUT', body: { rules, version }, schema: overviewSchema })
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
  const clean = text.trim().replace(/−/g, '-').replace(/%/g, '').trim()
  if (clean === '') return undefined
  const surcharge = clean.startsWith('+')
  const digits = clean.replace(/^[+-]/, '').trim()
  // A lone sign ("-" or "+") is unfinished input, not 0.
  if (digits === '') return null
  const value = inputToBp(digits)
  if (value === null || value === undefined) return null
  const bp = value * (surcharge ? 1 : -1)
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

const agreementSchema = z.object({
  id: z.guid(),
  target: z.enum(['categorie', 'artikel']),
  category_id: z.nullable(z.guid()),
  article_id: z.nullable(z.guid()),
  article_code: z.nullable(z.string()),
  article_name: z.nullable(z.string()),
  kind: z.enum(['korting', 'opslag', 'netto']),
  value_bp: z.nullable(z.int()),
  net_price_cents: sensitiveNullable(z.int()),
  project: z.nullable(z.string()),
  valid_until: z.nullable(z.string()),
  note: z.nullable(z.string()),
  expired: z.boolean(),
  group_bp: z.nullable(z.int()),
  group_price_cents: sensitiveNullable(z.int()),
})
export type CustomerAgreement = z.infer<typeof agreementSchema>

const customerCardSchema = z.object({
  price_group_id: z.nullable(z.guid()),
  groups: z.array(z.object({ id: z.guid(), name: z.string() })),
  agreements: z.array(agreementSchema),
})
export type CustomerPriceCard = z.infer<typeof customerCardSchema>

/** One agreement line as the customer card sends it: a category or an article code. */
export interface AgreementInput {
  category_id: string | null
  article_code: string | null
  kind: 'korting' | 'opslag' | 'netto'
  value_bp: number | null
  net_price_cents: number | null
  project: string | null
  valid_until: string | null
  note: string | null
}

const checkSchema = z.object({
  lines: z.array(z.object({
    article_id: z.guid(),
    code: z.string(),
    name: z.string(),
    gross_cents: sensitiveNumber(),
    price_cents: sensitiveNumber(),
    source: z.string(),
    source_label: z.string(),
    surcharge: z.boolean(),
    cost_cents: sensitiveNullable(z.int()),
    margin_bp: sensitiveNullable(z.int()),
    below_cost: z._default(z.boolean(), false),
  })),
  missing: z.array(z.string()),
})
export type PriceCheck = z.infer<typeof checkSchema>

export function fetchCustomerPriceCard(customerId: string, client: ApiClient = api): Promise<CustomerPriceCard> {
  return client.request(`/api/customers/${customerId}/price-agreements`, { schema: customerCardSchema })
}

export function saveCustomerPriceCard(customerId: string, priceGroupId: string | null, agreements: AgreementInput[], client: ApiClient = api): Promise<CustomerPriceCard> {
  return client.request(`/api/customers/${customerId}/price-agreements`, {
    method: 'PUT', body: { price_group_id: priceGroupId, agreements }, schema: customerCardSchema,
  })
}

export function checkCustomerPrices(customerId: string, codes: string[], client: ApiClient = api): Promise<PriceCheck> {
  return client.request(`/api/customers/${customerId}/price-check`, { method: 'POST', body: { codes }, schema: checkSchema })
}

/** A typed positive percentage ("12,5") in basis points, or null when it is not a number from 0,01 up to `max`. */
export function parsePercent(text: string, max: number): number | null {
  const bp = inputToBp(text)
  return typeof bp === 'number' && bp >= 1 && bp <= max ? bp : null
}

/** Article codes typed with commas, spaces or new lines, without doubles, in capitals. */
export function splitCodes(text: string): string[] {
  return [...new Set(text.split(/[\s,;]+/).map((code) => code.trim().toUpperCase()).filter((code) => code !== ''))]
}

const signUpSchema = z.object({
  id: z.string(),
  name: z.string(),
  company_name: z.nullable(z.string()),
  email: sensitiveNullable(z.string()),
  kvk_number: z.nullable(z.string()),
  vat_number: z.nullable(z.string()),
  vat_status: z.nullable(z.string()),
  requested_at: z.nullable(z.string()),
  customer_group: z.string(),
  price_group_id: z.nullable(z.string()),
})
const signUpsSchema = z.object({ data: z.array(signUpSchema), groups: z.array(z.object({ id: z.string(), name: z.string() })) })
const signUpsOnlySchema = z.object({ data: z.array(signUpSchema) })

export type SignUp = z.infer<typeof signUpSchema>
export type SignUps = z.infer<typeof signUpsSchema>

/** Klanten > Nieuwe aanmeldingen: business sign-ups waiting for a price group, and the groups to choose from. */
export function fetchSignUps(client: ApiClient = api): Promise<SignUps> {
  return client.request('/api/price-agreements/sign-ups', { schema: signUpsSchema })
}

/** "Indelen": the sign-up becomes a business customer in this group (null = no group, normal price). */
export function assignSignUp(customerId: string, priceGroupId: string | null, client: ApiClient = api): Promise<SignUp[]> {
  return client
    .request(`/api/price-agreements/sign-ups/${encodeURIComponent(customerId)}`, { method: 'POST', body: { price_group_id: priceGroupId }, schema: signUpsOnlySchema })
    .then((result) => result.data)
}
