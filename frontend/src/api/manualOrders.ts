import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { record } from './record'
import { sensitiveNullable, sensitiveNumber } from './sensitive'

/**
 * Sales orders entered by hand (TAK-0040), under /api/webshop: the searches of Nieuwe bestelling, the price preview
 * (prices, free stock and totals come from the API, never calculated here), confirming, and the concepts.
 */

/** The channels staff enter an order for (the shop and quotes have their own flow). */
export const ENTRY_SOURCES = ['whatsapp', 'telefoon', 'email', 'balie'] as const
export type EntrySource = (typeof ENTRY_SOURCES)[number]
export const ENTRY_SOURCE_LABELS: Record<EntrySource, string> = { whatsapp: 'WhatsApp', telefoon: 'Telefoon', email: 'E-mail', balie: 'Balie' }

const addressSchema = z.object({
  name: z.string(),
  company: z.nullable(z.string()),
  street: z.string(),
  house_number: z.string(),
  postcode: z.string(),
  city: z.string(),
  country: z.string(),
})
export type EntryAddress = z.infer<typeof addressSchema>

const customerHitSchema = z.object({
  id: z.guid(),
  name: z.string(),
  contact: z.nullable(z.string()),
  email: sensitiveNullable(z.string()),
  phone: sensitiveNullable(z.string()),
  payment_days: z.nullable(z.int()),
  address: addressSchema,
  vat_number: z.nullable(z.string()),
  vat_valid: z.boolean(),
})
export type EntryCustomer = z.infer<typeof customerHitSchema>

const articleHitSchema = z.object({
  id: z.guid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  packagings: z.array(z.object({ code: z.string(), name: z.string(), factor: z.int() })),
})
export type EntryArticle = z.infer<typeof articleHitSchema>

const entryLineSchema = z.object({
  code: z.nullable(z.string()),
  article_id: z.nullable(z.string()),
  name: z.string(),
  unit: z.string(),
  qty: z.int(),
  vat_rate: z.int(),
  unit_excl_cents: sensitiveNumber(),
  unit_incl_cents: sensitiveNumber(),
  line_excl_cents: sensitiveNumber(),
  line_incl_cents: sensitiveNumber(),
  list_excl_cents: sensitiveNullable(z.int()),
  overridden: z.boolean(),
  price_source: z.nullable(z.string()),
  available: z.nullable(z.int()),
  backorder: z.int(),
  /** Phased out: no more than what is free can be ordered (Melding: TAK-0589). */
  phase_out: z.optional(z.boolean()),
})
export type EntryLine = z.infer<typeof entryLineSchema>

const entrySchema = z.object({
  business: z.boolean(),
  /** How this order will be paid: on account, or up front with the reason why (ADR 0173). */
  payment: z.optional(z.object({ method: z.enum(['online', 'rekening']), reason: z.nullable(z.enum(['not_enabled', 'overdue', 'limit'])) })),
  lines: z.array(entryLineSchema),
  totals: z.object({
    excl_cents: sensitiveNumber(),
    vat_cents: sensitiveNumber(),
    incl_cents: sensitiveNumber(),
    shipping_excl_cents: sensitiveNumber(),
    shipping_vat_cents: sensitiveNumber(),
    by_rate: z.array(z.object({ rate: z.int(), excl_cents: sensitiveNumber(), vat_cents: sensitiveNumber() })),
  }),
})
export type Entry = z.infer<typeof entrySchema>

/** What the form sends for the price preview and for confirming. A line with a code is an article, otherwise free text. */
export interface EntryInput {
  customer_id: string
  shipping_method: string
  shipping_excl_cents: number
  vat_shift: boolean
  lines: { code?: string | null; name?: string | null; qty: number; unit_excl_cents?: number | null; vat_rate?: number | null }[]
}

export interface EntryDetails {
  source: EntrySource
  customer_reference: string | null
  contact_person: string | null
  desired_on: string | null
  internal_note: string | null
  source_message: string | null
  send_confirmation: boolean
  address: { street: string; house_number: string; postcode: string; city: string; country: string } | null
  draft_id: string | null
}

const madeSchema = z.object({
  id: z.guid(),
  number: z.string(),
  shortages: z.array(z.object({ article_id: z.string(), wanted: z.int(), reserved: z.int() })),
})
export type MadeOrder = z.infer<typeof madeSchema>

const draftSummarySchema = z.object({
  id: z.guid(),
  source: z.enum(ENTRY_SOURCES),
  customer_id: z.nullable(z.string()),
  title: z.string(),
  updated_at: z.nullable(z.string()),
})
export type OrderDraftSummary = z.infer<typeof draftSummarySchema>

const draftSchema = z.extend(draftSummarySchema, { data: record(z.unknown()) })
export type OrderDraft = z.infer<typeof draftSchema>

const base = '/api/webshop'

export function searchEntryCustomers(search: string, client: ApiClient = api): Promise<EntryCustomer[]> {
  return client.request(`${base}/order-entry/customers?q=${encodeURIComponent(search)}`, { schema: z.object({ data: z.array(customerHitSchema) }) }).then((answer) => answer.data)
}

export function searchEntryArticles(search: string, client: ApiClient = api): Promise<EntryArticle[]> {
  return client.request(`${base}/order-entry/articles?q=${encodeURIComponent(search)}`, { schema: z.object({ data: z.array(articleHitSchema) }) }).then((answer) => answer.data)
}

/** The lines with the customer's price, the free stock and the totals; saves nothing. */
export function priceEntry(input: EntryInput, client: ApiClient = api): Promise<Entry> {
  return client.request(`${base}/order-entry/price`, { method: 'POST', body: input, schema: entrySchema })
}

/** Confirms the order: a normal order VO-<year>-<number>, on account or paid up front, that reserves the free stock. With the same `idempotencyKey` a retry never makes a second order. */
export function confirmEntry(input: EntryInput, details: EntryDetails, idempotencyKey: string, client: ApiClient = api): Promise<MadeOrder> {
  return client.request(`${base}/manual-orders`, { method: 'POST', body: { ...input, ...details }, schema: madeSchema, headers: { 'Idempotency-Key': idempotencyKey } })
}

const reorderSchema = z.object({
  number: z.string(),
  customer: z.nullable(customerHitSchema),
  address: addressSchema,
  shipping_method: z.string(),
  /** Articles come without a price: the customer pays today's. A free text line keeps its price. */
  lines: z.array(z.object({ code: z.optional(z.string()), name: z.string(), qty: z.int(), unit_excl_cents: z.optional(z.int()), vat_rate: z.optional(z.int()) })),
  gone: z.array(z.object({ code: z.string(), name: z.string(), qty: z.int() })),
})
export type Reorder = z.infer<typeof reorderSchema>

/** What Nieuwe bestelling fills in from an earlier order; `gone` are the articles that can no longer be ordered. */
export function fetchReorder(id: string, client: ApiClient = api): Promise<Reorder> {
  return client.request(`${base}/order-entry/from-order/${encodeURIComponent(id)}`, { schema: reorderSchema })
}

export function fetchOrderDrafts(client: ApiClient = api): Promise<OrderDraftSummary[]> {
  return client.request(`${base}/order-drafts`, { schema: z.object({ data: z.array(draftSummarySchema) }) }).then((answer) => answer.data)
}

export function fetchOrderDraft(id: string, client: ApiClient = api): Promise<OrderDraft> {
  return client.request(`${base}/order-drafts/${encodeURIComponent(id)}`, { schema: draftSchema })
}

export interface OrderDraftInput {
  source: EntrySource
  customer_id: string | null
  title: string
  data: Record<string, unknown>
}

/** Saves a concept: new, or a change of an existing one when `id` is given. */
export function saveOrderDraft(input: OrderDraftInput, id: string | null = null, client: ApiClient = api): Promise<OrderDraftSummary> {
  return client.request(id === null ? `${base}/order-drafts` : `${base}/order-drafts/${encodeURIComponent(id)}`, {
    method: id === null ? 'POST' : 'PUT',
    body: input,
    schema: draftSummarySchema,
  })
}

export function deleteOrderDraft(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`${base}/order-drafts/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

/** An empty field of the form: the server stores it as null (Melding: TAK-0529). */
const formText = z.pipe(z.nullable(z.string()), z.transform((value) => value ?? ''))

const formLineSchema = z.object({
  key: z.int(),
  code: z.nullable(z.string()),
  name: formText,
  qty: formText,
  price: formText,
  vat_rate: formText,
})
export type EntryFormLine = z.infer<typeof formLineSchema>

/** The whole form of Nieuwe bestelling, as it is kept in a concept. */
const entryFormSchema = z.object({
  customer: z.nullable(customerHitSchema),
  source: z.enum(ENTRY_SOURCES),
  customer_reference: formText,
  contact_person: formText,
  source_message: formText,
  internal_note: formText,
  desired_on: formText,
  shipping_method: formText,
  shipping_cost: formText,
  vat_shift: z.boolean(),
  send_confirmation: z.boolean(),
  street: formText,
  house_number: formText,
  postcode: formText,
  city: formText,
  country: formText,
  lines: z.array(formLineSchema),
})
export type EntryForm = z.infer<typeof entryFormSchema>

/** A concept's data as a form; null when it is not a form of this version (the screen then starts empty). */
export function parseEntryForm(data: unknown): EntryForm | null {
  const parsed = entryFormSchema.safeParse(data)
  return parsed.success ? parsed.data : null
}
