import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Resultaat per project (Melding: TAK-0357): the result of every finished work order from its nacalculatie, grouped by the
 * quote, sales order or plan it belongs to. Amounts in cents excl. VAT. Only for the administrator.
 */

const totalsSchema = z.object({
  revenue_cents: z.int(),
  cost_cents: z.int(),
  materials_cents: z.int(),
  labour_cents: z.int(),
  other_cents: z.int(),
  planned_cost_cents: z.int(),
  margin_cents: z.int(),
  margin_bp: z.nullable(z.int()),
  /** The booked hours of the owner in hundredths, travel time included. */
  own_hours_hundredths: z.int(),
  /** The margin without the cost of those hours, per own hour; null without own hours. A total averages the projects with own hours. */
  margin_per_own_hour_cents: z.nullable(z.int()),
})
export type ResultTotals = z.infer<typeof totalsSchema>

const rowSchema = z.extend(totalsSchema, {
  id: z.guid(),
  number: z.string(),
  title: z.string(),
  customer_name: z.nullable(z.string()),
  completed_on: z.nullable(z.string()),
  status: z.enum(['concept', 'definitief']),
  /** False when a cost price or the hourly cost is missing, so the margin is too high. */
  complete: z.boolean(),
  revenue_source: z.string(),
})
export type ResultRow = z.infer<typeof rowSchema>

/** The employee whose hours are the own hours, or null when none was chosen. */
const ownerSchema = z.nullable(z.object({ id: z.guid(), name: z.string() }))

const resultsSchema = z.object({
  groups: z.array(z.object({ key: z.string(), label: z.string(), customer_name: z.nullable(z.string()), rows: z.array(rowSchema), totals: totalsSchema })),
  totals: totalsSchema,
  count: z.int(),
  truncated: z.boolean(),
  owner: ownerSchema,
})
export type ProjectResults = z.infer<typeof resultsSchema>

export interface ResultsQuery {
  from: string
  to: string
  search: string
  status: '' | 'concept' | 'definitief'
}

function parameters(query: ResultsQuery): string {
  const params = new URLSearchParams()
  if (query.from !== '') params.set('from', query.from)
  if (query.to !== '') params.set('to', query.to)
  if (query.search.trim() !== '') params.set('q', query.search.trim())
  if (query.status !== '') params.set('status', query.status)
  return params.toString()
}

export function fetchProjectResults(query: ResultsQuery, client: ApiClient = api, signal?: AbortSignal): Promise<ProjectResults> {
  return client.request(`/api/workorders-results?${parameters(query)}`, { schema: resultsSchema, signal })
}

export function downloadProjectResults(query: ResultsQuery, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/workorders-results.xlsx?${parameters(query)}`)
}

/** Chooses whose hours count as own hours; null for nobody. */
export function saveResultOwner(userId: string | null, client: ApiClient = api): Promise<void> {
  return client.request('/api/workorders-results/owner', { method: 'PUT', body: { user_id: userId }, schema: z.object({ owner: ownerSchema }) }).then(() => undefined)
}
