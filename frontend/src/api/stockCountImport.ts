import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the stock count from Excel (domain Stock, `POST /api/stock/count-import`). The .xlsx goes up twice, as
 * with the articles: first to check it (nothing is written), then to book the changed articles.
 */

const STATUSES = ['wijzigt', 'ongewijzigd', 'overgeslagen', 'fout'] as const
export type CountImportStatus = (typeof STATUSES)[number]

export const countImportPreviewSchema = z.object({
  counts: z.object({ wijzigt: z.int(), ongewijzigd: z.int(), overgeslagen: z.int(), fout: z.int() }),
  rows: z.array(
    z.object({
      line: z.int(),
      code: z.string(),
      name: z.string(),
      status: z.enum(STATUSES),
      problems: z.array(z.string()),
      warnings: z.array(z.string()),
      changes: z.array(z.object({ label: z.string(), from: z.string(), to: z.string() })),
    }),
  ),
})
export type CountImportPreview = z.infer<typeof countImportPreviewSchema>

const countImportDoneSchema = z.object({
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

/** The sheet to count with: the stock-kept articles of one category (and below), or of everything. */
export function downloadCountSheet(categoryId: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  const query = categoryId === '' ? '' : `?category=${encodeURIComponent(categoryId)}`
  return client.download(`/api/stock/count-sheet${query}`)
}
