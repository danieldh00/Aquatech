import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * The start page "Installatie" (`/api/installation`, TAK-0351): counters, the work orders of this week and the accepted
 * quotes without a work order. A block is null when the user may not see it. The API sends no amounts.
 */

const weekItemSchema = z.object({
  id: z.guid(),
  number: z.string(),
  status: z.string(),
  status_label: z.string(),
  title: z.string(),
  customer_name: z.string(),
  address: z.string(),
  assignee_name: z.nullable(z.string()),
  day: z.string(),
  start_time: z.nullable(z.string()),
})
export type InstallationWorkOrder = z.infer<typeof weekItemSchema>

const quoteSchema = z.object({
  id: z.guid(),
  number: z.string(),
  title: z.string(),
  customer_name: z.string(),
  accepted_on: z.nullable(z.string()),
})
export type InstallationQuote = z.infer<typeof quoteSchema>

const installationSchema = z.object({
  today: z.string(),
  work_orders: z.nullable(z.object({
    counts: z.object({ today: z.int(), open: z.int(), unplanned: z.int() }),
    week: z.array(weekItemSchema),
  })),
  quotes: z.nullable(z.object({ count: z.int(), items: z.array(quoteSchema) })),
})
export type Installation = z.infer<typeof installationSchema>

export function fetchInstallation(client: ApiClient = api, signal?: AbortSignal): Promise<Installation> {
  return client.request('/api/installation', { schema: installationSchema, signal })
}

/** Makes the work order of an accepted quote and gives its id. */
export async function createWorkOrderFromQuote(quoteId: string, client: ApiClient = api): Promise<string> {
  return (await client.request('/api/workorders', { method: 'POST', body: { quote_id: quoteId }, schema: z.object({ id: z.guid() }) })).id
}
