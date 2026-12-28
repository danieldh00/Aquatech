import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { record } from './record'
import { sensitiveNullable, sensitiveNumber } from './sensitive'

/**
 * Client for stock counts (domain StockCounts, ADR 0030), under /api/stock-counts. Managing needs the right
 * `voorraad`; counting blind (orderpick app, wave 4) uses the blind routes. Quantities are decimal text.
 */

export const countSchema = z.object({
  id: z.guid(),
  number: z.string(),
  kind: z.string(),
  status: z.string(),
  reference_date: z.string(),
  frozen_at: z.string(),
  locations: z.array(z.string()),
  threshold_cents: z.int(),
  threshold_pct: z.int(),
  note: z.string(),
  created_by: z.string(),
  closed_at: z.nullable(z.string()),
  closed_by: z.string(),
})
export type StockCount = z.infer<typeof countSchema>

const totalsSchema = z.object({
  lines: z.int(),
  counted: z.int(),
  open: z.int(),
  recount: z.int(),
  with_difference: z.int(),
  recount_needed: z.int(),
  value_before_cents: sensitiveNumber(),
  value_counted_cents: sensitiveNumber(),
  difference_cents: sensitiveNumber(),
  no_cost_lines: z.int(),
})
export type CountTotals = z.infer<typeof totalsSchema>

const countListItemSchema = z.extend(countSchema, { totals: z.nullable(record(z.number())) })
export type CountListItem = z.infer<typeof countListItemSchema>

const countPageSchema = z.object({
  data: z.array(countListItemSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type CountPage = z.infer<typeof countPageSchema>

export const countDetailSchema = z.extend(countSchema, {
  totals: totalsSchema,
  /** What closing with "Tellen als 0" writes off now: the uncounted lines with stock and the ten largest. */
  write_off: z.object({
    lines: z.int(),
    no_cost_lines: z.int(),
    value_cents: sensitiveNumber(),
    largest: z.array(z.object({ code: z.string(), name: z.string(), unit: z.string(), quantity: z.string(), value_cents: sensitiveNullable(z.int()) })),
  }),
  summary: z.unknown(),
  location_list: z.array(z.object({ location: z.string(), lines: z.int(), open: z.int() })),
})
export type CountDetail = z.infer<typeof countDetailSchema>

export const countLineSchema = z.object({
  id: z.guid(),
  article_id: z.guid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  location: z.string(),
  expected_qty: z.string(),
  unit_cost_cents: sensitiveNullable(z.int()),
  cost_source: z.string(),
  counted_qty: z.nullable(z.string()),
  counted_at: z.nullable(z.string()),
  counted_by: z.string(),
  status: z.string(),
  resolution: z.nullable(z.string()),
  expected_at_count: z.nullable(z.string()),
  moved_since: z.nullable(z.string()),
  /** The stock was set to a counted quantity after this count, so this line books nothing (Melding: TAK-0530). */
  corrected: z.optional(z.boolean()),
  /** Off the shelf for a job or an order when it was counted, and not booked yet: counts as present. */
  off_shelf_qty: z.string(),
  off_shelf: z.array(z.object({ type: z.enum(['job', 'order']), id: z.guid(), number: z.string(), quantity: z.string() })),
  difference: z.nullable(z.string()),
  difference_cents: sensitiveNumber(),
  value_before_cents: sensitiveNumber(),
  value_counted_cents: sensitiveNumber(),
  recount_needed: z.boolean(),
})
export type CountLine = z.infer<typeof countLineSchema>

const linePageSchema = z.object({
  data: z.array(countLineSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type CountLinePage = z.infer<typeof linePageSchema>

export type LineFilter = 'alle' | 'open' | 'verschillen' | 'hertellen'

export interface LineQuery {
  filter?: LineFilter
  location?: string | null
  search?: string
  page?: number
  perPage?: number
}

export const COUNT_LINES_PER_PAGE = 100

export function countLinesPath(id: string, query: LineQuery = {}): string {
  const params = new URLSearchParams()
  if (query.filter !== undefined && query.filter !== 'alle') params.set('filter', query.filter)
  if (query.location !== undefined && query.location !== null) params.set('location', query.location)
  if (query.search !== undefined && query.search.trim() !== '') params.set('q', query.search.trim())
  if (query.page !== undefined && query.page > 1) params.set('page', String(query.page))
  params.set('per_page', String(query.perPage ?? COUNT_LINES_PER_PAGE))
  return `/api/stock-counts/${encodeURIComponent(id)}/lines?${params.toString()}`
}

export interface StartCountInput {
  kind: 'jaar' | 'tussentijds'
  reference_date: string
  locations: string[]
  /** Only articles of these categories and the ones below them (an interim count). */
  categories?: string[]
  supplier?: string
  threshold_cents: number
  threshold_pct: number
  note: string | null
}

export interface CloseCountInput {
  open: 'nul' | 'ongewijzigd' | null
  accept_recounts: boolean
  password: string
}

const path = (id: string): string => `/api/stock-counts/${encodeURIComponent(id)}`

export function fetchCounts(page = 1, client: ApiClient = api): Promise<CountPage> {
  return client.request(`/api/stock-counts?per_page=25${page > 1 ? `&page=${String(page)}` : ''}`, { schema: countPageSchema })
}

export function fetchCount(id: string, client: ApiClient = api): Promise<CountDetail> {
  return client.request(path(id), { schema: countDetailSchema })
}

export function fetchCountLines(id: string, query: LineQuery = {}, client: ApiClient = api): Promise<CountLinePage> {
  return client.request(countLinesPath(id, query), { schema: linePageSchema })
}

const locationSchema = z.object({ location: z.string(), articles: z.int().check(z.nonnegative()) })
export type CountLocation = z.infer<typeof locationSchema>

/** The locations a new count can be limited to, in walking order, with their number of articles ('' = without a location). */
export async function fetchCountLocations(client: ApiClient = api): Promise<CountLocation[]> {
  return (await client.request('/api/stock-counts/locations', { schema: z.object({ data: z.array(locationSchema) }) })).data
}

export function startCount(input: StartCountInput, client: ApiClient = api): Promise<StockCount> {
  return client.request('/api/stock-counts', { method: 'POST', body: input, schema: countSchema })
}

export function recordCount(id: string, lineId: string, quantity: string, clientId: string, client: ApiClient = api): Promise<CountLine> {
  return client.request(`${path(id)}/lines/${encodeURIComponent(lineId)}/count`, { method: 'POST', body: { quantity, client_id: clientId }, schema: countLineSchema })
}

export function markRecount(id: string, body: { line_ids?: string[]; over_threshold?: boolean }, client: ApiClient = api): Promise<{ marked: number }> {
  return client.request(`${path(id)}/recount`, { method: 'POST', body, schema: z.object({ marked: z.int() }) })
}

export function closeCount(id: string, input: CloseCountInput, client: ApiClient = api): Promise<StockCount> {
  return client.request(`${path(id)}/close`, { method: 'POST', body: input, schema: z.extend(countSchema, { summary: z.unknown() }) })
}

export function cancelCount(id: string, client: ApiClient = api): Promise<StockCount> {
  return client.request(`${path(id)}/cancel`, { method: 'POST', schema: countSchema })
}

/** First data of the Telling screen: the list of counts. */
export const countsPreload = preloaded(() => fetchCounts())
