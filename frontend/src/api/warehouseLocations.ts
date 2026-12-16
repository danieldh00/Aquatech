import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the warehouse locations in walking-route order (Melding: TAK-0049), under /api/stock/locations. Reading
 * needs the right voorraad, changing needs beheer. The list comes back after every change.
 */

const locationSchema = z.object({
  id: z.guid(),
  code: z.string(),
  position: z.int(),
  /** Articles and packagings that have this code as their location. */
  in_use: z.int(),
})
export type WarehouseLocation = z.infer<typeof locationSchema>

const listSchema = z.object({ data: z.array(locationSchema) })

/** The locations in route order. */
export async function fetchWarehouseLocations(client: ApiClient = api): Promise<WarehouseLocation[]> {
  return (await client.request('/api/stock/locations', { schema: listSchema })).data
}

/** Adds a code at the end of the route. */
export async function createWarehouseLocation(code: string, client: ApiClient = api): Promise<WarehouseLocation[]> {
  return (await client.request('/api/stock/locations', { method: 'POST', body: { code }, schema: listSchema })).data
}

/** Renames a code; articles and packagings on it move along. */
export async function renameWarehouseLocation(id: string, code: string, client: ApiClient = api): Promise<WarehouseLocation[]> {
  return (await client.request(`/api/stock/locations/${id}`, { method: 'PUT', body: { code }, schema: listSchema })).data
}

/** Deletes a code nobody uses. */
export async function deleteWarehouseLocation(id: string, client: ApiClient = api): Promise<WarehouseLocation[]> {
  return (await client.request(`/api/stock/locations/${id}`, { method: 'DELETE', schema: listSchema })).data
}

/** Saves the walking route: the ids in the order to walk. */
export async function reorderWarehouseLocations(ids: string[], client: ApiClient = api): Promise<WarehouseLocation[]> {
  return (await client.request('/api/stock/locations/order', { method: 'PUT', body: { ids }, schema: listSchema })).data
}

/** Moves one item in a list; out of range or the same place returns the list unchanged. */
export function moveItem<T>(items: readonly T[], from: number, to: number): T[] {
  if (from === to || from < 0 || to < 0 || from >= items.length || to >= items.length) return [...items]
  const result = [...items]
  const [item] = result.splice(from, 1)
  result.splice(to, 0, item as T)
  return result
}
