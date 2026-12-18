import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * The aisstream.io connection for following ships of shipments (Beheer > Koppelingen > Scheepsvolging, TAK-0088). The
 * API key never comes back; the API only says whether it is set.
 */

const aisSchema = z.object({ enabled: z.boolean(), api_key_set: z.boolean(), ready: z.boolean() })
export type AisConnection = z.infer<typeof aisSchema>

export async function fetchAis(client: ApiClient = api): Promise<AisConnection> {
  return (await client.request('/api/admin/ais-stream', { schema: z.object({ ais: aisSchema }) })).ais
}

/** `apiKey` empty keeps the stored key. */
export async function saveAis(input: { enabled: boolean; apiKey: string }, client: ApiClient = api): Promise<AisConnection> {
  return (await client.request('/api/admin/ais-stream', { method: 'PUT', body: { enabled: input.enabled, api_key: input.apiKey }, schema: z.object({ ais: aisSchema }) })).ais
}

export function testAis(client: ApiClient = api): Promise<{ ok: boolean; message: string }> {
  return client.request('/api/admin/ais-stream/test', { method: 'POST', schema: z.object({ ok: z.boolean(), message: z.string() }) })
}

export const aisPreload = preloaded(() => fetchAis())
