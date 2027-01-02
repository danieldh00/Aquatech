import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { record } from './record'

/** A page of the website in the page builder (Melding: TAK-0635, ADR 0196). */
const text = z.nullable(z.string())
const stateFields = { version: z.nullable(z.int()), live: z.boolean(), has_draft: z.boolean(), can_revert: z.boolean(), published_at: text }
const block = record(z.unknown())
/** `blocks` only when the answer replaces what is on the screen. */
const stateSchema = z.object({ ...stateFields, blocks: z.optional(z.array(block)) })
export type LayoutState = z.infer<typeof stateSchema>

const tiles = z.array(z.object({ path: z.string(), image: z.string(), title: z.string() }))
const links = z.array(z.object({ path: z.string(), label: z.string() }))

const builderSchema = z.object({
  id: z.string(),
  title: z.string(),
  address: text,
  /** Where visitors see the website; null when this Hub does not show it. */
  site: text,
  is_draft: z.boolean(),
  state: stateSchema,
  pages: z.array(z.object({ id: z.string(), name: z.string(), address: text })),
  lists: z.object({
    services: tiles,
    projects: tiles,
    reviews: z.array(z.object({ text: z.string(), author: z.string() })),
    steps: z.array(z.object({ title: z.string(), text: z.string() })),
    locations: z.array(z.object({ path: z.string(), title: z.string(), text: z.string() })),
  }),
  footer: z.object({
    company: z.object({
      phone: z.string(), tel: z.string(), email: z.string(), street: z.string(), postcode: z.string(), city: z.string(), kvk: z.string(),
      social: z.array(z.object({ icon: z.string(), name: z.string(), url: z.string() })),
      pages: links,
      documents: links,
    }),
    services: links,
    locations: links,
  }),
  styles: z.array(z.string()),
})
export type SitePageBuilder = z.infer<typeof builderSchema>
export type SiteLists = SitePageBuilder['lists']

export type BuilderAction = 'publish' | 'discard' | 'revert' | 'off'

const url = (id: string, rest = ''): string => `/api/website/builder/${encodeURIComponent(id)}${rest}`

export function fetchSitePage(id: string, client: ApiClient = api): Promise<SitePageBuilder> {
  return client.request(url(id), { schema: builderSchema })
}

export function fetchLayoutState(id: string, client: ApiClient = api): Promise<LayoutState> {
  return client.request(url(id, '/state'), { schema: stateSchema })
}

/** `seen` is the version this screen knows; left out: save over a newer one too. */
export function saveLayout(id: string, blocks: unknown, seen: number | null | undefined, client: ApiClient = api): Promise<LayoutState> {
  return client.request(url(id), { method: 'PUT', body: { blocks, seen }, schema: stateSchema })
}

export function runLayoutAction(id: string, action: BuilderAction, seen: number | null, client: ApiClient = api): Promise<LayoutState> {
  return client.request(url(id, `/${action}`), { method: 'POST', body: { seen }, schema: stateSchema })
}
