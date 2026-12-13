import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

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
})

const documentSchema = z.object({
  id: z.uuid(),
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

function upload(file: File): FormData {
  const body = new FormData()
  body.set('file', file)
  return body
}

/** The address of the picture of an article; `hash` makes the browser fetch a replaced picture again. */
export function imageUrl(articleId: string, hash: string): string {
  return `${mediaPath(articleId)}/image?v=${encodeURIComponent(hash)}`
}

export function fetchMedia(articleId: string, client: ApiClient = api): Promise<ArticleMediaState> {
  return client.request(`${mediaPath(articleId)}/media`, { schema: mediaSchema })
}

export function uploadImage(articleId: string, file: File, client: ApiClient = api): Promise<ArticleMediaState> {
  return client.request(`${mediaPath(articleId)}/image`, { method: 'POST', body: upload(file), schema: mediaSchema })
}

export function deleteImage(articleId: string, client: ApiClient = api): Promise<void> {
  return client.request(`${mediaPath(articleId)}/image`, { method: 'DELETE' })
}

export function uploadDocument(articleId: string, file: File, client: ApiClient = api): Promise<ArticleMediaState> {
  return client.request(`${mediaPath(articleId)}/documents`, { method: 'POST', body: upload(file), schema: mediaSchema })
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
  added: z.array(z.object({ name: z.string(), value: z.string() })),
  skipped: z.int(),
  specifications: z.array(z.object({ name: z.string(), value: z.string() })),
})
export type SpecsReading = z.infer<typeof specsSchema>

/** Lets the AI of the organisation read specifications from the PDFs of the article; only proven, new names are added. */
export function readSpecs(articleId: string, client: ApiClient = api): Promise<SpecsReading> {
  return client.request(`${mediaPath(articleId)}/documents/specs`, { method: 'POST', schema: specsSchema })
}
