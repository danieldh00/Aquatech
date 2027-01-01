import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * The page where a supplier enters tracking links (Melding: TAK-0650), without sign-in. The token comes from `#t=` in the
 * address, so it is in no log, and travels only in the header `X-Tracking-Token`.
 */

const PATH = '/api/public/tracking'

const orderSchema = z.object({ number: z.string(), company: z.string() })
export type TrackedOrder = z.infer<typeof orderSchema>

/** A parcel to send; the number only when the link does not hold it. */
export interface TrackedParcel {
  link: string
  number: string
}

/** The token from the fragment of the address; null when it is missing or does not look like one. */
export function trackingToken(hash: string): string | null {
  const token = new URLSearchParams(hash.replace(/^#/, '')).get('t') ?? ''
  return /^[A-Za-z0-9_-]{20,64}$/.test(token) ? token : null
}

export function fetchTrackedOrder(token: string, client: ApiClient = api): Promise<TrackedOrder> {
  return client.request(PATH, { schema: orderSchema, headers: { 'X-Tracking-Token': token } })
}

export async function sendTracking(token: string, parcels: TrackedParcel[], client: ApiClient = api): Promise<void> {
  await client.request(PATH, { method: 'POST', body: { parcels }, schema: z.object({ ok: z.literal(true) }), headers: { 'X-Tracking-Token': token } })
}
