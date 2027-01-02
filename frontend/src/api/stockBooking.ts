import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { countImportDoneSchema, countImportPreviewSchema, type CountImportPreview } from './stockCountImport'
import { sensitiveNullable } from './sensitive'

/**
 * Client for "Voorraad boeken" (TAK-0322, domain Stock): the articles of a category or selection, booking a receipt,
 * write-off or count for many articles at once, and the Excel file that is both the download and the import. The check
 * and the result have the shape of the Excel count (`stockCountImport.ts`).
 */

export const BOOK_KINDS = [
  { value: 'ontvangst', label: 'Ontvangst (erbij)' },
  { value: 'afboeken', label: 'Afboeken (eraf)' },
  { value: 'telling', label: 'Telling (voorraad wordt dit aantal)' },
  { value: 'transport', label: 'Transportkosten aanvullen (voorraad blijft gelijk)' },
] as const
export type BookKind = (typeof BOOK_KINDS)[number]['value']

export const WRITE_OFF_REASONS = ['correctie', 'breuk/verlies', 'eigen gebruik', 'telverschil'] as const
export type WriteOffReason = (typeof WRITE_OFF_REASONS)[number]

export const bookLineSchema = z.object({
  article_id: z.guid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  group_code: z.string(),
  group_name: z.string(),
  on_hand: z.string(),
  cost_price_cents: sensitiveNullable(z.int()),
  transport_cost_cents: sensitiveNullable(z.int()),
  landed_cents: sensitiveNullable(z.int()),
})
export type BookLine = z.infer<typeof bookLineSchema>

const bookLinesSchema = z.object({ data: z.array(bookLineSchema) })

/** What the page lists: categories (the ones below included), one supplier and/or exactly these articles. */
export interface BookFilter {
  categories: readonly string[]
  supplier: string
  articles: readonly string[]
}

/** What goes with a booking, besides the lines. `batch` is the key of one booking attempt: the same key again books no article twice (TAK-0333). */
export interface BookOptions {
  kind: BookKind
  reason: WriteOffReason | ''
  note: string
  batch?: string
}

/**
 * The result of a booking: the count result plus the articles that were skipped because this batch already booked them, and
 * how many receipts the batch has (0 when only other fields changed).
 */
export const bookingDoneSchema = z.extend(countImportDoneSchema, {
  already_booked: z._default(z.array(z.object({ line: z.int(), code: z.string() })), []),
  receipts: z._default(z.int(), 0),
})
export type BookingDone = z.infer<typeof bookingDoneSchema>

/** A line the user filled in: the code, the amount and (receipt, count) the purchase price per unit as typed. */
export interface BookRowInput {
  code: string
  quantity: string
  cost_price: string
}

/** The filter as a body: a selection of hundreds of articles does not fit in an address. */
function filterBody(filter: BookFilter): Record<string, unknown> {
  return { categories: filter.categories, supplier: filter.supplier === '' ? null : filter.supplier, articles: filter.articles }
}

export async function fetchBookLines(filter: BookFilter, client: ApiClient = api, signal?: AbortSignal): Promise<BookLine[]> {
  return (await client.request('/api/stock/book-lines', { method: 'POST', body: filterBody(filter), schema: bookLinesSchema, signal })).data
}

/** The Excel file of exactly the listed articles; filled in it is the import. */
export function downloadBookSheet(filter: BookFilter, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/stock/book-sheet', undefined, 'POST', undefined, filterBody(filter))
}

function options(input: BookOptions, apply: boolean, skipErrors: boolean): Record<string, unknown> {
  return {
    kind: input.kind,
    ...(input.kind === 'afboeken' ? { reason: input.reason } : {}),
    note: input.note,
    ...(apply && input.batch !== undefined ? { batch: input.batch } : {}),
    ...(apply ? { apply: true } : {}),
    ...(skipErrors ? { skip_errors: true } : {}),
  }
}

function fileBody(file: File, input: BookOptions, apply: boolean, skipErrors: boolean): FormData {
  const form = new FormData()
  form.set('file', file)
  for (const [key, value] of Object.entries(options(input, apply, skipErrors))) form.set(key, value === true ? '1' : String(value))
  return form
}

/** Checks the lines of the page; writes nothing. */
export function previewBooking(rows: readonly BookRowInput[], input: BookOptions, client: ApiClient = api): Promise<CountImportPreview> {
  return client.request('/api/stock/bulk-book', { method: 'POST', body: { ...options(input, false, false), rows }, schema: countImportPreviewSchema })
}

/** Books the lines of the page. */
export function applyBooking(rows: readonly BookRowInput[], input: BookOptions, client: ApiClient = api): Promise<BookingDone> {
  return client.request('/api/stock/bulk-book', { method: 'POST', body: { ...options(input, true, false), rows }, schema: bookingDoneSchema })
}

/** Checks the filled-in Excel file; writes nothing. */
export function previewBookingFile(file: File, input: BookOptions, client: ApiClient = api): Promise<CountImportPreview> {
  return client.request('/api/stock/bulk-book', { method: 'POST', body: fileBody(file, input, false, false), schema: countImportPreviewSchema })
}

/** Books the filled-in Excel file; `skipErrors` leaves articles with errors out. */
export function applyBookingFile(file: File, input: BookOptions, skipErrors: boolean, client: ApiClient = api): Promise<BookingDone> {
  return client.request('/api/stock/bulk-book', { method: 'POST', body: fileBody(file, input, true, skipErrors), schema: bookingDoneSchema })
}

const SELECTION_KEY = 'stock-book-selection'

/** The article list hands its ticked articles to the page "Voorraad boeken" (too many for an address). */
export function rememberBookSelection(ids: readonly string[]): void {
  sessionStorage.setItem(SELECTION_KEY, JSON.stringify(ids))
}

/** The articles handed over by the article list, once. */
export function takeBookSelection(): string[] {
  const raw = sessionStorage.getItem(SELECTION_KEY)
  sessionStorage.removeItem(SELECTION_KEY)
  if (raw === null) return []
  try {
    const parsed: unknown = JSON.parse(raw)
    return Array.isArray(parsed) ? parsed.filter((id): id is string => typeof id === 'string') : []
  } catch {
    return []
  }
}
