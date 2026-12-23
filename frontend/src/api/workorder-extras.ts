import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { sensitiveNumber } from './sensitive'

/**
 * Meerwerk on a work order (ADR 0170): extra articles and hours an installer adds and sends to the office, and what the
 * administrator decides. Every call answers with the whole block. Article prices follow the right on article prices;
 * hourly rates and amounts of hours only come for the administrator.
 */

const extraSchema = z.object({
  id: z.guid(),
  kind: z.enum(['artikel', 'uren']),
  status: z.enum(['concept', 'verstuurd', 'goedgekeurd', 'niet_doorberekend']),
  status_label: z.string(),
  article_id: z.nullable(z.guid()),
  code: z.string(),
  description: z.string(),
  unit: z.string(),
  quantity_hundredths: z.int(),
  created_by_name: z.string(),
  created_at: z.nullable(z.string()),
  submitted_at: z.nullable(z.string()),
  invoiced: z.boolean(),
  /** Approved after the job or the invoice, and on no invoice yet; only for who decides. */
  to_bill: z.boolean(),
  editable: z.boolean(),
  article_price_cents: sensitiveNumber(),
  article_amount_cents: sensitiveNumber(),
  unit_price_cents: sensitiveNumber(),
  amount_cents: sensitiveNumber(),
})
export type WorkOrderExtra = z.infer<typeof extraSchema>

const extrasSchema = z.object({
  data: z.array(extraSchema),
  article_amount_cents: sensitiveNumber(),
  can_edit: z.boolean(),
  can_decide: z.boolean(),
  totals: z.optional(z.object({ articles_cents: z.int(), hours_cents: z.int(), total_cents: z.int(), approved_cents: z.int() })),
})
export type WorkOrderExtras = z.infer<typeof extrasSchema>

const articlesSchema = z.object({
  data: z.array(z.object({ id: z.guid(), code: z.string(), name: z.string(), unit: z.string(), article_price_cents: sensitiveNumber(), free: z.string() })),
})
export type ExtraArticle = z.infer<typeof articlesSchema>['data'][number]

export interface ExtraInput {
  kind: WorkOrderExtra['kind']
  article_id?: string
  description?: string
  quantity_hundredths: number
  /** Makes a retry after a lost answer give the first line back. */
  client_id?: string
}

/** `opslaan` only keeps the quantity and price of the administrator. */
export type ExtraDecision = 'opslaan' | 'goedkeuren' | 'terug' | 'niet_doorberekenen'

export interface DecisionLine {
  id: string
  quantity_hundredths?: number
  unit_price_cents?: number
}

const base = (workOrderId: string): string => `/api/workorders/${encodeURIComponent(workOrderId)}/extras`

export function fetchExtras(workOrderId: string, client: ApiClient = api): Promise<WorkOrderExtras> {
  return client.request(base(workOrderId), { schema: extrasSchema })
}

/** Articles with the price of the customer of the work order and the free stock. */
export function searchExtraArticles(workOrderId: string, search: string, client: ApiClient = api): Promise<ExtraArticle[]> {
  return client.request(`${base(workOrderId)}/articles?${new URLSearchParams({ q: search }).toString()}`, { schema: articlesSchema }).then((result) => result.data)
}

export function addExtra(workOrderId: string, input: ExtraInput, client: ApiClient = api): Promise<WorkOrderExtras> {
  return client.request(base(workOrderId), { method: 'POST', body: input, schema: extrasSchema })
}

export function updateExtra(workOrderId: string, extraId: string, input: Pick<ExtraInput, 'quantity_hundredths' | 'description'>, client: ApiClient = api): Promise<WorkOrderExtras> {
  return client.request(`${base(workOrderId)}/${encodeURIComponent(extraId)}`, { method: 'PUT', body: input, schema: extrasSchema })
}

export function removeExtra(workOrderId: string, extraId: string, client: ApiClient = api): Promise<WorkOrderExtras> {
  return client.request(`${base(workOrderId)}/${encodeURIComponent(extraId)}`, { method: 'DELETE', schema: extrasSchema })
}

/** Naar kantoor sturen: every line that was not sent yet. */
export function submitExtras(workOrderId: string, client: ApiClient = api): Promise<WorkOrderExtras> {
  return client.request(`${base(workOrderId)}/submit`, { method: 'POST', schema: extrasSchema })
}

export function decideExtras(workOrderId: string, decision: ExtraDecision, lines: DecisionLine[], client: ApiClient = api): Promise<WorkOrderExtras> {
  return client.request(`${base(workOrderId)}/decide`, { method: 'POST', body: { decision, lines }, schema: extrasSchema })
}
