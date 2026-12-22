import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Nacalculatie per work order (ADR 0170): planned against used, with cost, revenue and margin. Amounts in cents excl. VAT,
 * quantities in hundredths. Only for the administrator (`gegevens.nacalculatie`). Making it final books the material
 * off stock. The server computes every figure; `previewCosting` does that for lines that are not saved yet.
 */

const costsSchema = z.object({ materials_cents: z.int(), labour_cents: z.int(), other_cents: z.int(), total_cents: z.int() })

const lineSchema = z.object({
  key: z.string(),
  kind: z.enum(['materiaal', 'uren', 'overig']),
  origin: z.enum(['opdracht', 'registratie', 'meerwerk', 'handmatig']),
  article_id: z.nullable(z.guid()),
  code: z.string(),
  description: z.string(),
  unit: z.string(),
  planned_hundredths: z.int(),
  actual_hundredths: z.int(),
  unit_cost_cents: z.nullable(z.int()),
  edited: z.boolean(),
  cost_cents: z.nullable(z.int()),
})
export type CostingLine = z.infer<typeof lineSchema>
export type CostingKind = CostingLine['kind']

export const costingSchema = z.object({
  work_order: z.object({ id: z.guid(), number: z.string(), title: z.string() }),
  status: z.enum(['concept', 'definitief']),
  revision: z.int(),
  /** What the lines were filled from; sent back so the server refuses lines of an outdated screen. */
  basis: z.string(),
  finalized_at: z.nullable(z.string()),
  finalized_by: z.string(),
  /** What must happen before it can be made final. */
  blockers: z.array(z.string()),
  lines: z.array(lineSchema),
  planned: costsSchema,
  cost: z.extend(costsSchema, { complete: z.boolean() }),
  invoiced: z.object({ amount_cents: z.int(), count: z.int(), concepts: z.int(), numbers: z.array(z.string()) }),
  revenue_cents: z.int(),
  revenue_source: z.string(),
  margin_cents: z.int(),
  margin_bp: z.nullable(z.int()),
  warnings: z.array(z.string()),
  /** What making it final would put back in stock, because the work order booked too much off in the past. */
  returns: z.array(z.object({
    article_id: z.guid(),
    code: z.string(),
    name: z.string(),
    unit: z.string(),
    quantity_hundredths: z.int(),
    /** The stock was corrected or counted since, so it is probably right already. */
    corrected: z.boolean(),
  })),
})
export type Costing = z.infer<typeof costingSchema>

/** A line as the screen sends it; a line that is left out was not used. A new line has a key that starts with `m:`. */
export interface CostingLineInput {
  key: string
  kind: CostingKind
  article_id: string | null
  description: string
  unit: string
  actual_hundredths: number
  unit_cost_cents: number | null
}

export const REVENUE_SOURCES: Record<string, string> = {
  factuur: 'gefactureerd',
  offerte: 'volgens offerte',
  bestelling: 'volgens bestelling',
  schatting: 'volgens werkorder',
}

const base = (workOrderId: string): string => `/api/workorders/${encodeURIComponent(workOrderId)}/costing`

export function fetchCosting(workOrderId: string, client: ApiClient = api): Promise<Costing> {
  return client.request(base(workOrderId), { schema: costingSchema })
}

/** The figures with these lines, nothing is saved. */
export function previewCosting(workOrderId: string, basis: string, lines: CostingLineInput[], client: ApiClient = api): Promise<Costing> {
  return client.request(`${base(workOrderId)}/preview`, { method: 'POST', body: { basis, lines }, schema: costingSchema })
}

export function saveCosting(workOrderId: string, from: Pick<Costing, 'revision' | 'basis'>, lines: CostingLineInput[], client: ApiClient = api): Promise<Costing> {
  return client.request(base(workOrderId), { method: 'PUT', body: { revision: from.revision, basis: from.basis, lines }, schema: costingSchema })
}

export function finalizeCosting(workOrderId: string, from: Pick<Costing, 'revision' | 'basis'>, lines: CostingLineInput[], returns: { article_id: string; book: boolean }[], client: ApiClient = api): Promise<Costing> {
  return client.request(`${base(workOrderId)}/finalize`, { method: 'POST', body: { revision: from.revision, basis: from.basis, lines, returns }, schema: costingSchema })
}

export function downloadCosting(workOrderId: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`${base(workOrderId)}.xlsx`)
}

/** Basis points as Dutch text: 3490 → "34,9%"; a dash when there is no revenue to compare with. */
export function formatMargin(basisPoints: number | null): string {
  return basisPoints === null ? '–' : `${new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 1 }).format(basisPoints / 100)}%`
}
