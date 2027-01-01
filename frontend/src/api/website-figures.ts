import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/** The figures of Google Search Console and Microsoft Clarity about the website (Melding: TAK-0635). */
const BASE = '/api/website/figures'

const found = { clicks: z.int(), impressions: z.int(), position: z.number() }
const rowSchema = z.object({ name: z.string(), ...found })
const queryRowSchema = z.object({ name: z.string(), ...found, page: z.nullable(z.string()) })
export type FoundRow = z.infer<typeof rowSchema>
export type QueryRow = z.infer<typeof queryRowSchema>

/** A page of the website. `key` is its address, as in the rows of Google. */
const pageSchema = z.object({
  key: z.string(),
  label: z.string(),
  /** Null for a page without a form of its own. */
  kind: z.nullable(z.string()),
  id: z.nullable(z.string()),
  /** Null when Google was not asked yet. */
  index: z.nullable(z.object({ indexed: z.boolean(), state: z.string(), crawled: z.nullable(z.string()) })),
})
export type GooglePage = z.infer<typeof pageSchema>

const googleSchema = z.object({
  /** The property at Google, '' without a connection. */
  site: z.string(),
  checked: z.nullable(z.string()),
  error: z.nullable(z.string()),
  pages: z.array(pageSchema),
  report: z.nullable(z.object({
    from: z.string(),
    until: z.string(),
    now: z.object(found),
    before: z.object(found),
    queries: z.array(queryRowSchema),
    pages: z.array(rowSchema),
    sitemaps: z.array(z.object({ path: z.string(), read: z.nullable(z.string()), pending: z.boolean(), errors: z.int(), warnings: z.int() })),
    /** The work area in words, null when every place counts. */
    area: z.nullable(z.string()),
    /** Searches that do not count because of it. */
    outside: z.array(z.string()),
  })),
})
export type GoogleFigures = z.infer<typeof googleSchema>

export function fetchGoogleFigures(client: ApiClient = api): Promise<GoogleFigures> {
  return client.request(`${BASE}/google`, { schema: googleSchema })
}

/** Asks Google for the next few pages; the answer is how many are left. */
export async function checkIndex(client: ApiClient = api): Promise<number> {
  return (await client.request(`${BASE}/google/index`, { method: 'POST', schema: z.object({ left: z.int() }) })).left
}

const clarityRowSchema = z.object({
  /** '' stands for every address outside the sitemap. */
  path: z.string(),
  sessions: z.int(),
  /** The part of the page that was seen, 0 to 1. */
  scroll: z.nullable(z.number()),
  seconds: z.nullable(z.int()),
  dead_clicks: z.int(),
  rage_clicks: z.int(),
  quick_backs: z.int(),
  errors: z.int(),
})
const claritySchema = z.object({
  connected: z.boolean(),
  /** What was wrong last night. */
  error: z.nullable(z.string()),
  /** The project at Clarity, with the recordings. */
  url: z.string(),
  since: z.nullable(z.string()),
  site: z.nullable(clarityRowSchema),
  pages: z.array(clarityRowSchema),
})
export type ClarityFigures = z.infer<typeof claritySchema>

export function fetchClarityFigures(days: string, client: ApiClient = api): Promise<ClarityFigures> {
  return client.request(`${BASE}/clarity?days=${encodeURIComponent(days)}`, { schema: claritySchema })
}
