import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { record } from './record'

/** Progress of the automatic take-over from the old app at the first start (GET /api/admin/overname). */
const stepSchema = z.object({
  key: z.string(),
  label: z.string(),
  /** `done`: the step ran. `failed`: failed at the last start, tried again at the next. `waiting`: not yet (no old data, or waiting for an earlier step). */
  state: z.enum(['done', 'failed', 'waiting']),
  at: z.nullable(z.string()),
  counts: record(z.int()),
})

const takeoverSchema = z.object({ steps: z.array(stepSchema) })

export type TakeoverStep = z.infer<typeof stepSchema>

export function fetchTakeover(client: ApiClient = api): Promise<TakeoverStep[]> {
  return client.request('/api/admin/overname', { schema: takeoverSchema }).then((answer) => answer.steps)
}

export const takeoverPreload = preloaded(() => fetchTakeover())
