import * as z from 'zod/mini'

import { specDraftSchema } from './articles'
import { api, type ApiClient } from './http'
import type { ShopImages } from '@/utils/resize-image'

/**
 * Client for the pictures and the PDFs of an article (domain Articles), under /api/articles/{id}. Files go up as
 * multipart; the server checks the content and strips what does not belong (ADR 0041).
 */

const imageSchema = z.object({
  id: z.guid(),
  name: z.string(),
  mime: z.string(),
  width: z.int(),
  height: z.int(),
  size_bytes: z.int(),
  /** Hash of the stored picture: a changed hash means a new picture (cache key). */
  hash: z.string(),
  /** Whether the small picture for the webshop cards exists. */
  has_thumb: z.optional(z.boolean()),
})

export type ArticleImage = z.infer<typeof imageSchema>

const documentSchema = z.object({
  id: z.guid(),
  name: z.string(),
  size_bytes: z.int(),
  /** Shown as a download on the product page of the shop. */
  public: z.boolean(),
  /** The server makes it visible by itself within a few minutes (Melding: TAK-0644). */
  publish_pending: z.boolean(),
  /** Why it could not be made visible; empty when nothing went wrong. */
  public_problem: z.string(),
})
export type ArticleDocument = z.infer<typeof documentSchema>

const mediaSchema = z.object({
  /** The main picture first. */
  images: z.array(imageSchema),
  /** The pictures of the main product, which the shop shows for a variant without its own (Melding: TAK-0634). */
  inherited: z.nullable(z.object({ article_id: z.guid(), images: z.array(imageSchema) })),
  documents: z.array(documentSchema),
  /** The PDFs of the main product, which the shop shows at every variant (Melding: TAK-0668). */
  group_documents: z.array(z.pick(documentSchema, { id: true, name: true, size_bytes: true, public: true })),
})
export type ArticleMediaState = z.infer<typeof mediaSchema>

function mediaPath(articleId: string): string {
  return `/api/articles/${encodeURIComponent(articleId)}`
}

/** The server reads each file from the field named after its kind: `image`, `document`, `thumb` or `medium`. */
function upload(files: Partial<Record<'image' | 'document' | keyof ShopImages, File>>): FormData {
  const body = new FormData()
  for (const [field, file] of Object.entries(files)) body.set(field, file)
  return body
}

/** The address of a picture of an article; with `thumb` its small version, or the picture itself while there is none. */
export function imageUrl(articleId: string, hash: string, size?: 'thumb'): string {
  return `${mediaPath(articleId)}/image?v=${encodeURIComponent(hash)}${size === undefined ? '' : `&size=${size}`}`
}

export function fetchMedia(articleId: string, client: ApiClient = api): Promise<ArticleMediaState> {
  return client.request(`${mediaPath(articleId)}/media`, { schema: mediaSchema })
}

/** Adds a picture behind the ones that are there; the smaller versions for the webshop go along when the browser could make them. */
export function uploadImage(articleId: string, file: File, sizes: ShopImages | null = null, client: ApiClient = api): Promise<ArticleMediaState> {
  return client.request(`${mediaPath(articleId)}/image`, { method: 'POST', body: upload({ image: file, ...sizes }), schema: mediaSchema })
}

/** Puts the named pictures in front, the first one as the main picture; the others follow as they were. */
export function orderImages(articleId: string, ids: string[], client: ApiClient = api): Promise<ArticleMediaState> {
  return client.request(`${mediaPath(articleId)}/images/order`, { method: 'PUT', body: { ids }, schema: mediaSchema })
}

const thumbsSchema = z.object({ pending: z.int(), images: z.array(z.object({ article_id: z.guid(), hash: z.string() })), next: z.nullable(z.string()) })
export type PendingThumbs = z.infer<typeof thumbsSchema>

/** Which pictures miss a smaller version for the webshop: how many in all and the next portion. */
export function fetchPendingThumbs(after = '', client: ApiClient = api): Promise<PendingThumbs> {
  const query = after === '' ? '' : `?after=${encodeURIComponent(after)}`
  return client.request(`/api/articles/image-thumbs${query}`, { schema: thumbsSchema })
}

/** Stores the smaller versions of the picture with this hash; the server refuses them when it was removed meanwhile. */
export function uploadSizes(articleId: string, sizes: ShopImages, hash: string, client: ApiClient = api): Promise<ArticleMediaState> {
  const body = upload(sizes)
  body.set('hash', hash)
  return client.request(`${mediaPath(articleId)}/image/thumb`, { method: 'PUT', body, schema: mediaSchema })
}

/** The picture itself, to make its smaller versions from. */
export async function downloadImage(articleId: string, hash: string, client: ApiClient = api): Promise<Blob> {
  return (await client.download(imageUrl(articleId, hash))).blob
}

export function deleteImage(articleId: string, imageId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${mediaPath(articleId)}/images/${encodeURIComponent(imageId)}`, { method: 'DELETE' })
}

export function uploadDocument(articleId: string, file: File, isPublic: boolean, client: ApiClient = api): Promise<ArticleMediaState> {
  const body = upload({ document: file })
  body.set('public', isPublic ? '1' : '0')
  return client.request(`${mediaPath(articleId)}/documents`, { method: 'POST', body, schema: mediaSchema })
}

export function setDocumentPublic(articleId: string, documentId: string, isPublic: boolean, client: ApiClient = api): Promise<ArticleMediaState> {
  return client.request(`${mediaPath(articleId)}/documents/${encodeURIComponent(documentId)}`, { method: 'PATCH', body: { public: isPublic }, schema: mediaSchema })
}

export function deleteDocument(articleId: string, documentId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${mediaPath(articleId)}/documents/${encodeURIComponent(documentId)}`, { method: 'DELETE' })
}

export function downloadDocument(articleId: string, documentId: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`${mediaPath(articleId)}/documents/${encodeURIComponent(documentId)}`)
}

const decidedSchema = z.object({
  accepted: z.int(),
  rejected: z.int(),
  specifications: z.array(z.object({ name: z.string(), value: z.string() })),
  drafts: z.array(specDraftSchema),
})
export type SpecDraftsDecided = z.infer<typeof decidedSchema>

/** Accepts (they show in the shop) or rejects the AI specifications that wait for a check: the named ones, or all (Melding: TAK-0311, S-04). */
export function decideSpecDrafts(articleId: string, action: 'accept' | 'reject', names: string[] = [], client: ApiClient = api): Promise<SpecDraftsDecided> {
  return client.request(`${mediaPath(articleId)}/specs/drafts`, { method: 'POST', body: names.length === 0 ? { action } : { action, names }, schema: decidedSchema })
}
