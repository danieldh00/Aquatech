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
  rows: z.array(
    z.object({
      line: z.int(),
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

/** Writes the new and changed rows of the same file; `skipErrors` leaves the wrong rows out. */
export function applyArticleImport(file: File, skipErrors: boolean, client: ApiClient = api): Promise<TransferDone> {
  return client.request('/api/articles/import', { method: 'POST', body: body(file, true, skipErrors), schema: transferDoneSchema })
}

/** The example Excel file: the headings and an explanation sheet. */
export function downloadArticleTemplate(client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/articles/import/template')
}

/** All articles as an Excel file, in the columns of the import. */
export function downloadArticleExport(client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/articles/export')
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
