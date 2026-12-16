import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * GO! Express (TAK-0035): the link in Beheer > Koppelingen (account, carrier, pickup window, our address, limits per
 * service) and per transport order registering, the label and cancelling. The password never comes back.
 */

const addressSchema = z.object({
  name: z.string(),
  street: z.string(),
  house_number: z.string(),
  postcode: z.string(),
  city: z.string(),
  country: z.string(),
  phone: z.string(),
  email: z.string(),
})
export type GoAddress = z.infer<typeof addressSchema>

const serviceSchema = z.object({
  key: z.string(),
  label: z.string(),
  code: z.string(),
  max_girth_mm: z.nullable(z.number()),
  max_length_mm: z.nullable(z.number()),
  max_weight_grams: z.nullable(z.number()),
  max_pallet_weight_grams: z.nullable(z.number()),
})
export type GoService = z.infer<typeof serviceSchema>

const linkSchema = z.object({
  enabled: z.boolean(),
  test: z.boolean(),
  username: z.string(),
  customer_id: z.string(),
  responsible_station: z.string(),
  supplier_id: z.nullable(z.string()),
  default_service: z.string(),
  pickup_from: z.string(),
  pickup_to: z.string(),
  address: addressSchema,
  services: z.array(serviceSchema),
  password_set: z.boolean(),
  missing: z.array(z.string()),
  ready: z.boolean(),
})
export type GoLink = z.infer<typeof linkSchema>

export interface GoLinkInput {
  enabled: boolean
  test: boolean
  username: string
  /** Empty keeps the stored password. */
  password: string
  customer_id: string
  responsible_station: string
  supplier_id: string | null
  default_service: string
  pickup_from: string
  pickup_to: string
  address: GoAddress
  services: Omit<GoService, 'label'>[]
}

export async function fetchGoLink(client: ApiClient = api): Promise<GoLink> {
  return (await client.request('/api/admin/go-express', { schema: z.object({ go: linkSchema }) })).go
}

export async function saveGoLink(input: GoLinkInput, client: ApiClient = api): Promise<GoLink> {
  return (await client.request('/api/admin/go-express', { method: 'PUT', body: input, schema: z.object({ go: linkSchema }) })).go
}

export function testGoLink(client: ApiClient = api): Promise<{ ok: boolean; test: boolean }> {
  return client.request('/api/admin/go-express/test', { method: 'POST', schema: z.object({ ok: z.boolean(), test: z.boolean() }) })
}

export const goLinkPreload = preloaded(() => fetchGoLink())

const registrationSchema = z.object({
  service: z.string(),
  pickup_on: z.string(),
  pickup_from: z.string(),
  pickup_to: z.string(),
  instructions: z.string(),
  consignor: addressSchema,
  consignee: addressSchema,
})
export type GoRegistration = z.infer<typeof registrationSchema>

const stateSchema = z.object({
  go: z.boolean(),
  ready: z.boolean(),
  test: z.boolean(),
  reference: z.string(),
  registered_at: z.nullable(z.string()),
  service: z.string(),
  services: z.array(z.object({ key: z.string(), label: z.string() })),
  pickup_on: z.nullable(z.string()),
  pickup_from: z.string(),
  pickup_to: z.string(),
  status: z.string(),
  status_text: z.string(),
  status_at: z.nullable(z.string()),
  has_label: z.boolean(),
  cancellable: z.boolean(),
  tracking_url: z.nullable(z.string()),
  defaults: z.nullable(registrationSchema),
})
export type GoState = z.infer<typeof stateSchema>

const base = (transportOrderId: string): string => `/api/purchasing/transport-orders/${encodeURIComponent(transportOrderId)}/go`

export function fetchGoState(transportOrderId: string, client: ApiClient = api): Promise<GoState> {
  return client.request(base(transportOrderId), { schema: stateSchema })
}

/**
 * `confirmOversize` registers units above the limits of the service anyway; `confirmPending` calls GO! again after an
 * earlier attempt that was never confirmed (the API answers 409 without them).
 */
export function registerAtGo(transportOrderId: string, input: GoRegistration, confirmOversize: boolean, confirmPending = false, client: ApiClient = api): Promise<GoState> {
  return client.request(`${base(transportOrderId)}/register`, { method: 'POST', body: { ...input, confirm_oversize: confirmOversize, confirm_pending: confirmPending }, schema: stateSchema })
}

export function cancelAtGo(transportOrderId: string, client: ApiClient = api): Promise<GoState> {
  return client.request(`${base(transportOrderId)}/cancel`, { method: 'POST', schema: stateSchema })
}

export function downloadGoLabel(transportOrderId: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`${base(transportOrderId)}/label`)
}
