import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { record } from './record'

/**
 * Visma eAccounting (ADR 0051), Beheer > Visma: the own app registration, connecting with OAuth, the article per
 * revenue category, automatic sending, the controls and the log. The client secret never comes back from the API.
 */

const partsSchema = z.object({ invoices: z.boolean(), credits: z.boolean(), customers: z.boolean() })
export type VismaParts = z.infer<typeof partsSchema>

const choicesSchema = z.object({
  articles: record(z.string()),
  terms_of_payment_id: z.string(),
  auto_sync: z.boolean(),
  since: z.string(),
  company_name: z.string(),
  environment: z.string(),
  connected_at: z.string(),
  connected_by: z.string(),
  paused: z.boolean(),
  parts: partsSchema,
  scopes: z.string(),
})

const vismaSchema = z.object({
  configured: z.boolean(),
  environment: z.string(),
  connected: z.boolean(),
  settings: choicesSchema,
  pending: z.int(),
  held: z.int(),
  failed: z.int(),
  categories: z.array(z.object({ key: z.string(), name: z.string(), rate: z.int(), group: z.string() })),
  parts: z.array(z.object({ key: z.enum(['invoices', 'credits', 'customers']), label: z.string() })),
  app: z.object({
    client_id: z.string(),
    environment: z.enum(['sandbox', 'production']),
    redirect_uri: z.string(),
    secret_set: z.boolean(),
    default_redirect: z.string(),
  }),
  overview: z.object({
    scopes: z.array(z.object({ key: z.string(), title: z.string(), text: z.string() })),
    parts: z.array(z.object({ key: z.string(), title: z.string(), direction: z.string(), text: z.string() })),
    not_done: z.string(),
  }),
})
export type Visma = z.infer<typeof vismaSchema>

const optionsSchema = z.object({
  articles: z.array(z.object({ id: z.string(), number: z.string(), name: z.string() })),
  terms: z.array(z.object({ id: z.string(), name: z.string(), days: z.int() })),
})
export type VismaOptions = z.infer<typeof optionsSchema>

const logSchema = z.object({
  items: z.array(z.object({
    id: z.string(),
    at: z.string(),
    last_at: z.string(),
    kind: z.string(),
    direction: z.string(),
    ok: z.boolean(),
    source: z.string(),
    actor: z.string(),
    reference: z.string(),
    message: z.string(),
    count: z.int(),
  })),
  next: z.nullable(z.string()),
})
export type VismaLog = z.infer<typeof logSchema>
export type VismaLogLine = VismaLog['items'][number]

const syncSchema = z.object({
  sent: z.int(),
  failed: z.int(),
  errors: z.array(z.string()),
  status: vismaSchema,
})
export type VismaSyncResult = z.infer<typeof syncSchema>

const invoiceStateSchema = z.object({
  sent: z.boolean(),
  visma_number: z.nullable(z.string()),
  synced_at: z.nullable(z.string()),
  error: z.nullable(z.string()),
})
export type VismaInvoiceState = z.infer<typeof invoiceStateSchema>

export function fetchVisma(client: ApiClient = api): Promise<Visma> {
  return client.request('/api/visma', { schema: vismaSchema })
}

export function fetchVismaOptions(client: ApiClient = api): Promise<VismaOptions> {
  return client.request('/api/visma/options', { schema: optionsSchema })
}

export function fetchVismaLog(before: string | null, onlyErrors: boolean, client: ApiClient = api): Promise<VismaLog> {
  const params = new URLSearchParams()
  if (before !== null) params.set('before', before)
  if (onlyErrors) params.set('errors', '1')
  const query = params.toString()
  return client.request(`/api/visma/log${query === '' ? '' : `?${query}`}`, { schema: logSchema })
}

export function saveVismaSettings(input: { articles: Record<string, string>; terms_of_payment_id: string | null; auto_sync: boolean; since: string | null }, client: ApiClient = api): Promise<Visma> {
  return client.request('/api/visma/settings', { method: 'PUT', body: input, schema: vismaSchema })
}

export function saveVismaControls(input: { paused?: boolean; parts?: Partial<VismaParts> }, client: ApiClient = api): Promise<Visma> {
  return client.request('/api/visma/controls', { method: 'PUT', body: input, schema: vismaSchema })
}

export function saveVismaApp(input: { client_id: string; environment: string; redirect_uri: string | null; client_secret: string | null; clear_secret: boolean }, client: ApiClient = api): Promise<Visma> {
  return client.request('/api/visma/app', { method: 'PUT', body: input, schema: vismaSchema })
}

export function startVismaConnect(client: ApiClient = api): Promise<{ url: string }> {
  return client.request('/api/visma/connect', { method: 'POST', schema: z.object({ url: z.string() }) })
}

export function finishVismaConnect(input: { state: string; code: string | null; error: string | null }, client: ApiClient = api): Promise<Visma> {
  return client.request('/api/visma/callback', { method: 'POST', body: input, schema: vismaSchema })
}

export function disconnectVisma(client: ApiClient = api): Promise<Visma & { revoked: boolean }> {
  return client.request('/api/visma/disconnect', { method: 'POST', schema: z.extend(vismaSchema, { revoked: z.boolean() }) })
}

export function syncVisma(client: ApiClient = api): Promise<VismaSyncResult> {
  return client.request('/api/visma/sync', { method: 'POST', schema: syncSchema })
}

export function fetchVismaInvoice(id: string, client: ApiClient = api): Promise<VismaInvoiceState> {
  return client.request(`/api/visma/invoices/${encodeURIComponent(id)}`, { schema: invoiceStateSchema })
}

export function pushVismaInvoice(id: string, client: ApiClient = api): Promise<VismaInvoiceState> {
  return client.request(`/api/visma/invoices/${encodeURIComponent(id)}`, { method: 'POST', schema: invoiceStateSchema })
}

export const vismaPreload = preloaded(() => fetchVisma())

/** Dutch time of a log line or connection moment. */
export function moment(value: string): string {
  if (value === '') return ''
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })
}
