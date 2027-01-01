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
  alts: z.array(z.object({ place: z.string(), number: z.number(), text: z.string() })),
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
