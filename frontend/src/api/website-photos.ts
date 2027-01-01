import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { PARTS } from './website'

/** All photos of the website with the pages they are on, and the archive of the website (Melding: TAK-0635). */
const BASE = '/api/website'

const placeSchema = z.object({
  kind: z.enum(PARTS),
  id: z.string(),
  label: z.string(),
  places: z.array(z.string()),
  /** Null when the photo is in no text of that page; only a photo in a text has an alt text of its own. */
  alt: z.nullable(z.string()),
  no_alt: z.boolean(),
})
export type PhotoPlace = z.infer<typeof placeSchema>

const photoSchema = z.object({
  path: z.string(),
  /** In bytes; null when the file is missing. */
  size: z.nullable(z.number()),
  /** Of the photo that this lighter one replaces. */
  original_size: z.nullable(z.number()),
  heavy: z.boolean(),
  pages: z.array(placeSchema),
})
export type SitePhoto = z.infer<typeof photoSchema>

/** `ai`: whether AI can write an alt text. */
export function fetchPhotos(client: ApiClient = api): Promise<{ photos: SitePhoto[], ai: boolean }> {
  return client.request(`${BASE}/photos`, { schema: z.object({ photos: z.array(photoSchema), ai: z.boolean() }) })
}

/** Gives the alt text as it is stored. */
export async function describePhoto(body: { kind: string, id: string, path: string, alt: string }, client: ApiClient = api): Promise<string> {
  return (await client.request(`${BASE}/photos/alt`, { method: 'PUT', body, schema: z.object({ alt: z.string() }) })).alt
}

export async function sendLighterPhoto(path: string, photo: File, client: ApiClient = api): Promise<void> {
  const body = new FormData()
  body.set('path', path)
  body.set('photo', photo, 'foto.webp')
  await client.request(`${BASE}/photos/lighter`, { method: 'POST', body, schema: z.object({ path: z.string() }) })
}

export async function putOriginalBack(path: string, client: ApiClient = api): Promise<void> {
  await client.request(`${BASE}/photos/original`, { method: 'POST', body: { path }, schema: z.object({ path: z.string() }) })
}

const archiveSchema = z.object({
  kinds: z.array(z.object({ value: z.string(), label: z.string() })),
  per_page: z.number(),
  total: z.number(),
  rows: z.array(z.object({ id: z.string(), kind: z.string(), name: z.string(), details: z.string(), image: z.nullable(z.string()), deleted_at: z.nullable(z.string()) })),
})
export type SiteArchive = z.infer<typeof archiveSchema>

export function fetchSiteArchive(filter: { q: string, kind: string, page: number }, client: ApiClient = api): Promise<SiteArchive> {
  const query = new URLSearchParams(Object.entries(filter).map(([name, value]) => [name, String(value)]).filter(([, value]) => value !== ''))
  return client.request(`${BASE}/archive?${query.toString()}`, { schema: archiveSchema })
}

const doneSchema = z.object({ done: z.number(), refused: z.array(z.string()) })

export function restoreFromSiteArchive(items: string[], client: ApiClient = api): Promise<z.infer<typeof doneSchema>> {
  return client.request(`${BASE}/archive/restore`, { method: 'POST', body: { items }, schema: doneSchema })
}

export function deleteFromSiteArchive(body: { items: string[], password: string, code: string }, client: ApiClient = api): Promise<z.infer<typeof doneSchema>> {
  return client.request(`${BASE}/archive/delete`, { method: 'POST', body, schema: doneSchema })
}
