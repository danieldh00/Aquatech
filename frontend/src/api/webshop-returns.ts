import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { sensitiveNumber, sensitiveText } from './sensitive'

/**
 * Returns and refunds of webshop orders in the app (ADR 0057, 0058): list, detail, decide, complete, and refunding an
 * online payment without a return. Amounts come from the API in cents; the app only shows them and turns a typed euro
 * amount into cents.
 */

export const RETURN_STATUSES = ['aangevraagd', 'goedgekeurd', 'afgewezen', 'ingetrokken', 'afgerond'] as const
export type ReturnStatus = (typeof RETURN_STATUSES)[number]

export const RETURNS_PER_PAGE = 50

const returnSummarySchema = z.object({
  id: z.guid(),
  number: z.string(),
  status: z.enum(RETURN_STATUSES),
  reason: z.string(),
  created_at: z.string(),
  order_id: z.guid(),
  order_number: z.string(),
  customer_name: z.string(),
})
export type ReturnSummary = z.infer<typeof returnSummarySchema>

const returnPageSchema = z.object({
  data: z.array(returnSummarySchema),
  total: z.int().check(z.nonnegative()),
})
export type ReturnPage = z.infer<typeof returnPageSchema>

const returnLineSchema = z.object({
  line_id: z.guid(),
  code: z.nullable(z.string()),
  name: z.nullable(z.string()),
  unit: z.nullable(z.string()),
  requested_qty: z.int(),
  qty: z.int(),
})
export type ReturnLine = z.infer<typeof returnLineSchema>

export const webReturnSchema = z.object({
  id: z.guid(),
  order_id: z.guid(),
  number: z.string(),
  status: z.enum(RETURN_STATUSES),
  reason: z.string(),
  note: z.nullable(z.string()),
  decision_note: z.nullable(z.string()),
  restocked: z.nullable(z.boolean()),
  decided_at: z.nullable(z.string()),
  completed_at: z.nullable(z.string()),
  created_at: z.nullable(z.string()),
  /** The employee who entered the return; null when the customer asked for it in the shop. */
  entered_by: z.optional(z.nullable(z.string())),
  lines: z.array(returnLineSchema),
})
export type WebReturn = z.infer<typeof webReturnSchema>

export const REFUND_STATUSES = ['aangevraagd', 'bezig', 'terugbetaald', 'mislukt'] as const

const refundSchema = z.object({
  id: z.guid(),
  return_id: z.nullable(z.guid()),
  amount_cents: sensitiveNumber(),
  status: z.enum(REFUND_STATUSES),
  note: z.nullable(z.string()),
  error: z.nullable(z.string()),
  created_at: z.nullable(z.string()),
  updated_at: z.nullable(z.string()),
})
export type Refund = z.infer<typeof refundSchema>

const returnDetailSchema = z.object({
  return: webReturnSchema,
  order: z.object({
    id: z.guid(),
    number: z.string(),
    name: z.string(),
    email: sensitiveText(),
    payment_method: z.enum(['online', 'rekening']),
    pay_status: z.nullable(z.enum(['open', 'betaald', 'mislukt', 'verlopen'])),
    bank_transfer: z.optional(z.boolean()),
    total_incl_cents: sensitiveNumber(),
  }),
  refundable_cents: sensitiveNumber(),
  suggested_refund_cents: sensitiveNumber(),
  refunds: z.array(refundSchema),
})
export type ReturnDetail = z.infer<typeof returnDetailSchema>

const orderRefundsSchema = z.object({
  refundable_cents: sensitiveNumber(),
  refunds: z.array(refundSchema),
  /** The whole payment went back, or is on its way; null when (part of) it is still here. */
  paid_back: z._default(z.nullable(z.enum(['terugbetaald', 'onderweg'])), null),
  /** Paid back without a return and not on a final credit note yet. */
  uncredited_cents: z._default(z.int(), 0),
})
export type OrderRefunds = z.infer<typeof orderRefundsSchema>

export interface ReturnQuery {
  status?: ReturnStatus | ''
  page?: number
  perPage?: number
}

/** The list path: the API pages with limit and offset. */
export function returnsPath(query: ReturnQuery = {}): string {
  const perPage = query.perPage ?? RETURNS_PER_PAGE
  const params = new URLSearchParams()
  if (query.status) params.set('status', query.status)
  params.set('limit', String(perPage))
  params.set('offset', String(((query.page ?? 1) - 1) * perPage))
  return `/api/webshop/returns?${params.toString()}`
}

export function fetchReturns(query: ReturnQuery = {}, client: ApiClient = api): Promise<ReturnPage> {
  return client.request(returnsPath(query), { schema: returnPageSchema })
}

/** The returns as an Excel file, one row per returned line, with the same status filter as the list. */
export function downloadReturns(status: ReturnStatus | '' = '', client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/webshop/returns/export${status === '' ? '' : `?status=${encodeURIComponent(status)}`}`)
}

export function fetchReturn(id: string, client: ApiClient = api): Promise<ReturnDetail> {
  return client.request(`/api/webshop/returns/${encodeURIComponent(id)}`, { schema: returnDetailSchema })
}

export interface ReturnDecision {
  approve: boolean
  note: string
  /** Approved pieces per line; left out approves everything that was asked. */
  lines?: { line_id: string; qty: number }[]
}

export async function decideReturn(id: string, decision: ReturnDecision, client: ApiClient = api): Promise<WebReturn> {
  const result = await client.request(`/api/webshop/returns/${encodeURIComponent(id)}/decision`, {
    method: 'POST',
    body: decision,
    schema: z.object({ return: webReturnSchema }),
  })
  return result.return
}

export async function completeReturn(id: string, completion: { restock: boolean; refund_cents: number }, client: ApiClient = api): Promise<WebReturn> {
  const result = await client.request(`/api/webshop/returns/${encodeURIComponent(id)}/complete`, {
    method: 'POST',
    body: completion,
    schema: z.object({ return: webReturnSchema }),
  })
  return result.return
}

export function fetchOrderRefunds(orderId: string, client: ApiClient = api): Promise<OrderRefunds> {
  return client.request(`/api/webshop/orders/${encodeURIComponent(orderId)}/refunds`, { schema: orderRefundsSchema })
}

/** Pays back; with `idempotencyKey` a retry after a lost answer never pays back a second time. */
export function refundOrder(orderId: string, refund: { amount_cents: number; note: string }, idempotencyKey: string, client: ApiClient = api): Promise<{ refund: Refund; refundable_cents: number }> {
  return client.request(`/api/webshop/orders/${encodeURIComponent(orderId)}/refunds`, {
    method: 'POST',
    body: refund,
    headers: { 'Idempotency-Key': idempotencyKey },
    schema: z.object({ refund: refundSchema, refundable_cents: sensitiveNumber() }),
  })
}

const enterableSchema = z.object({
  /** What was delivered and is not in a running or approved return. */
  lines: z.array(z.object({ line_id: z.guid(), code: z.string(), name: z.string(), unit: z.string(), shipped: z.int(), returnable: z.int() })),
  reasons: z.array(z.string()),
  returns: z.array(webReturnSchema),
})
export type EnterableReturn = z.infer<typeof enterableSchema>

/** The returns of an order and what staff can still enter a return for (ADR 0173). */
export function fetchEnterable(orderId: string, client: ApiClient = api): Promise<EnterableReturn> {
  return client.request(`/api/webshop/orders/${encodeURIComponent(orderId)}/returns`, { schema: enterableSchema })
}

export async function enterReturn(orderId: string, input: { lines: { line_id: string; qty: number }[]; reason: string; note: string }, client: ApiClient = api): Promise<WebReturn> {
  const result = await client.request(`/api/webshop/orders/${encodeURIComponent(orderId)}/returns`, { method: 'POST', body: input, schema: z.object({ return: webReturnSchema }) })
  return result.return
}

const returnOptionsSchema = z.object({ returns: z.object({ cooling_off_days: z.int(), receipt_days: z.int() }) })
export type ReturnOptions = z.infer<typeof returnOptionsSchema>['returns']

/** The return period of consumers (Beheer > Webshop > Retouren). */
export async function fetchReturnOptions(client: ApiClient = api): Promise<ReturnOptions> {
  return (await client.request('/api/webshop/return-settings', { schema: returnOptionsSchema })).returns
}

export async function saveReturnOptions(options: ReturnOptions, client: ApiClient = api): Promise<ReturnOptions> {
  return (await client.request('/api/webshop/return-settings', { method: 'PUT', body: options, schema: returnOptionsSchema })).returns
}

/** First data of the Retouren screen: the first page without filters. */
export const returnsPreload = preloaded(() => fetchReturns())

export const RETURN_STATUS_LABELS: Record<ReturnStatus, string> = {
  aangevraagd: 'Aangevraagd',
  goedgekeurd: 'Goedgekeurd',
  afgewezen: 'Afgewezen',
  ingetrokken: 'Ingetrokken',
  afgerond: 'Afgerond',
}

const REASON_LABELS: Record<string, string> = {
  niet_nodig: 'Niet meer nodig',
  verkeerd: 'Verkeerd artikel',
  defect: 'Defect',
  anders: 'Anders',
}

/** The customer's reason in Dutch; an unknown key shows as it is. */
export function reasonLabel(reason: string): string {
  return REASON_LABELS[reason] ?? reason
}

const REFUND_STATUS_LABELS: Record<Refund['status'], string> = {
  aangevraagd: 'Aangevraagd',
  bezig: 'In behandeling',
  terugbetaald: 'Terugbetaald',
  mislukt: 'Mislukt',
}

export function refundStatusLabel(status: Refund['status']): string {
  return REFUND_STATUS_LABELS[status]
}

export function returnStatusTone(status: ReturnStatus): 'neutral' | 'success' | 'warning' | 'danger' | 'info' {
  if (status === 'aangevraagd') return 'warning'
  if (status === 'goedgekeurd') return 'info'
  if (status === 'afgerond') return 'success'
  if (status === 'afgewezen') return 'danger'
  return 'neutral'
}
