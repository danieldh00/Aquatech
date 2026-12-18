import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { ORDER_STATUSES } from './purchasing'

/**
 * Client for the status buttons, dates and logbook of a purchase order (Melding: TAK-0036), under
 * /api/purchasing/orders/{id}/timeline|milestone|dates, and the logbook of a supplier. Dates travel as days ("2026-12-18"); the server sets "today"
 * in Europe/Amsterdam when a status button is pressed without a date.
 */

export const DATE_FIELDS = ['confirmed_on', 'ready_on', 'shipped_on', 'expected_on'] as const
export type DateField = (typeof DATE_FIELDS)[number]

/** Dutch label of each date of an order, in the order of the flow. */
export const DATE_LABELS: Record<DateField, string> = {
  confirmed_on: 'Bevestigd',
  ready_on: 'Gereed',
  shipped_on: 'Verzonden',
  expected_on: 'Aankomst',
}

export const MILESTONES = ['bevestigd', 'gereed', 'verzonden'] as const
export type Milestone = (typeof MILESTONES)[number]

/** The date each status button sets. */
export const MILESTONE_FIELDS: Record<Milestone, DateField> = {
  bevestigd: 'confirmed_on',
  gereed: 'ready_on',
  verzonden: 'shipped_on',
}

const dayOrNull = z.nullable(z.string())

const changeSchema = z.object({ field: z.string(), from: dayOrNull, to: dayOrNull })
export type DateChange = z.infer<typeof changeSchema>

const eventSchema = z.object({
  id: z.guid(),
  kind: z.string(),
  topic: z.string(),
  channel: z.string(),
  body: z.string(),
  changes: z.array(changeSchema),
  occurred_at: z.string(),
  by: z.string(),
  // A photo line (kind "foto") names its photo; other lines have null.
  photo_id: z.optional(z.nullable(z.guid())),
  // Only in the supplier logbook: the order the line belongs to (null: a conversation on the supplier only).
  order_id: z.optional(z.nullable(z.guid())),
  order_number: z.optional(z.string()),
})
export type TimelineEvent = z.infer<typeof eventSchema>

export const timelineSchema = z.object({
  order_id: z.guid(),
  status: z.enum(ORDER_STATUSES),
  milestone: z.nullable(z.enum(MILESTONES)),
  dates: z.object({
    confirmed_on: dayOrNull,
    ready_on: dayOrNull,
    shipped_on: dayOrNull,
    expected_on: dayOrNull,
  }),
  events: z.array(eventSchema),
})
export type Timeline = z.infer<typeof timelineSchema>

const timelinePath = (orderId: string, part: string): string => `/api/purchasing/orders/${encodeURIComponent(orderId)}/${part}`

export function fetchTimeline(orderId: string, client: ApiClient = api): Promise<Timeline> {
  return client.request(timelinePath(orderId, 'timeline'), { schema: timelineSchema })
}

const supplierLogbookSchema = z.object({ supplier_id: z.guid(), events: z.array(eventSchema) })
export type SupplierLogbook = z.infer<typeof supplierLogbookSchema>

/** The logbook of a supplier: the lines of all its orders and the conversations on the supplier itself. */
export function fetchSupplierLogbook(supplierId: string, client: ApiClient = api): Promise<SupplierLogbook> {
  return client.request(`/api/purchasing/suppliers/${encodeURIComponent(supplierId)}/logbook`, { schema: supplierLogbookSchema })
}

/** Presses a status button; without a date the server takes today. */
export function reachMilestone(orderId: string, milestone: Milestone, date?: string, client: ApiClient = api): Promise<Timeline> {
  const body = date === undefined || date === '' ? { milestone } : { milestone, date }
  return client.request(timelinePath(orderId, 'milestone'), { method: 'POST', body, schema: timelineSchema })
}

/** Changes dates of the order; only the given fields change, null empties one. */
export function updateDates(orderId: string, dates: Partial<Record<DateField, string | null>>, note = '', client: ApiClient = api): Promise<Timeline> {
  return client.request(timelinePath(orderId, 'dates'), { method: 'PUT', body: { dates, note }, schema: timelineSchema })
}

/** Whether the order can still get status buttons and new dates: placed and not finished. */
export function isActive(status: Timeline['status']): boolean {
  return status === 'besteld' || status === 'deels_ontvangen'
}
