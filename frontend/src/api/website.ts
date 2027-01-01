import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { record } from './record'
import { tipSchema } from './website-tips'

/** The content of the website in the Hub (Melding: TAK-0635, ADR 0196): pages, services, projects, steps, reviews and images. */
const BASE = '/api/website'
const text = z.nullable(z.string())

export const PARTS = ['paginas', 'diensten', 'projecten', 'stappen', 'reviews'] as const
export type Part = (typeof PARTS)[number]

const listSchema = z.object({
  /** False as long as the website is not taken over: then nothing can be added either. */
  ready: z.boolean(),
  singular: z.string(),
  /** Where visitors see the website; null when this Hub does not show it. */
  site: text,
  columns: z.array(z.object({ key: z.string(), label: z.string() })),
  rows: z.array(z.object({ id: z.string(), name: z.string(), address: text, cells: record(z.nullable(z.union([z.string(), z.number()]))) })),
})
export type ContentList = z.infer<typeof listSchema>

const fieldSchema = z.object({
  name: z.string(),
  label: z.string(),
  type: z.enum(['text', 'area', 'html', 'image', 'number', 'slug']),
  section: z.string(),
  hint: text,
  required: z.boolean(),
  locked: z.boolean(),
})
export type ContentField = z.infer<typeof fieldSchema>

const photoSchema = z.object({ id: text, image: z.string(), text })
export type ContentPhoto = z.infer<typeof photoSchema>

const formSchema = z.object({
  id: text,
  name: text,
  singular: z.string(),
  address: text,
  site: text,
  can_delete: z.boolean(),
  fields: z.array(fieldSchema),
  values: record(text),
  /** Null when this kind has no photos of its own; true when each has a text. */
  photo_texts: z.nullable(z.boolean()),
  photos: z.array(photoSchema),
  /** Goes back with a save: when somebody else changed it meanwhile, the server refuses (409 `changed_elsewhere`). */
  version: text,
  builder: z.nullable(z.object({ live: z.boolean() })),
  /** Null for content without a page of its own. `ai`: whether AI can write something for the tips; null when it has nothing to add. */
  seo: z.nullable(z.object({ tips: z.array(tipSchema), ai: z.nullable(z.boolean()) })),
})
export type ContentForm = z.infer<typeof formSchema>

export function fetchContentList(part: Part, client: ApiClient = api): Promise<ContentList> {
  return client.request(`${BASE}/content/${part}`, { schema: listSchema })
}

/** `id` null = the empty form of a new one. */
export function fetchContentForm(part: Part, id: string | null, client: ApiClient = api): Promise<ContentForm> {
  return client.request(`${BASE}/content/${part}/${id === null ? 'new' : encodeURIComponent(id)}`, { schema: formSchema })
}

export function saveContent(part: Part, id: string | null, body: Record<string, unknown>, client: ApiClient = api): Promise<ContentForm> {
  return client.request(id === null ? `${BASE}/content/${part}` : `${BASE}/content/${part}/${encodeURIComponent(id)}`, { method: id === null ? 'POST' : 'PUT', body, schema: formSchema })
}

export function deleteContent(part: Part, id: string, client: ApiClient = api): Promise<void> {
  return client.request(`${BASE}/content/${part}/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

/** The paths of all images, newest first. */
export async function fetchSiteImages(client: ApiClient = api): Promise<string[]> {
  return (await client.request(`${BASE}/images`, { schema: z.object({ images: z.array(z.string()) }) })).images
}

export async function uploadSiteImage(photo: File, client: ApiClient = api): Promise<string> {
  const body = new FormData()
  body.set('photo', photo)
  return (await client.request(`${BASE}/images`, { method: 'POST', body, schema: z.object({ path: z.string() }) })).path
}
