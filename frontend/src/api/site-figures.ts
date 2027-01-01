import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * The figures of aquatechservice.nl. This Hub counts them when it shows the website (`here`, ADR 0196); until then the website sends them
 * (ADR 0195). Null is "not counted".
 */
const totalsSchema = z.object({ requests: z.nullable(z.int()), visits: z.nullable(z.int()), views: z.nullable(z.int()) })
const dayFields = { since: z.nullable(z.string()) }
const clickFields = { phone: z.int(), whatsapp: z.int() }
const answerFields = { shown: z.int(), agreed: z.int(), refused: z.int() }
const named = { from: z.string(), until: z.string() }
const visitsSchema = z.object({
  from: z.string(),
  until: z.string(),
  /** The first day the website counted visits. */
  since: z.nullable(z.string()),
  now: totalsSchema,
  before: z.nullable(totalsSchema),
  bars: z.array(z.object({ from: z.string(), until: z.string(), requests: z.nullable(z.int()), visits: z.nullable(z.int()) })),
  pages: z.array(z.object({ path: z.string(), views: z.int(), visits: z.int() })),
  sources: z.array(z.object({ label: z.string(), visits: z.int(), requests: z.int() })),
  contact: z.object(clickFields),
  /** The next three only when this Hub counts. Aanvragen per visit, 0 to 1. */
  rate: z.optional(z.nullable(z.number())),
  clicks: z.optional(z.object({ ...dayFields, now: z.object(clickFields), before: z.nullable(z.object(clickFields)), bars: z.array(z.object({ ...named, ...clickFields })) })),
  cookies: z.optional(z.object({ ...dayFields, now: z.object(answerFields), before: z.nullable(z.object(answerFields)), bars: z.array(z.object({ ...named, ...answerFields })) })),
})
export type VisitFigures = z.infer<typeof visitsSchema>

const foundFields = { clicks: z.int(), impressions: z.int(), position: z.number() }
const foundSchema = z.object(foundFields)
const foundRowSchema = z.object({ name: z.string(), ...foundFields })
const searchSchema = z.object({
  from: z.string(),
  until: z.string(),
  now: foundSchema,
  before: foundSchema,
  queries: z.array(foundRowSchema),
  pages: z.array(foundRowSchema),
})

export const PERIODS = ['7', '28', '91', '364'] as const
export type Period = (typeof PERIODS)[number]

const figuresSchema = z.object({
  /** Whether this Hub shows the website and counts itself. */
  here: z.boolean(),
  visits: z.nullable(z.object({ sent_at: z.nullable(z.string()), figures: z.object({ 7: visitsSchema, 28: visitsSchema, 91: visitsSchema, 364: visitsSchema }) })),
  search: z.nullable(z.object({ sent_at: z.nullable(z.string()), figures: searchSchema })),
})
export type SiteFigures = z.infer<typeof figuresSchema>

export function fetchSiteFigures(client: ApiClient = api): Promise<SiteFigures> {
  return client.request('/api/site-figures', { schema: figuresSchema })
}
