import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Blind counting in the orderpick app (domain StockCounts, ADR 0030): the running count with its locations, the lines of
 * one location and recording a counted quantity. The answers never hold an expected quantity, a difference or a price.
 */

const locationSchema = z.object({ location: z.string(), lines: z.int(), open: z.int(), recount: z.int() })
export type CountLocation = z.infer<typeof locationSchema>

const openCountSchema = z.object({
  id: z.uuid(),
  number: z.string(),
  kind: z.string(),
  reference_date: z.string(),
  locations: z.array(locationSchema),
})
export type OpenCount = z.infer<typeof openCountSchema>

const lineSchema = z.object({
  id: z.uuid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  ean: z.string(),
  location: z.string(),
  status: z.string(),
  counted_qty: z.nullable(z.string()),
  /** Packagings the counter may count in (name and factor only); the answer to recording a count has none. */
  packagings: z.optional(z.array(z.object({ name: z.string(), factor: z.int() }))),
})
export type CountLine = z.infer<typeof lineSchema>

export async function fetchOpenCount(client: ApiClient = api): Promise<OpenCount | null> {
  const result = await client.request('/api/stock-counts/open', { schema: z.object({ data: z.nullable(openCountSchema) }) })
  return result.data
}

export async function fetchBlindLines(countId: string, location: string, client: ApiClient = api): Promise<CountLine[]> {
  const result = await client.request(`/api/stock-counts/${encodeURIComponent(countId)}/blind-lines?location=${encodeURIComponent(location)}`, { schema: z.object({ data: z.array(lineSchema) }) })
  return result.data
}

/** Records a counted quantity; `clientId` makes a repeated send harmless (the last count of a line counts). */
export function recordBlindCount(
  countId: string,
  lineId: string,
  quantity: string,
  clientId: string,
  countedAt?: string,
  client: ApiClient = api,
): Promise<CountLine> {
  return client.request(`/api/stock-counts/${encodeURIComponent(countId)}/blind-lines/${encodeURIComponent(lineId)}/count`, {
    method: 'POST',
    body: countedAt === undefined ? { quantity, client_id: clientId } : { quantity, client_id: clientId, counted_at: countedAt },
    schema: lineSchema,
  })
}
