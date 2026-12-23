import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import type { QuoteKind } from './quote-installation'

/** The general terms (PDF) per kind of quote (ADR 0175): the current version, and any version by its id. */

const fileSchema = z.object({ id: z.guid(), version: z.int(), name: z.string(), uploaded_at: z.nullable(z.string()) })
export type QuoteTermsFile = z.infer<typeof fileSchema>

const listSchema = z.object({ data: z.object({ handel: z.nullable(fileSchema), installatie: z.nullable(fileSchema) }) })
export type QuoteTermsFiles = z.infer<typeof listSchema>['data']

/** The largest PDF the server takes: with the quote it must fit in one mail. */
export const TERMS_MAX_BYTES = 2000 * 1024

export async function fetchQuoteTermsFiles(client: ApiClient = api): Promise<QuoteTermsFiles> {
  return (await client.request('/api/quotes/terms-files', { schema: listSchema })).data
}

/** Stores a new version; the old one stays for the quotes that were accepted with it. */
export async function uploadQuoteTermsFile(kind: QuoteKind, file: File, client: ApiClient = api): Promise<QuoteTermsFiles> {
  const body = new FormData()
  body.append('file', file)
  return (await client.request(`/api/quotes/terms-files/${kind}`, { method: 'POST', body, schema: listSchema })).data
}

export function downloadQuoteTermsFile(id: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/quotes/terms-files/${encodeURIComponent(id)}`)
}
