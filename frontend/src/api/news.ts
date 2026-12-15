import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * Client for the page Nieuws (/api/news). Every signed-in user reads; placing, changing and removing needs the
 * right `nieuws`. Customers only get messages for everyone (the server filters).
 */

/** medewerkers: only staff; iedereen: staff and customers. */
export const audienceSchema = z.enum(['medewerkers', 'iedereen'])
export type Audience = z.infer<typeof audienceSchema>

export const newsItemSchema = z.object({
  id: z.guid(),
  title: z.string(),
  body: z.string(),
  audience: audienceSchema,
  pinned: z.boolean(),
  author_name: z.string(),
  published_at: z.string(),
  updated_at: z.nullable(z.string()),
  /** Published after the reader's previous visit, and not by the reader. */
  is_new: z.boolean(),
})
export type NewsItem = z.infer<typeof newsItemSchema>

/** One version of the log "Wat is nieuw in de app", with only the items this reader may see. */
export const releaseSchema = z.object({
  version: z.string(),
  date: z.string(),
  title: z.string(),
  items: z.array(z.object({ text: z.string() })),
})
export type Release = z.infer<typeof releaseSchema>

const newsPageSchema = z.object({
  data: z.array(newsItemSchema),
  /** The version log, newest first. */
  releases: z.array(releaseSchema),
  /** The newest version the reader saw at the previous visit; null = never looked. */
  seen_release: z.nullable(z.string()),
  /** Number of new messages and versions, also beyond the list. */
  unread: z.int().check(z.nonnegative()),
  seen_at: z.string(),
  can_post: z.boolean(),
})
export type NewsPage = z.infer<typeof newsPageSchema>

const savedSchema = z.object({ data: newsItemSchema })
const createdSchema = z.object({
  data: newsItemSchema,
  /** Number of colleagues the message was mailed to; null when no mail was asked for. */
  mailed: z.nullable(z.int().check(z.nonnegative())),
})
export type CreatedNews = z.infer<typeof createdSchema>

const seenSchema = z.object({ unread: z.int().check(z.nonnegative()) })

export interface NewsInput {
  title: string
  body: string
  audience: Audience
  pinned: boolean
}

export function fetchNews(client: ApiClient = api): Promise<NewsPage> {
  return client.request('/api/news', { schema: newsPageSchema })
}

/** Places a message; with `mail` it also goes by e-mail to the colleagues (never to customers). */
export function createNews(input: NewsInput & { mail: boolean }, client: ApiClient = api): Promise<CreatedNews> {
  return client.request('/api/news', { method: 'POST', body: input, schema: createdSchema })
}

export async function updateNews(id: string, input: NewsInput, client: ApiClient = api): Promise<NewsItem> {
  return (await client.request(`/api/news/${encodeURIComponent(id)}`, { method: 'PUT', body: input, schema: savedSchema })).data
}

export function deleteNews(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/news/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

/** Everything up to now counts as seen. */
export async function markNewsSeen(client: ApiClient = api): Promise<number> {
  return (await client.request('/api/news/seen', { method: 'POST', schema: seenSchema })).unread
}

/** First data of the Nieuws screen. */
export const newsPreload = preloaded(() => fetchNews())
