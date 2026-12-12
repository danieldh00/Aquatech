import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for Beheer > Sproeiers (/api/sprinkler-library, ADR 0076): the own rows of the organisation on top of the
 * standard library. Reading needs right `plannen`, replacing and resetting `beheer`. The rows themselves are checked by
 * the planner core on the server, so this client keeps them as they come.
 */

const rowsSchema = z.object({ bodies: z.array(z.unknown()), nozzles: z.array(z.unknown()) })

export const sprinklerLibrarySchema = z.object({
  own: z.nullable(rowsSchema),
  updatedAt: z.nullable(z.string()),
})
export type SprinklerLibraryState = z.infer<typeof sprinklerLibrarySchema>

export const sprinklerImportSchema = z.object({
  own: z.nullable(rowsSchema),
  updatedAt: z.nullable(z.string()),
  counts: z.object({ bodies: z.number(), nozzles: z.number(), own: z.number() }),
  problems: z.array(z.string()),
})
export type SprinklerImportResult = z.infer<typeof sprinklerImportSchema>

/** The own rows of the organisation (null = only the standard library). */
export function fetchSprinklerLibrary(client: ApiClient = api): Promise<SprinklerLibraryState> {
  return client.request('/api/sprinkler-library', { schema: sprinklerLibrarySchema })
}

/** Replaces all own rows by what was read from Excel; only rows that differ from the standard are kept. */
export function replaceSprinklerLibrary(raw: unknown, client: ApiClient = api): Promise<SprinklerImportResult> {
  return client.request('/api/sprinkler-library', { method: 'PUT', body: raw, schema: sprinklerImportSchema })
}

/** Removes all own rows: back to the standard library. */
export function resetSprinklerLibrary(client: ApiClient = api): Promise<SprinklerLibraryState> {
  return client.request('/api/sprinkler-library', { method: 'DELETE', schema: sprinklerLibrarySchema })
}
