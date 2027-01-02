import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { sensitiveNullable, sensitiveNumber } from './sensitive'

/**
 * Client for the stock count from Excel (domain Stock, `POST /api/stock/count-import`). The .xlsx goes up twice, as
 * with the articles: first to check it (nothing is written), then to book the changed articles.
 */

const STATUSES = ['wijzigt', 'ongewijzigd', 'overgeslagen', 'fout'] as const
export type CountImportStatus = (typeof STATUSES)[number]

export const countImportPreviewSchema = z.object({
  counts: z.object({ wijzigt: z.int(), ongewijzigd: z.int(), overgeslagen: z.int(), fout: z.int() }),
  // What the count changes in the stock value; `without_price` articles could not be valued (no purchase price known). "Voorraad boeken"
  // also gives the freight of all lines together (Melding: TAK-0679).
  totals: z.object({ value_difference_cents: sensitiveNumber(), without_price: z.int(), freight_cents: z.optional(z.int()) }),
  rows: z.array(
    z.object({
      line: z.int(),
      code: z.string(),
      name: z.string(),
      status: z.enum(STATUSES),
      problems: z.array(z.string()),
      warnings: z.array(z.string()),
      changes: z.array(z.object({ label: z.string(), from: z.string(), to: z.string() })),
      value_difference_cents: sensitiveNullable(z.int()),
    }),
  ),
})
export type CountImportPreview = z.infer<typeof countImportPreviewSchema>

export const countImportDoneSchema = z.object({
  updated: z.int(),
  skipped: z.int(),
  unchanged: z.int(),
  failed: z.array(z.object({ line: z.int(), code: z.string(), message: z.string() })),
})
export type CountImportDone = z.infer<typeof countImportDoneSchema>

function body(file: File, apply: boolean, skipErrors: boolean): FormData {
  const form = new FormData()
  form.set('file', file)
  if (apply) form.set('apply', '1')
  if (skipErrors) form.set('skip_errors', '1')
  return form
}

/** Checks the Excel file of a count; writes nothing. */
export function previewCountImport(file: File, client: ApiClient = api): Promise<CountImportPreview> {
  return client.request('/api/stock/count-import', { method: 'POST', body: body(file, false, false), schema: countImportPreviewSchema })
}

/** Books the changed articles of the same file; `skipErrors` leaves articles with errors out. */
export function applyCountImport(file: File, skipErrors: boolean, client: ApiClient = api): Promise<CountImportDone> {
  return client.request('/api/stock/count-import', { method: 'POST', body: body(file, true, skipErrors), schema: countImportDoneSchema })
}

/** What the count sheet is limited to; every empty value means no limit. */
export interface CountSheetFilter {
  category: string
  supplier: string
  brand: string
  onlyWithStock: boolean
}

/** The sheet to count with: the stock-kept articles that match the filter. */
export function downloadCountSheet(filter: CountSheetFilter, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  const params = new URLSearchParams()
  if (filter.category !== '') params.set('category', filter.category)
  if (filter.supplier !== '') params.set('supplier', filter.supplier)
  if (filter.brand !== '') params.set('brand', filter.brand)
  if (filter.onlyWithStock) params.set('only_with_stock', '1')
  const query = params.toString()
  return client.download(`/api/stock/count-sheet${query === '' ? '' : `?${query}`}`)
}

/** The lines of the file that have an error, as an Excel file to fix them with. */
export function downloadCountErrors(file: File, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  const form = new FormData()
  form.set('file', file)
  form.set('errors_file', '1')
  return client.download('/api/stock/count-import', undefined, 'POST', undefined, form)
}
