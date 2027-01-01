import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/** The connections of the website with Google Search Console and Microsoft Clarity (Melding: TAK-0635). A key is never sent back. */
const BASE = '/api/website/connections'

const schema = z.object({
  google: z.object({
    /** The account of the website at Google, '' without a key. */
    email: z.string(),
    /** The property it reads, '' until that works. */
    site: z.string(),
    /** Page at Google that switches on what the last step needs. */
    enable_url: z.string(),
  }),
  clarity: z.object({
    connected: z.boolean(),
    /** Whether Clarity measures the website at all. */
    measures: z.boolean(),
    /** Visits of the last three days, only just after connecting. */
    sessions: z.nullable(z.int()),
  }),
})
export type Connections = z.infer<typeof schema>

export function fetchConnections(client: ApiClient = api): Promise<Connections> {
  return client.request(BASE, { schema })
}

/** `key` is the content of the key file. */
export function saveGoogleKey(key: string, client: ApiClient = api): Promise<Connections> {
  return client.request(`${BASE}/google`, { method: 'PUT', body: { key }, schema })
}

export function connectGoogle(client: ApiClient = api): Promise<Connections> {
  return client.request(`${BASE}/google`, { method: 'POST', schema })
}

export function saveClarityToken(token: string, client: ApiClient = api): Promise<Connections> {
  return client.request(`${BASE}/clarity`, { method: 'PUT', body: { token }, schema })
}

export function disconnect(what: 'google' | 'clarity', client: ApiClient = api): Promise<Connections> {
  return client.request(`${BASE}/${what}`, { method: 'DELETE', schema })
}
