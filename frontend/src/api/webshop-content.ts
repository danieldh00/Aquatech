import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { record } from './record'

/**
 * Client for Beheer > Webshop-inhoud (ADR 0138): the blocks of the shop's home page, the menu tree, the pages and the
 * uploaded pictures, each with a draft that only reaches the shop after publishing. The server sanitizes everything;
 * the shapes of the blocks stay loose here (records), the screen fills in what is missing from the defaults.
 */

const looseObject = record(z.unknown())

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

/** `google`: whether search engines may show a place page (`short` = too little own text, `same` = also on another place); empty for other pages. */
const pageSchema = z.extend(partSchema, { slug: z.string(), google: z.optional(z.nullable(z.enum(['ok', 'short', 'same']))) })
export type ContentPage = z.infer<typeof pageSchema>

const imageSchema = z.object({
  id: z.guid(),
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
  /** The start page: its blocks and the texts for search engines (ADR 0177). */
  home: partSchema,
  menu: partSchema,
  /** Shop categories the menu tree does not place yet. */
  unplaced: z.array(unplacedSchema),
  pages: z.array(pageSchema),
  images: z.array(imageSchema),
  notice_colors: record(z.string()),
  groups: record(z.string()),
  defaults: z.object({
    site: looseObject,
    home: looseObject,
    menu: z.object({ roots: z.array(z.unknown()) }),
    place_template: z.optional(looseObject),
    about_body: z.string(),
    legal: record(legalSchema),
  }),
  assets: z.array(z.string()),
  limits: z.object({ pages: z.int(), images: z.int(), image_bytes: z.int() }),
})
export type ContentView = z.infer<typeof viewSchema>

/** The view model of a page that is being edited; its shape is the shop's own model (src/shop/model.ts). */
const previewSchema = z.object({ component: z.enum(['home', 'cms']), model: looseObject })
export type ContentPreview = z.infer<typeof previewSchema>

const pickedProductSchema = z.object({ code: z.string(), name: z.string(), image: z.string(), price_cents: z.int() })
export type PickedProduct = z.infer<typeof pickedProductSchema>
const pickedProductsSchema = z.object({ products: z.array(pickedProductSchema) })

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

/**
 * Saves the draft of the start page. `seen` is the version this screen knows (null = none is stored yet): another one is
 * refused (409, changed_elsewhere). Undefined saves over whatever is stored.
 */
export function saveHome(home: Record<string, unknown>, seen: string | null | undefined, client: ApiClient = api): Promise<ContentView> {
  return client.request(`${BASE}/home`, { method: 'PUT', body: { ...home, seen }, schema: viewSchema })
}

export function saveMenu(roots: unknown[], client: ApiClient = api): Promise<ContentView> {
  return client.request(`${BASE}/menu`, { method: 'PUT', body: { roots }, schema: viewSchema })
}

/** Saves the draft of a page; `seen` as in saveHome. */
export function savePage(slug: string, page: Record<string, unknown>, seen: string | null | undefined, client: ApiClient = api): Promise<ContentView> {
  return client.request(`${BASE}/pages/${encodeURIComponent(slug)}`, { method: 'PUT', body: { ...page, seen }, schema: viewSchema })
}

/** What the shop would show for these fields, without saving anything; `slug` null = the start page. */
export function previewContent(slug: string | null, fields: Record<string, unknown>, signal?: AbortSignal, client: ApiClient = api): Promise<ContentPreview> {
  return client.request(`${BASE}/preview`, { method: 'POST', body: slug === null ? { part: 'home', fields } : { part: 'page', slug, fields }, schema: previewSchema, signal })
}

/** Articles of the shop by name or code, for the article picker. */
export async function searchShopProducts(query: string, signal?: AbortSignal, client: ApiClient = api): Promise<PickedProduct[]> {
  return (await client.request(`${BASE}/products?${new URLSearchParams({ q: query }).toString()}`, { schema: pickedProductsSchema, signal })).products
}

/** The chosen articles that the shop has, in the order of the codes. */
export async function fetchShopProducts(codes: readonly string[], client: ApiClient = api): Promise<PickedProduct[]> {
  if (codes.length === 0) return []
  return (await client.request(`${BASE}/products?${new URLSearchParams(codes.map((code) => ['codes[]', code])).toString()}`, { schema: pickedProductsSchema })).products
}

export type ContentAction = 'publish' | 'discard' | 'revert'

/** Publish, discard or revert the shop data (`site`), the start page (`home`), the menu (`menu`) or a page (`page:<slug>`); `seen` as in saveHome. */
export function runContentAction(part: string, action: ContentAction, seen?: string | null, client: ApiClient = api): Promise<ContentView> {
  const path = part.startsWith('page:') ? `pages/${encodeURIComponent(part.slice(5))}` : part
  return client.request(`${BASE}/${path}/${action}`, { method: 'POST', body: { seen }, schema: viewSchema })
}

const placesAddedSchema = z.object({
  view: viewSchema,
  added: z.int(),
  skipped: z.array(z.object({ name: z.string(), reason: z.enum(['exists', 'invalid']) })),
})
export type PlacesAdded = z.infer<typeof placesAddedSchema>
const placesPublishedSchema = z.object({ view: viewSchema, published: z.int(), newer: z.int() })

/** Adds a draft place page per name; a name that has a page already is skipped and reported. */
export function addPlaces(names: readonly string[], client: ApiClient = api): Promise<PlacesAdded> {
  return client.request(`${BASE}/places`, { method: 'POST', body: { names }, schema: placesAddedSchema })
}

/** Publishes the drafts of the chosen place pages. */
/** Publishes the drafts of these places; one that was saved after `seen` stays a draft and is counted in `newer`. */
export function publishPlaces(places: readonly { slug: string, seen: string | null }[], client: ApiClient = api): Promise<{ view: ContentView, published: number, newer: number }> {
  return client.request(`${BASE}/places/publish`, { method: 'POST', body: { places }, schema: placesPublishedSchema })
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
