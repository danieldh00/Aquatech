import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the one-time conversion of sizes to "<diameter> x <thread>" (domain Articles, right `voorraad`): the
 * preview with old and new text per article, and applying the confirmed articles.
 */

const previewSchema = z.object({
  items: z.array(z.object({
    id: z.guid(),
    code: z.string(),
    group_id: z.nullable(z.string()),
    changes: z.array(z.object({ field: z.string(), old: z.string(), new: z.string() })),
  })),
  total: z.int(),
})
export type SizePreview = z.infer<typeof previewSchema>

const outcomeSchema = z.object({
  converted: z.int(),
  skipped: z.array(z.object({ id: z.string(), code: z.string(), reason: z.string() })),
})
export type SizeOutcome = z.infer<typeof outcomeSchema>

/** The articles whose size notation changes, with old and new text. */
export function fetchSizePreview(client: ApiClient = api): Promise<SizePreview> {
  return client.request('/api/articles/size-conversion', { schema: previewSchema })
}

/** Converts the given articles (the confirmed ones). */
export function applySizeConversion(ids: string[], client: ApiClient = api): Promise<SizeOutcome> {
  return client.request('/api/articles/size-conversion', { method: 'POST', body: { ids }, schema: outcomeSchema })
}
