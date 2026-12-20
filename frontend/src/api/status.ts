import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * Client for the backend's status endpoint (GET /api/status).
 * Used as a smoke test that the SPA can reach the API through the shared origin.
 */
export const apiStatusSchema = z.object({
  status: z.literal('ok'),
})

export type ApiStatus = z.infer<typeof apiStatusSchema>

export function fetchStatus(client: ApiClient = api): Promise<ApiStatus> {
  return client.request('/api/status', { schema: apiStatusSchema })
}

/** The public health answer (GET /api/health): the release the server runs, as the mobile app compares it (Melding: TAK-0307). */
export const apiHealthSchema = z.object({
  version: z.string(),
})

export function fetchRelease(client: ApiClient = api): Promise<string> {
  return client.request('/api/health', { schema: apiHealthSchema }).then((health) => health.version)
}

/** First data of the home screen: starts loading with the screen's code (ADR 0014). */
export const statusPreload = preloaded(() => fetchStatus())
