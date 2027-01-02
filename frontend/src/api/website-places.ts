import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/** Location pages of the website: many from one example, and the drafts that visitors do not see yet (Melding: TAK-0635). */
const BASE = '/api/website'

const examplesSchema = z.object({
  /** How many places fit in one time. */
  max: z.number(),
  examples: z.array(z.object({ value: z.string(), label: z.string(), place: z.string() })),
})
export type PlaceExamples = z.infer<typeof examplesSchema>

const checkSchema = z.object({
  rows: z.array(z.object({ place: z.string(), state: z.enum(['new', 'online', 'draft', 'double', 'wrong', 'long']), address: z.string() })),
})
export type CheckedPlace = z.infer<typeof checkSchema>['rows'][number]

const textsSchema = z.object({
  /** A text in which the place name was; `kept` still has the name of the example. */
  texts: z.array(z.object({ label: z.string(), segments: z.array(z.object({ text: z.string(), kind: z.enum(['new', 'kept', '']) })) })),
})
export type PreviewText = z.infer<typeof textsSchema>['texts'][number]

/** `places`: one on a line. */
export type PlacesInput = { example: string, place: string, places: string }

export function fetchPlaceExamples(client: ApiClient = api): Promise<PlaceExamples> {
  return client.request(`${BASE}/places`, { schema: examplesSchema })
}

export async function checkPlaces(body: PlacesInput, client: ApiClient = api): Promise<CheckedPlace[]> {
  return (await client.request(`${BASE}/places/check`, { method: 'POST', body, schema: checkSchema })).rows
}

export async function previewPlace(body: { example: string, place: string, new: string }, client: ApiClient = api): Promise<PreviewText[]> {
  return (await client.request(`${BASE}/places/preview`, { method: 'POST', body, schema: textsSchema })).texts
}

/** Gives the ids of the new drafts. */
export async function makePlaces(body: PlacesInput, client: ApiClient = api): Promise<string[]> {
  return (await client.request(`${BASE}/places`, { method: 'POST', body, schema: z.object({ made: z.array(z.string()) }) })).made
}

const draftsSchema = z.object({
  total: z.number(),
  per_page: z.number(),
  /** `preview`: the page on the website, for an hour; null when this Hub does not show the website. */
  rows: z.array(z.object({ id: z.string(), name: z.string(), address: z.string(), created_at: z.nullable(z.string()), preview: z.nullable(z.string()) })),
})
export type SiteDrafts = z.infer<typeof draftsSchema>

export function fetchDrafts(page: number, client: ApiClient = api): Promise<SiteDrafts> {
  return client.request(`${BASE}/drafts?page=${String(page)}`, { schema: draftsSchema })
}

const doneSchema = z.object({ done: z.number(), refused: z.array(z.string()) })

export function changeDrafts(action: 'publish' | 'discard', ids: string[], client: ApiClient = api): Promise<z.infer<typeof doneSchema>> {
  return client.request(`${BASE}/drafts/${action}`, { method: 'POST', body: { ids }, schema: doneSchema })
}
