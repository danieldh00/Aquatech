import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { orderSchema, type Order } from './purchasing'

/**
 * Client for freight in the cost price (ADR 0120), under /api/stock/freight and /api/stock/{articles|categories}/{id}/freight.
 * Reading and booking need `voorraad`; the setting is saved with `beheer`. Amounts are cents, percentages text ("2,5").
 */

const unitSchema = z.object({ key: z.string(), label: z.string(), ldm: z.string() })
export type FreightUnit = z.infer<typeof unitSchema>

export const freightSettingsSchema = z.object({ default_pct: z.string(), units: z.array(unitSchema) })
export type FreightSettings = z.infer<typeof freightSettingsSchema>

export interface FreightSettingsInput {
  default_pct: string
  /** `key` is what the freight rules point at; a new unit has none and gets one from the server. */
  units: { key?: string; label: string; ldm: string }[]
}

export const FREIGHT_SOURCES: Record<string, string> = {
  geschat: 'geschat',
  handmatig: 'op de bon',
  factuur: 'vrachtfactuur',
  '': '',
}

export const freightLayerSchema = z.object({
  layer_id: z.guid(),
  article_id: z.guid(),
  code: z.string(),
  name: z.string(),
  received_at: z.string(),
  quantity: z.string(),
  unit_cost_cents: z.nullable(z.int()),
  freight_cents: z.nullable(z.int()),
  freight_source: z.string(),
  note: z.string(),
  invoices: z.string(),
})
export type FreightLayer = z.infer<typeof freightLayerSchema>

const resolvedSchema = z.object({
  mode: z.string(),
  pct: z.nullable(z.string()),
  per_quantity: z.nullable(z.string()),
  unit: z.string(),
  source: z.string(),
  warning: z.nullable(z.string()),
})
export type ResolvedFreightRule = z.infer<typeof resolvedSchema>

export const freightPlanSchema = z.object({
  amount_cents: z.int(),
  basis: z.string(),
  warnings: z.array(z.string()),
  lines: z.array(
    z.object({
      layer_id: z.guid(),
      article_id: z.guid(),
      code: z.string(),
      name: z.string(),
      quantity: z.string(),
      unit_cost_cents: z.nullable(z.int()),
      rule: resolvedSchema,
      amount_cents: z.int(),
    }),
  ),
})
export type FreightPlan = z.infer<typeof freightPlanSchema>

export const freightInvoiceSchema = z.object({
  id: z.guid(),
  invoice_number: z.string(),
  carrier: z.string(),
  invoice_date: z.string(),
  amount_cents: z.int(),
  note: z.string(),
  created_by: z.string(),
  created_at: z.string(),
  layers: z.int(),
  /** Number of files kept with the invoice (Melding: TAK-0677). */
  files: z._default(z.int(), 0),
})
export type FreightInvoice = z.infer<typeof freightInvoiceSchema>

export interface FreightInvoiceInput {
  amount_cents: number
  invoice_number: string
  carrier: string
  invoice_date: string
  note: string
  layer_ids: string[]
}

export const freightRuleSchema = z.object({
  rule: z.object({ mode: z.string(), pct: z.nullable(z.string()), per_quantity: z.nullable(z.string()), unit: z.string() }),
  resolved: resolvedSchema,
  settings: freightSettingsSchema,
})
export type FreightRule = z.infer<typeof freightRuleSchema>

export interface FreightRuleInput {
  mode: '' | 'percentage' | 'per_eenheid'
  pct: string | null
  per_quantity: string | null
  unit: string
}

export type FreightSubject = 'articles' | 'categories'

/** Where a resolved freight rule comes from, in Dutch for the screen. */
export const FREIGHT_RULE_SOURCES: Record<string, string> = {
  artikel: 'eigen regel van het artikel',
  artikelgroep: 'artikelgroep',
  categorie: 'categorie',
  hoofdcategorie: 'hoofdcategorie',
  standaard: 'standaardpercentage',
}

export function fetchFreightSettings(client: ApiClient = api): Promise<FreightSettings> {
  return client.request('/api/stock/freight/settings', { schema: freightSettingsSchema })
}

/** Saves the default percentage and the freight units (the list is replaced). */
export function updateFreightSettings(input: FreightSettingsInput, client: ApiClient = api): Promise<FreightSettings> {
  return client.request('/api/stock/freight/settings', { method: 'PUT', body: input, schema: freightSettingsSchema })
}

/** The path of the receipts list: a trimmed search and, with `all`, also receipts that already have a freight invoice. */
export function freightLayersPath(search = '', all = false): string {
  const params = new URLSearchParams()
  if (search.trim() !== '') params.set('q', search.trim())
  if (all) params.set('all', '1')
  const query = params.toString()
  return `/api/stock/freight/layers${query === '' ? '' : `?${query}`}`
}

export async function fetchFreightLayers(search = '', all = false, client: ApiClient = api): Promise<FreightLayer[]> {
  const result = await client.request(freightLayersPath(search, all), { schema: z.object({ data: z.array(freightLayerSchema) }) })
  return result.data
}

export async function fetchFreightInvoices(client: ApiClient = api): Promise<FreightInvoice[]> {
  const result = await client.request('/api/stock/freight/invoices', { schema: z.object({ data: z.array(freightInvoiceSchema) }) })
  return result.data
}

/** How an amount would be spread over the chosen receipts; nothing is stored. */
export function previewFreightInvoice(layerIds: string[], amountCents: number, client: ApiClient = api): Promise<FreightPlan> {
  return client.request('/api/stock/freight/preview', { method: 'POST', body: { layer_ids: layerIds, amount_cents: amountCents }, schema: freightPlanSchema })
}

/** Books a freight invoice on the chosen receipts; their cost price follows at once. */
export function bookFreightInvoice(input: FreightInvoiceInput, client: ApiClient = api): Promise<FreightPlan & { id: string }> {
  return client.request('/api/stock/freight/invoices', { method: 'POST', body: input, schema: z.extend(freightPlanSchema, { id: z.guid() }) })
}

/** Books a freight invoice on everything a purchase order received; gives the order and the id of the invoice. */
export async function bookOrderFreightInvoice(orderId: string, input: Omit<FreightInvoiceInput, 'layer_ids'>, client: ApiClient = api): Promise<{ order: Order; invoiceId: string }> {
  const result = await client.request(`/api/purchasing/orders/${encodeURIComponent(orderId)}/freight-invoices`, { method: 'POST', body: input, schema: z.object({ order: orderSchema, invoice: z.object({ id: z.guid() }) }) })
  return { order: result.order, invoiceId: result.invoice.id }
}

const freightReadSchema = z.object({
  amount_cents: z.nullable(z.int()),
  carrier: z.string(),
  invoice_number: z.string(),
  invoice_date: z.string(),
})
export type FreightInvoiceRead = z.infer<typeof freightReadSchema>

/** Reads the PDF of a carrier with the AI: a proposal for the freight form; nothing is booked. */
export function readOrderFreightInvoice(orderId: string, file: File, client: ApiClient = api): Promise<FreightInvoiceRead> {
  const form = new FormData()
  form.set('file', file)
  return client.request(`/api/purchasing/orders/${encodeURIComponent(orderId)}/freight-invoice/read`, { method: 'POST', body: form, schema: freightReadSchema })
}

export function fetchFreightRule(subject: FreightSubject, id: string, client: ApiClient = api): Promise<FreightRule> {
  return client.request(`/api/stock/${subject}/${encodeURIComponent(id)}/freight`, { schema: freightRuleSchema })
}

/** Saves the own rule of an article or category; mode '' removes it. */
export function updateFreightRule(subject: FreightSubject, id: string, input: FreightRuleInput, client: ApiClient = api): Promise<FreightRule> {
  return client.request(`/api/stock/${subject}/${encodeURIComponent(id)}/freight`, { method: 'PUT', body: input, schema: freightRuleSchema })
}

/** The resolved rule in one line: "3% (standaardpercentage)" or "2 per Europallet (categorie)". */
export function describeRule(resolved: ResolvedFreightRule, units: readonly FreightUnit[]): string {
  const source = FREIGHT_RULE_SOURCES[resolved.source] ?? resolved.source
  if (resolved.mode === 'per_eenheid') {
    const unit = units.find((entry) => entry.key === resolved.unit)?.label ?? resolved.unit
    return `${resolved.per_quantity ?? ''} per ${unit} (${source})`
  }
  return `${resolved.pct ?? ''}% (${source})`
}

/** First data of the Vracht screen: the setting and the booked invoices. */
export const freightPreload = preloaded(() => Promise.all([fetchFreightSettings(), fetchFreightInvoices(), fetchFreightLayers()]))
