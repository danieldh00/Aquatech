import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the bulk round that looks the specifications up on the internet for articles that have none (domain
 * Articles, right `voorraad`). The round runs on the server; the screen follows its state.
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
export type SpecRun = z.infer<typeof runSchema>

export function fetchSpecRun(client: ApiClient = api): Promise<SpecRun> {
  return client.request('/api/articles/spec-lookup-run', { schema: runSchema })
}

export function startSpecRun(limit?: number, client: ApiClient = api): Promise<SpecRun> {
  return client.request('/api/articles/spec-lookup-run', { method: 'POST', body: limit === undefined ? {} : { limit }, schema: runSchema })
}

export function stopSpecRun(client: ApiClient = api): Promise<SpecRun> {
  return client.request('/api/articles/spec-lookup-run/stop', { method: 'POST', schema: runSchema })
}
