import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { sensitiveNullable, sensitiveNumber } from './sensitive'

/**
 * Client for stock (domain Stock, ADR 0030), under /api/stock: stock per article with location and minimum, the
 * KPI's, movements booked by hand, the movement log and the reservations. Every route needs the right `voorraad`.
 * Quantities are decimal text ("12.5"), amounts whole cents.
 */

const quantitySchema = z.string()

export const stockLineSchema = z.object({
  article_id: z.guid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  archived: z.boolean(),
  stock_managed: z.boolean(),
  location: z.string(),
  on_hand: quantitySchema,
  reserved: quantitySchema,
  available: quantitySchema,
  min_qty: quantitySchema,
  reorder_qty: z.nullable(quantitySchema),
  below_minimum: z.boolean(),
  shortage: z.boolean(),
  value_cents: sensitiveNumber(),
  value_complete: z.boolean(),
})
export type StockLine = z.infer<typeof stockLineSchema>

const kpisSchema = z.object({
  in_stock: z.int().check(z.nonnegative()),
  /** Active stock-managed articles (the "artikelen op voorraad" tile of the old app). */
  tracked: z.optional(z.int().check(z.nonnegative())),
  /** Work orders that reserve stock. */
  reserving_orders: z.optional(z.int().check(z.nonnegative())),
  below_minimum: z.int().check(z.nonnegative()),
  shortage: z.int().check(z.nonnegative()),
  value_cents: sensitiveNumber(),
  unknown_quantity: quantitySchema,
  unknown_articles: z.int().check(z.nonnegative()),
})
export type StockKpis = z.infer<typeof kpisSchema>

const stockPageSchema = z.object({
  data: z.array(stockLineSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
  kpis: kpisSchema,
})
export type StockPage = z.infer<typeof stockPageSchema>

/** An article with its stock at the end of a chosen day (Melding: TAK-0543). */
const stockThenSchema = z.object({
  article_id: z.guid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  archived: z.boolean(),
  on_hand: quantitySchema,
  value_cents: sensitiveNumber(),
  value_complete: z.boolean(),
})
export type StockThen = z.infer<typeof stockThenSchema>

const stockThenPageSchema = z.object({
  date: z.string(),
  data: z.array(stockThenSchema),
  total: z.int().check(z.nonnegative()),
  kpis: z.object({ value_cents: sensitiveNumber(), unknown_quantity: quantitySchema, unknown_articles: z.int().check(z.nonnegative()) }),
})
export type StockThenPage = z.infer<typeof stockThenPageSchema>

/** What a movement comes from, to link to (Melding: TAK-0543). An invoice has no number here. */
const documentSchema = z.object({
  type: z.enum(['purchase_order', 'order', 'work_order', 'stock_count', 'return', 'invoice']),
  id: z.guid(),
  number: z.nullable(z.string()),
})
export type MovementDocument = z.infer<typeof documentSchema>

export const movementSchema = z.object({
  id: z.guid(),
  article_id: z.guid(),
  code: z.nullable(z.string()),
  name: z.nullable(z.string()),
  unit: z.nullable(z.string()),
  kind: z.string(),
  quantity: quantitySchema,
  balance: quantitySchema,
  source: z.string(),
  document: z.optional(z.nullable(documentSchema)),
  note: z.nullable(z.string()),
  user_name: z.nullable(z.string()),
  created_at: z.string(),
  /** Number of files of a receipt, only for whoever sees purchase prices (Melding: TAK-0677). */
  files: z.optional(z.int()),
})
export type Movement = z.infer<typeof movementSchema>

const movementPageSchema = z.object({
  /** The article the list is filtered on. */
  article: z.optional(z.nullable(z.object({ id: z.guid(), code: z.string(), name: z.string() }))),
  data: z.array(movementSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type MovementPage = z.infer<typeof movementPageSchema>

export const reservationSchema = z.object({
  id: z.string(),
  article_id: z.guid(),
  code: z.nullable(z.string()),
  name: z.nullable(z.string()),
  unit: z.nullable(z.string()),
  owner: z.string(),
  owner_id: z.nullable(z.guid()),
  /** Number of the work order or order, and its customer (null without the right to read it). */
  owner_number: z.optional(z.nullable(z.string())),
  customer: z.optional(z.nullable(z.string())),
  quantity: quantitySchema,
  /** Code of the composed product this part is held for (Melding: TAK-0373). */
  part_of: z.optional(z.nullable(z.string())),
  updated_at: z.nullable(z.string()),
})
export type Reservation = z.infer<typeof reservationSchema>

const reservationPageSchema = z.object({
  data: z.array(reservationSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type ReservationPage = z.infer<typeof reservationPageSchema>

const layerSchema = z.object({
  id: z.guid(),
  received_at: z.string(),
  quantity: quantitySchema,
  remaining: quantitySchema,
  unit_cost_cents: sensitiveNullable(z.int()),
  source: z.string(),
})

export const stockArticleSchema = z.extend(stockLineSchema, {
  layers: z.array(layerSchema),
  movements: z.array(movementSchema),
  reservations: z.array(reservationSchema),
  /** Off the shelf for a job or an order but not booked off yet (Melding: TAK-0548). */
  off_shelf: z.optional(z.array(z.object({ type: z.enum(['job', 'order']), id: z.guid(), number: z.string(), quantity: z.string() }))),
  /** Only for a composed product: pieces that can still be made from the free parts, the part that runs out first, and the total. */
  assembly: z.optional(z.nullable(z.object({ makeable: z.int(), total: z.int(), limited_by: z.nullable(z.string()) }))),
})
export type StockArticle = z.infer<typeof stockArticleSchema>

const settingsSchema = z.object({
  article_id: z.guid(),
  min_qty: quantitySchema,
  reorder_qty: z.nullable(quantitySchema),
  location: z.string(),
})

/** The "Toon" choice of the stock list. */
export type StockShow = 'actief' | 'met-voorraad' | 'onder-minimum' | 'zonder-leverancier' | 'tekort' | 'alle'

/** The kinds of movement, with the Dutch label the screens show. */
export const MOVEMENT_KINDS = [
  { value: 'ontvangst', label: 'Ontvangst' },
  { value: 'afboeking', label: 'Afboeking' },
  { value: 'retour', label: 'Retour' },
  { value: 'correctie', label: 'Correctie' },
  { value: 'telling', label: 'Telling' },
  { value: 'samenstellen', label: 'Samenstellen' },
] as const

/** Movements a user may book by hand. */
export type ManualKind = 'ontvangst' | 'correctie' | 'telling'

/** Making pieces of a composed product from its parts, or taking them apart again (Melding: TAK-0373). */
export type AssemblyAction = 'samenstellen' | 'uit_elkaar'

export const STOCK_PER_PAGE = 50

export interface StockQuery {
  search?: string
  /** A category with the ones below it; sub-articles without a category count in that of their main article. */
  category?: string
  show?: StockShow
  page?: number
  perPage?: number
  /** The stock at the end of this day (YYYY-MM-DD) instead of now; `show` then does not count. */
  date?: string
}

export function stockPath(query: StockQuery = {}): string {
  const params = new URLSearchParams()
  if (query.search !== undefined && query.search.trim() !== '') params.set('q', query.search.trim())
  if (query.category !== undefined && query.category !== '') params.set('category', query.category)
  if (query.show !== undefined && query.show !== 'actief') params.set('show', query.show)
  if (query.date !== undefined && query.date !== '') params.set('date', query.date)
  if (query.page !== undefined && query.page > 1) params.set('page', String(query.page))
  params.set('per_page', String(query.perPage ?? STOCK_PER_PAGE))
  return `/api/stock?${params.toString()}`
}

/** The stock list as an Excel file with the filters of the screen (all matching rows, not one page). */
export function downloadStock(query: StockQuery = {}, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  const params = new URLSearchParams()
  if (query.search !== undefined && query.search.trim() !== '') params.set('q', query.search.trim())
  if (query.category !== undefined && query.category !== '') params.set('category', query.category)
  if (query.show !== undefined && query.show !== 'actief') params.set('show', query.show)
  if (query.date !== undefined && query.date !== '') params.set('date', query.date)
  const text = params.toString()
  return client.download(text === '' ? '/api/stock/export' : `/api/stock/export?${text}`)
}

export interface MovementQuery {
  article?: string
  kind?: string
  from?: string
  to?: string
  page?: number
  perPage?: number
}

function movementsQuery(query: MovementQuery, withPage: boolean): URLSearchParams {
  const params = new URLSearchParams()
  if (query.article !== undefined && query.article !== '') params.set('article', query.article)
  if (query.kind !== undefined && query.kind !== '') params.set('kind', query.kind)
  if (query.from !== undefined && query.from !== '') params.set('from', query.from)
  if (query.to !== undefined && query.to !== '') params.set('to', query.to)
  if (withPage) {
    if (query.page !== undefined && query.page > 1) params.set('page', String(query.page))
    params.set('per_page', String(query.perPage ?? STOCK_PER_PAGE))
  }
  return params
}

export function movementsPath(query: MovementQuery = {}): string {
  return `/api/stock/movements?${movementsQuery(query, true).toString()}`
}

/** The address of the Excel export: the same filters, no paging. */
export function movementsExportPath(query: MovementQuery = {}): string {
  const params = movementsQuery(query, false).toString()
  return params === '' ? '/api/stock/movements/export' : `/api/stock/movements/export?${params}`
}

/** The movement log as an Excel file with the same filters as the list (all matching rows, not one page). */
export function downloadMovements(query: MovementQuery = {}, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(movementsExportPath(query))
}

export function reservationsPath(page = 1, search = '', perPage = STOCK_PER_PAGE): string {
  const params = new URLSearchParams()
  if (search.trim() !== '') params.set('q', search.trim())
  if (page > 1) params.set('page', String(page))
  params.set('per_page', String(perPage))
  return `/api/stock/reservations?${params.toString()}`
}

export interface MovementInput {
  kind: ManualKind
  quantity: string
  note: string | null
  unit_cost_cents: number | null
  /** Key of the filled-in form: the same key again books nothing (Melding: TAK-0389). */
  client_id?: string
}

export interface StockSettingsInput {
  min_qty: string
  reorder_qty: string | null
  location: string | null
}

export function fetchStock(query: StockQuery = {}, client: ApiClient = api): Promise<StockPage> {
  return client.request(stockPath(query), { schema: stockPageSchema })
}

export function fetchStockOnDate(query: StockQuery & { date: string }, client: ApiClient = api): Promise<StockThenPage> {
  return client.request(stockPath(query), { schema: stockThenPageSchema })
}

export function fetchStockArticle(id: string, client: ApiClient = api): Promise<StockArticle> {
  return client.request(`/api/stock/articles/${encodeURIComponent(id)}`, { schema: stockArticleSchema })
}

export function bookMovement(id: string, input: MovementInput, client: ApiClient = api): Promise<Movement> {
  return client.request(`/api/stock/articles/${encodeURIComponent(id)}/movements`, { method: 'POST', body: input, schema: movementSchema })
}

export function bookAssembly(id: string, input: { action: AssemblyAction; quantity: number; note: string | null; client_id?: string }, client: ApiClient = api): Promise<void> {
  return client.request(`/api/stock/articles/${encodeURIComponent(id)}/assemblies`, { method: 'POST', body: input })
}

export function updateStockSettings(id: string, input: StockSettingsInput, client: ApiClient = api): Promise<z.infer<typeof settingsSchema>> {
  return client.request(`/api/stock/articles/${encodeURIComponent(id)}/settings`, { method: 'PUT', body: input, schema: settingsSchema })
}

/** Fills in the purchase price (cents) of a layer whose price was unknown, or of the opening stock. */
export function setLayerCost(articleId: string, layerId: string, unitCostCents: number, client: ApiClient = api): Promise<{ layer_id: string; unit_cost_cents: number }> {
  return client.request(`/api/stock/articles/${encodeURIComponent(articleId)}/layers/${encodeURIComponent(layerId)}`, {
    method: 'PUT',
    body: { unit_cost_cents: unitCostCents },
    schema: z.object({ layer_id: z.guid(), unit_cost_cents: sensitiveNumber() }),
  })
}

export function fetchMovements(query: MovementQuery = {}, client: ApiClient = api): Promise<MovementPage> {
  return client.request(movementsPath(query), { schema: movementPageSchema })
}

export function fetchReservations(page = 1, search = '', client: ApiClient = api): Promise<ReservationPage> {
  return client.request(reservationsPath(page, search), { schema: reservationPageSchema })
}

/** First data of the Voorraad screen: the first page with the KPI's. */
export const stockPreload = preloaded(() => fetchStock())

/** First data of the Mutaties screen. */
export const movementsPreload = preloaded(() => fetchMovements())

/** First data of the Gereserveerd screen. */
export const reservationsPreload = preloaded(() => fetchReservations())
