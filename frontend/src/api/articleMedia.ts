import * as z from 'zod/mini'

import { specDraftSchema } from './articles'
import { api, type ApiClient } from './http'
import type { ShopImages } from '@/utils/resize-image'

/**
 * Client for the picture and the PDFs of an article (domain Articles), under /api/articles/{id}. Files go up as
 * multipart; the server checks the content and strips what does not belong (ADR 0041).
 */

const imageSchema = z.object({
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

const documentSchema = z.object({
  id: z.guid(),
  name: z.string(),
  size_bytes: z.int(),
  /** Shown as a download on the product page of the shop. */
  public: z.boolean(),
})
export type ArticleDocument = z.infer<typeof documentSchema>

const mediaSchema = z.object({ image: z.nullable(imageSchema), documents: z.array(documentSchema) })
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

/** The address of the picture of an article; `hash` makes the browser fetch a replaced picture again. */
export function imageUrl(articleId: string, hash: string): string {
  return `${mediaPath(articleId)}/image?v=${encodeURIComponent(hash)}`
}

export function fetchMedia(articleId: string, client: ApiClient = api): Promise<ArticleMediaState> {
  return client.request(`${mediaPath(articleId)}/media`, { schema: mediaSchema })
}

/** Sets the picture; the smaller versions for the webshop go along when the browser could make them. */
export function uploadImage(articleId: string, file: File, sizes: ShopImages | null = null, client: ApiClient = api): Promise<ArticleMediaState> {
  return client.request(`${mediaPath(articleId)}/image`, { method: 'POST', body: upload({ image: file, ...sizes }), schema: mediaSchema })
}

const thumbsSchema = z.object({ pending: z.int(), ids: z.array(z.guid()), next: z.nullable(z.string()) })
export type PendingThumbs = z.infer<typeof thumbsSchema>

/** Which pictures miss a smaller version for the webshop: how many in all and the next portion of article ids. */
export function fetchPendingThumbs(after = '', client: ApiClient = api): Promise<PendingThumbs> {
  const query = after === '' ? '' : `?after=${encodeURIComponent(after)}`
  return client.request(`/api/articles/image-thumbs${query}`, { schema: thumbsSchema })
}

/** Stores the smaller versions of an existing picture; with `hash` the server refuses them when that picture was replaced meanwhile. */
export function uploadSizes(articleId: string, sizes: ShopImages, hash: string | null = null, client: ApiClient = api): Promise<ArticleMediaState> {
  const body = upload(sizes)
  if (hash !== null) body.set('hash', hash)
  return client.request(`${mediaPath(articleId)}/image/thumb`, { method: 'PUT', body, schema: mediaSchema })
}

/** The picture itself with its hash (the ETag), to make its smaller versions from. */
export async function downloadImage(articleId: string, client: ApiClient = api): Promise<{ blob: Blob; hash: string | null }> {
  const { blob, headers } = await client.download(`${mediaPath(articleId)}/image`)
  return { blob, hash: /[0-9a-f]{64}/.exec(headers.get('ETag') ?? '')?.[0] ?? null }
}

export function deleteImage(articleId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${mediaPath(articleId)}/image`, { method: 'DELETE' })
}

export function uploadDocument(articleId: string, file: File, client: ApiClient = api): Promise<ArticleMediaState> {
  return client.request(`${mediaPath(articleId)}/documents`, { method: 'POST', body: upload({ document: file }), schema: mediaSchema })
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

const specsSchema = z.object({
  added: z.array(specDraftSchema),
  skipped: z.int(),
  specifications: z.array(z.object({ name: z.string(), value: z.string() })),
  /** All drafts of the article after this round. */
  drafts: z.array(specDraftSchema),
})
export type SpecsReading = z.infer<typeof specsSchema>

/** Lets the AI of the organisation read specifications from the PDFs of the article; only proven, new names are added. */
export function readSpecs(articleId: string, client: ApiClient = api): Promise<SpecsReading> {
  return client.request(`${mediaPath(articleId)}/documents/specs`, { method: 'POST', schema: specsSchema })
}

/** Looks the specifications up on the internet with the AI of the organisation; only proven, new names are added. */
export function lookupSpecs(articleId: string, client: ApiClient = api): Promise<SpecsReading> {
  return client.request(`${mediaPath(articleId)}/specs/lookup`, { method: 'POST', schema: specsSchema })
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
