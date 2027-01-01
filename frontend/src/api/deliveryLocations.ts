import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/** Our own places where suppliers deliver (Beheer > Bezorglocaties, Melding: TAK-0651). The default comes first. */

const locationSchema = z.object({
  id: z.guid(),
  name: z.string(),
  street: z.string(),
  postcode: z.string(),
  city: z.string(),
  country: z.string(),
  contact_name: z.string(),
  contact_phone: z.string(),
  extra_work_days: z.int(),
  is_default: z.boolean(),
})
export type DeliveryLocation = z.infer<typeof locationSchema>
export type DeliveryLocationInput = Omit<DeliveryLocation, 'id'>

const listSchema = z.object({ locations: z.array(locationSchema) })
const PATH = '/api/admin/delivery-locations'

export async function fetchDeliveryLocations(client: ApiClient = api): Promise<DeliveryLocation[]> {
  return (await client.request(PATH, { schema: listSchema })).locations
}

/** The same list for who purchases, without the right to change it. */
export async function fetchDeliveryChoices(client: ApiClient = api): Promise<DeliveryLocation[]> {
  return (await client.request('/api/purchasing/delivery-locations', { schema: listSchema })).locations
}

/** Adds a location (`id` null) or changes one; the answer is the whole list. */
export async function saveDeliveryLocation(id: string | null, input: DeliveryLocationInput, client: ApiClient = api): Promise<DeliveryLocation[]> {
  const path = id === null ? PATH : `${PATH}/${encodeURIComponent(id)}`
  return (await client.request(path, { method: id === null ? 'POST' : 'PUT', body: input, schema: listSchema })).locations
}

export async function removeDeliveryLocation(id: string, client: ApiClient = api): Promise<DeliveryLocation[]> {
  return (await client.request(`${PATH}/${encodeURIComponent(id)}`, { method: 'DELETE', schema: listSchema })).locations
}

export const deliveryLocationsPreload = preloaded(() => fetchDeliveryLocations())
