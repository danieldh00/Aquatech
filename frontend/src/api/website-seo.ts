import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { PARTS } from './website'
import { checkShape, findingShape } from './website-tips'

/** The SEO tips of the website, the choices for its sitemap and the proposals of AI (Melding: TAK-0635). */
const BASE = '/api/website/seo'

const reportSchema = z.object({
  groups: z.array(z.object({
    ...checkShape,
    pages: z.array(z.object({
      kind: z.enum(PARTS),
      id: z.string(),
      label: z.string(),
      tips: z.array(z.object(findingShape)),
      /** Only for a page without links: whether the sitemap can show it. */
      can_show: z.nullable(z.boolean()),
    })),
  })),
  chosen: z.array(z.object({ id: z.string(), label: z.string(), shown: z.boolean() })),
  total: z.number(),
  without_tips: z.number(),
  /** How many addresses the sitemap has. */
  sitemap: z.number(),
})
export type SeoReport = z.infer<typeof reportSchema>

export function fetchSeo(client: ApiClient = api): Promise<SeoReport> {
  return client.request(BASE, { schema: reportSchema })
}

export type SitemapChoice = 'show' | 'ignore' | 'undo'

export function chooseSitemap(page: string, choice: SitemapChoice, client: ApiClient = api): Promise<void> {
  return client.request(`${BASE}/sitemap/${encodeURIComponent(page)}`, { method: 'POST', body: { choice } })
}

const suggestionSchema = z.object({
  title: z.string(),
  description: z.string(),
  alts: z._default(z.array(z.object({ place: z.string(), number: z.number(), text: z.string() })), []),
  /** A new piece of text, only for the searches of a page. */
  heading: z._default(z.string(), ''),
  paragraphs: z._default(z.array(z.string()), []),
  questions: z.array(z.string()),
  /** A part is left out: it had a number or an address that is not on the page. */
  dropped: z.boolean(),
})
export type SeoSuggestion = z.infer<typeof suggestionSchema>

/** `again` asks for another proposal than the one that is kept. */
export function suggestSeo(kind: string, id: string, again: boolean, client: ApiClient = api): Promise<SeoSuggestion> {
  return client.request(`${BASE}/suggest/${kind}/${encodeURIComponent(id)}`, { method: 'POST', body: { again }, schema: suggestionSchema })
}

export async function suggestAlt(kind: string, id: string, path: string, again: boolean, client: ApiClient = api): Promise<string> {
  return (await client.request(`${BASE}/alt/${kind}/${encodeURIComponent(id)}`, { method: 'POST', body: { path, again }, schema: z.object({ alt: z.string() }) })).alt
}

const searchesSchema = z.object({
  rows: z.array(z.object({
    name: z.string(),
    clicks: z.int(),
    impressions: z.int(),
    position: z.number(),
    /** Google shows another page for it now. */
    elsewhere: z.boolean(),
    /** The words that are not on the page yet. */
    missing: z.array(z.string()),
  })),
  total: z.int(),
  ai: z.boolean(),
  /** The fields that can take a new piece of text. */
  fields: z.array(z.object({ name: z.string(), label: z.string() })),
})
export type PageSearches = z.infer<typeof searchesSchema>

/** What people searched for when Google showed this page. Null when Google is not connected or names none. */
export async function fetchSearches(kind: string, id: string, client: ApiClient = api): Promise<PageSearches | null> {
  return (await client.request(`/api/website/searches/${kind}/${encodeURIComponent(id)}`, { schema: z.object({ searches: z.nullable(searchesSchema) }) })).searches
}

/** A proposal that answers the searches, with `search` first. */
export function suggestForSearches(kind: string, id: string, search: string, again: boolean, client: ApiClient = api): Promise<SeoSuggestion> {
  return client.request(`/api/website/searches/${kind}/${encodeURIComponent(id)}/suggest`, { method: 'POST', body: { search, again }, schema: suggestionSchema })
}
