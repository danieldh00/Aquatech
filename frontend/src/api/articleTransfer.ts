import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the Excel export and import of articles (domain Articles), under /api/articles. The export is a download;
 * the import sends the same .xlsx twice: first to check it (nothing is written), then to write it.
 */

const STATUSES = ['nieuw', 'wijzigt', 'ongewijzigd', 'fout'] as const
export type TransferStatus = (typeof STATUSES)[number]

export const transferPreviewSchema = z.object({
  /** Columns in the file that are not used. */
  unknown: z.array(z.string()),
  counts: z.object({ nieuw: z.int(), wijzigt: z.int(), ongewijzigd: z.int(), fout: z.int() }),
  /** Rows that are counted but not in `rows` (a large file). */
  hidden: z.int(),
  rows: z.array(
    z.object({
      line: z.int(),
      /** The sheet the line is on; empty = the sheet of the articles. */
      sheet: z.string(),
      status: z.enum(STATUSES),
      code: z.string(),
      name: z.string(),
      problems: z.array(z.string()),
      changes: z.array(z.object({ field: z.string(), label: z.string(), from: z.string(), to: z.string() })),
    }),
  ),
})
export type TransferPreview = z.infer<typeof transferPreviewSchema>

const transferDoneSchema = z.object({
  created: z.int(),
  updated: z.int(),
  skipped: z.int(),
  unchanged: z.int(),
  failed: z.array(z.object({ line: z.int(), message: z.string() })),
  /** Rows of a large file that did not fit in this request. */
  remaining: z.optional(z.int()),
})
export type TransferDone = z.infer<typeof transferDoneSchema>

/** The Excel file goes up as it is; the server reads it (no spreadsheet library in the browser). */
function body(file: File, apply: boolean, skipErrors: boolean): FormData {
  const form = new FormData()
  form.set('file', file)
  if (apply) form.set('apply', '1')
  if (skipErrors) form.set('skip_errors', '1')
  return form
}

/** Checks an Excel file with articles; writes nothing. */
export function previewArticleImport(file: File, client: ApiClient = api): Promise<TransferPreview> {
  return client.request('/api/articles/import', { method: 'POST', body: body(file, false, false), schema: transferPreviewSchema })
}

/**
 * Writes the new and changed rows of the same file; `skipErrors` leaves the wrong rows out. The server stops after a while
 * in a large file: the same file again goes on with the rest, until nothing is left. `progress` hears what is left.
 */
export async function applyArticleImport(file: File, skipErrors: boolean, progress: (remaining: number) => void = () => undefined, client: ApiClient = api): Promise<TransferDone> {
  let created = 0
  let updated = 0
  let unchanged: number | null = null
  for (;;) {
    const part = await client.request('/api/articles/import', { method: 'POST', body: body(file, true, skipErrors), schema: transferDoneSchema })
    created += part.created
    updated += part.updated
    unchanged ??= part.unchanged
    const remaining = part.remaining ?? 0
    // A part that wrote nothing would go on forever.
    if (remaining === 0 || part.created + part.updated === 0) return { ...part, created, updated, unchanged }
    progress(remaining)
  }
}

/** The example Excel file: the headings and an explanation sheet. */
export function downloadArticleTemplate(client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/articles/import/template')
}

export interface ExportSelection {
  search: string
  brand: string
  categoryId: string
}

/** Articles as an Excel file, in the columns of the import: all of them, or the ones that fit every filled choice. */
export function downloadArticleExport(selection: ExportSelection, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  const query = new URLSearchParams()
  if (selection.search.trim() !== '') query.set('search', selection.search.trim())
  if (selection.brand !== '') query.set('brand', selection.brand)
  if (selection.categoryId !== '') query.set('category_id', selection.categoryId)
  return client.download(`/api/articles/export${query.size > 0 ? `?${query.toString()}` : ''}`)
}

const exportChoicesSchema = z.object({ brands: z.array(z.string()) })

/** The brands to choose from for the export. */
export async function fetchExportBrands(client: ApiClient = api): Promise<string[]> {
  return (await client.request('/api/articles/export/choices', { schema: exportChoicesSchema })).brands
}

/** The example file for new articles: twelve columns, an explanation and the allowed values. */
export function downloadNewArticleTemplate(client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/articles/import-new/template')
}

/** Checks a file with new articles; writes nothing. */
export function previewNewArticleImport(file: File, client: ApiClient = api): Promise<TransferPreview> {
  return client.request('/api/articles/import-new', { method: 'POST', body: body(file, false, false), schema: transferPreviewSchema })
}

/** Writes the good rows of the same file; `skipErrors` leaves the wrong rows out. */
export function applyNewArticleImport(file: File, skipErrors: boolean, client: ApiClient = api): Promise<TransferDone> {
  return client.request('/api/articles/import-new', { method: 'POST', body: body(file, true, skipErrors), schema: transferDoneSchema })
}

/** The rows with a problem as an Excel file, to correct and send again. */
export function downloadNewArticleErrors(file: File, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  const form = body(file, false, false)
  form.set('errors', '1')
  return client.download('/api/articles/import-new', undefined, 'POST', undefined, form)
}
