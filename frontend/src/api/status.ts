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

/**
 * The release the server runs (GET /api/release, signed in only), as the mobile app compares it. The public
 * /api/health is gone: that address is now the secured health API (Melding: TAK-0314).
 */
export const apiReleaseSchema = z.object({
  version: z.string(),
})

export function fetchRelease(client: ApiClient = api): Promise<string> {
  return client.request('/api/release', { schema: apiReleaseSchema }).then((release) => release.version)
}

/** First data of the home screen: starts loading with the screen's code (ADR 0014). */
export const statusPreload = preloaded(() => fetchStatus())
