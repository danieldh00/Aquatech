import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for converting existing articles to speaking codes (domain Articles, right `voorraad`): proposals read from
 * the names, and applying the confirmed lines. The old code stays searchable as an old number.
 */

const itemSchema = z.object({
  id: z.uuid(),
  code: z.string(),
  name: z.string(),
  is_group: z.boolean(),
  is_sub_item: z.boolean(),
  sub_group_id: z.string(),
  diameter: z.string(),
  thread: z.string(),
  new_code: z.string(),
  status: z.string(),
  note: z.string(),
})
export type ConversionItem = z.infer<typeof itemSchema>

const proposalsSchema = z.object({
  items: z.array(itemSchema),
  converted: z.int(),
  open: z.int(),
  /** Code to continue after for the next series of proposals; null when this series was the last. */
  next_after: z.nullable(z.string()),
  kinds: z.array(z.object({ id: z.string(), label: z.string() })),
})
export type ConversionProposals = z.infer<typeof proposalsSchema>

const outcomeSchema = z.object({
  converted: z.int(),
  results: z.array(
    z.object({
      id: z.string(),
      ok: z.boolean(),
      code: z.optional(z.string()),
      old_code: z.optional(z.string()),
      error: z.optional(z.string()),
      status: z.optional(z.string()),
      warning: z.optional(z.string()),
    }),
  ),
})
export type ConversionOutcome = z.infer<typeof outcomeSchema>

export interface ConversionLine {
  id: string
  sub_group_id: string
  diameter: string
  thread: string
}

/** One series of proposals; `after` is the `next_after` of the previous series (empty = from the start). */
export function fetchConversion(after = '', client: ApiClient = api): Promise<ConversionProposals> {
  const query = after === '' ? '' : `?after=${encodeURIComponent(after)}`
  return client.request(`/api/articles/code-conversion${query}`, { schema: proposalsSchema })
}

export function applyConversion(rows: ConversionLine[], client: ApiClient = api): Promise<ConversionOutcome> {
  return client.request('/api/articles/code-conversion', { method: 'POST', body: { rows }, schema: outcomeSchema })
}
