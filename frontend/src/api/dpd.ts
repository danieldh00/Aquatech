import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * The DPD connection for shipping labels (Beheer > Koppelingen, ADR 0056). The password never comes back; the API
 * only says whether it is set and what is still missing.
 */

const senderSchema = z.object({
  name: z.string(),
  street: z.string(),
  postcode: z.string(),
  city: z.string(),
  phone: z.string(),
  email: z.string(),
})
export type DpdSender = z.infer<typeof senderSchema>

const dpdSchema = z.object({
  enabled: z.boolean(),
  test: z.boolean(),
  delis_id: z.string(),
  depot: z.string(),
  sender: senderSchema,
  password_set: z.boolean(),
  missing: z.array(z.string()),
  ready: z.boolean(),
})
export type DpdConnection = z.infer<typeof dpdSchema>

export interface DpdInput {
  enabled: boolean
  test: boolean
  delis_id: string
  depot: string
  sender: DpdSender
  /** Empty keeps the stored password. */
  password: string
}

export async function fetchDpd(client: ApiClient = api): Promise<DpdConnection> {
  return (await client.request('/api/admin/dpd', { schema: z.object({ dpd: dpdSchema }) })).dpd
}

export async function saveDpd(input: DpdInput, client: ApiClient = api): Promise<DpdConnection> {
  return (await client.request('/api/admin/dpd', { method: 'PUT', body: input, schema: z.object({ dpd: dpdSchema }) })).dpd
}

export function testDpd(client: ApiClient = api): Promise<{ ok: boolean; depot: string; test: boolean }> {
  return client.request('/api/admin/dpd/test', { method: 'POST', schema: z.object({ ok: z.boolean(), depot: z.string(), test: z.boolean() }) })
}

export const dpdPreload = preloaded(() => fetchDpd())
