import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for Beheer > Webshop-inhoud (ADR 0138): the blocks of the shop's home page, the menu tree, the pages and the
 * uploaded pictures, each with a draft that only reaches the shop after publishing. The server sanitizes everything;
 * the shapes of the blocks stay loose here (records), the screen fills in what is missing from the defaults.
 */

const looseObject = z.record(z.string(), z.unknown())

const partSchema = z.object({
  draft: z.nullable(looseObject),
  published: z.nullable(looseObject),
  has_draft: z.boolean(),
  can_revert: z.boolean(),
  is_default: z.boolean(),
  updated_at: z.nullable(z.string()),
  published_at: z.nullable(z.string()),
})
export type ContentPart = z.infer<typeof partSchema>

const pageSchema = z.extend(partSchema, { slug: z.string() })
export type ContentPage = z.infer<typeof pageSchema>

const imageSchema = z.object({
  id: z.uuid(),
  name: z.string(),
  mime: z.string(),
  width: z.int(),
  height: z.int(),
  size: z.int(),
  created_at: z.nullable(z.string()),
})
export type ContentImage = z.infer<typeof imageSchema>

const legalSchema = z.object({ slug: z.string(), title: z.string(), description: z.string(), body: z.string() })
export type LegalPage = z.infer<typeof legalSchema>

const unplacedSchema = z.object({ name: z.string(), count: z.int(), group: z.nullable(z.string()) })
export type UnplacedCategory = z.infer<typeof unplacedSchema>

const viewSchema = z.object({
  site: partSchema,
  menu: partSchema,
  /** Shop categories the menu tree does not place yet. */
  unplaced: z.array(unplacedSchema),
  pages: z.array(pageSchema),
  images: z.array(imageSchema),
  notice_colors: z.record(z.string(), z.string()),
  groups: z.record(z.string(), z.string()),
  defaults: z.object({
    site: looseObject,
    menu: z.object({ roots: z.array(z.unknown()) }),
    about_body: z.string(),
    legal: z.record(z.string(), legalSchema),
  }),
  assets: z.array(z.string()),
  limits: z.object({ pages: z.int(), images: z.int(), image_bytes: z.int() }),
})
export type ContentView = z.infer<typeof viewSchema>

const imagesSchema = z.object({ image: imageSchema, images: z.array(imageSchema) })
const imageListSchema = z.object({ images: z.array(imageSchema) })

const BASE = '/api/webshop/content'

/** The address of an uploaded picture for Beheer (behind the login). */
export function contentImageUrl(id: string): string {
  return `${BASE}/images/${encodeURIComponent(id)}`
}

export function fetchContent(client: ApiClient = api): Promise<ContentView> {
  return client.request(BASE, { schema: viewSchema })
}

export function saveSite(site: Record<string, unknown>, client: ApiClient = api): Promise<ContentView> {
  return client.request(`${BASE}/site`, { method: 'PUT', body: site, schema: viewSchema })
}

export function saveMenu(roots: unknown[], client: ApiClient = api): Promise<ContentView> {
  return client.request(`${BASE}/menu`, { method: 'PUT', body: { roots }, schema: viewSchema })
}

export function savePage(slug: string, page: Record<string, unknown>, client: ApiClient = api): Promise<ContentView> {
  return client.request(`${BASE}/pages/${encodeURIComponent(slug)}`, { method: 'PUT', body: page, schema: viewSchema })
}

export type ContentAction = 'publish' | 'discard' | 'revert'

/** Publish, discard or revert the blocks (`site`), the menu (`menu`) or a page (`page:<slug>`). */
export function runContentAction(part: string, action: ContentAction, client: ApiClient = api): Promise<ContentView> {
  const path = part.startsWith('page:') ? `pages/${encodeURIComponent(part.slice(5))}` : part
  return client.request(`${BASE}/${path}/${action}`, { method: 'POST', body: {}, schema: viewSchema })
}

export function deletePage(slug: string, client: ApiClient = api): Promise<ContentView> {
  return client.request(`${BASE}/pages/${encodeURIComponent(slug)}`, { method: 'DELETE', schema: viewSchema })
}

export async function uploadContentImage(file: File, client: ApiClient = api): Promise<{ image: ContentImage, images: ContentImage[] }> {
  const body = new FormData()
  body.set('image', file)
  return client.request(`${BASE}/images`, { method: 'POST', body, schema: imagesSchema })
}

export async function deleteContentImage(id: string, client: ApiClient = api): Promise<ContentImage[]> {
  return (await client.request(`${BASE}/images/${encodeURIComponent(id)}`, { method: 'DELETE', schema: imageListSchema })).images
}
