import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * The openrouteservice connection for distance and travel time on a quote (Beheer > Koppelingen > Reistijd en afstand,
 * Melding: TAK-0364). The API key never comes back; the API only says whether it is set.
 */

const routeSchema = z.object({ enabled: z.boolean(), api_key_set: z.boolean(), ready: z.boolean() })
export type RouteConnection = z.infer<typeof routeSchema>
const answerSchema = z.object({ route: routeSchema })
const base = '/api/admin/route-service'

export async function fetchRouteService(client: ApiClient = api): Promise<RouteConnection> {
  return (await client.request(base, { schema: answerSchema })).route
}

/** `apiKey` empty keeps the stored key. */
export async function saveRouteService(input: { enabled: boolean; apiKey: string }, client: ApiClient = api): Promise<RouteConnection> {
  return (await client.request(base, { method: 'PUT', body: { enabled: input.enabled, api_key: input.apiKey }, schema: answerSchema })).route
}

export function testRouteService(client: ApiClient = api): Promise<{ ok: boolean; message: string }> {
  return client.request(`${base}/test`, { method: 'POST', schema: z.object({ ok: z.boolean(), message: z.string() }) })
}

export const routeServicePreload = preloaded(() => fetchRouteService())
