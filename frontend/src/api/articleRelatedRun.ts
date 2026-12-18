import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the AI round that looks up "Past bij" links on the internet for articles that have none (domain
 * Articles, right `voorraad`, module gerelateerde-artikelen). The round runs on the server; the screen follows it.
 */

const runSchema = z.object({
  state: z.enum(['idle', 'running', 'done', 'stopped']),
  total: z.int(),
  done: z.int(),
  failed: z.int(),
  added: z.int(),
  reason: z.nullable(z.string()),
  /** Articles that still wait for a lookup. */
  pending: z.int(),
})
export type RelatedRun = z.infer<typeof runSchema>

export function fetchRelatedRun(client: ApiClient = api): Promise<RelatedRun> {
  return client.request('/api/articles/related-lookup-run', { schema: runSchema })
}

export function startRelatedRun(client: ApiClient = api): Promise<RelatedRun> {
  return client.request('/api/articles/related-lookup-run', { method: 'POST', body: {}, schema: runSchema })
}

export function stopRelatedRun(client: ApiClient = api): Promise<RelatedRun> {
  return client.request('/api/articles/related-lookup-run/stop', { method: 'POST', schema: runSchema })
}
