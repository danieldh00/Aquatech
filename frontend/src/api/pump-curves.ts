import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the block "Pompcurve" of an article (Melding: TAK-0637): the measuring points per article or sub-article, only
 * when its category has the switch on, and the proposals that the AI reads from the PDFs.
 */

/** Flow in m³ per hour, head in metres. */
const pointSchema = z.object({ flow: z.number(), head: z.number() })
export type PumpPoint = z.infer<typeof pointSchema>

/**
 * `note`: why somebody has to look at the points that were filled in by themselves, or why there are none; the shop shows
 * them only after a save. `pending`: the PDF of the main product is being read for this one (Melding: TAK-0668).
 */
const curvesSchema = z.object({
  on: z.boolean(),
  rows: z.array(z.object({ id: z.guid(), code: z.string(), name: z.string(), label: z.string(), points: z.array(pointSchema), note: z.string(), pending: z.boolean() })),
})
export type PumpCurves = z.infer<typeof curvesSchema>

const proposalSchema = z.object({
  article: z.guid(),
  /** `row_unknown`: the PDF has curves, but not clear which one belongs to this article. */
  status: z.enum(['found', 'row_unknown']),
  points: z.array(pointSchema),
  source: z.string(),
  row: z.string(),
  /** Why the points need a look; empty when they are sure. */
  doubt: z.string(),
})
export type PumpCurveProposal = z.infer<typeof proposalSchema>

const pathOf = (articleId: string, rest: string): string => `/api/articles/${encodeURIComponent(articleId)}/${rest}`

export function fetchPumpCurves(articleId: string, client: ApiClient = api): Promise<PumpCurves> {
  return client.request(pathOf(articleId, 'pump-curves'), { schema: curvesSchema })
}

/** Saves all points of the given articles (decimal text, empty list removes them); returns the block again. */
export function savePumpCurves(articleId: string, curves: Record<string, { flow: string; head: string }[]>, client: ApiClient = api): Promise<PumpCurves> {
  return client.request(pathOf(articleId, 'pump-curves'), { method: 'PUT', body: { curves }, schema: curvesSchema })
}

/** Lets the AI of the organisation read points from the PDFs, for at most 25 articles. Nothing is stored. */
export async function readPumpCurves(articleId: string, articles: string[], client: ApiClient = api): Promise<PumpCurveProposal[]> {
  return (await client.request(pathOf(articleId, 'documents/pump-curves'), { method: 'POST', body: { articles }, schema: z.object({ proposals: z.array(proposalSchema) }) })).proposals
}
