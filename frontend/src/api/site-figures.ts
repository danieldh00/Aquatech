import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/** The figures the website Aquatechservice sends (Melding: TAK-0628, ADR 0195). The website counts; null is "not counted". */
const totalsSchema = z.object({ requests: z.nullable(z.int()), visits: z.nullable(z.int()), views: z.nullable(z.int()) })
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
  contact: z.object({ phone: z.int(), whatsapp: z.int() }),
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
  visits: z.nullable(z.object({ sent_at: z.nullable(z.string()), figures: z.object({ 7: visitsSchema, 28: visitsSchema, 91: visitsSchema, 364: visitsSchema }) })),
  search: z.nullable(z.object({ sent_at: z.nullable(z.string()), figures: searchSchema })),
})
export type SiteFigures = z.infer<typeof figuresSchema>

export function fetchSiteFigures(client: ApiClient = api): Promise<SiteFigures> {
  return client.request('/api/site-figures', { schema: figuresSchema })
}
