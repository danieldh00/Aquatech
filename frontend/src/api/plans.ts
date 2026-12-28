import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { record } from './record'

/**
 * Client for the plans of the Beregeningsplanner (/api/plans, ADR 0076). The answers keep the shape of the old API,
 * because the planner screen is the old planner code. Right `plannen` (own plans), `plannen.alle` (all plans),
 * `plannen.goedkeuren` (approve) and `beheer` (deleted plans, timeline, purge).
 */

export const REVIEW_STATUSES = [
  { value: 'concept', label: 'Concept' },
  { value: 'ter_controle', label: 'Ter controle' },
  { value: 'goedgekeurd', label: 'Goedgekeurd' },
] as const
export type ReviewStatus = (typeof REVIEW_STATUSES)[number]['value']

export const reviewSchema = z.object({
  status: z.enum(['concept', 'ter_controle', 'goedgekeurd']),
  question: z.string(),
  requestedAt: z.nullable(z.string()),
  reviewedAt: z.nullable(z.string()),
  reviewedBy: z.nullable(z.string()),
  /** '' (planner), 'account', 'ai', 'tekening' (without account) or 'import'. */
  via: z.string(),
})
export type PlanReview = z.infer<typeof reviewSchema>

export const summarySchema = z.object({
  areas: z.int(),
  totalM2: z.number(),
  m2ByType: record(z.number()),
  sprinklers: z.int(),
  zones: z.int(),
  elements: z.int(),
})
export type PlanSummary = z.infer<typeof summarySchema>

export const planRowSchema = z.object({
  id: z.guid(),
  title: z.string(),
  customer: z.string(),
  address: z.string(),
  createdAt: z.nullable(z.string()),
  updatedAt: z.nullable(z.string()),
  /** Goes up with every change of the drawing. */
  revision: z.int(),
  owner: z.nullable(z.object({ id: z.guid(), displayName: z.string() })),
  review: reviewSchema,
  summary: summarySchema,
  deletedAt: z.nullable(z.string()),
  archivedAt: z.nullable(z.string()),
  historyCount: z.optional(z.int()),
})
export type PlanRow = z.infer<typeof planRowSchema>

const listSchema = z.object({ items: z.array(planRowSchema), truncated: z.boolean() })
export type PlanList = z.infer<typeof listSchema>
const reviewAnswerSchema = z.object({ review: reviewSchema })

export const historyEntrySchema = z.object({
  id: z.guid(),
  action: z.string(),
  title: z.string(),
  user: z.nullable(z.object({ id: z.guid(), displayName: z.string() })),
  summary: z.object({ areas: z.optional(z.int()), sprinklers: z.optional(z.int()) }),
  hasSnapshot: z.boolean(),
  createdAt: z.nullable(z.string()),
  updatedAt: z.nullable(z.string()),
})
export type HistoryEntry = z.infer<typeof historyEntrySchema>
const historySchema = z.object({ items: z.array(historyEntrySchema) })
const snapshotSchema = z.object({ data: record(z.unknown()) })
const detailSchema = z.object({ id: z.guid(), title: z.string(), data: record(z.unknown()) })

export const HISTORY_ACTIONS: Readonly<Record<string, string>> = {
  aangemaakt: 'Aangemaakt',
  bijgewerkt: 'Bijgewerkt',
  verwijderd: 'Verwijderd',
  ter_controle: 'Ter controle',
  goedgekeurd: 'Goedgekeurd',
  heropend: 'Goedkeuring ingetrokken',
  ingediend: 'Ingediend zonder account',
}

export type ArchiveMode = 'verberg' | 'alleen' | 'alles'

export interface PlanQuery {
  /** All plans of the organisation (needs plannen.alle); otherwise the own plans. */
  all: boolean
  review?: ReviewStatus | ''
  archive?: ArchiveMode
  /** Also deleted plans (only for beheer). */
  deleted?: boolean
}

function listPath(query: PlanQuery): string {
  const params = new URLSearchParams()
  if (query.all) params.set('all', '1')
  if (query.review) params.set('review', query.review)
  if (query.archive && query.archive !== 'verberg') params.set('archief', query.archive)
  if (query.deleted) params.set('deleted', '1')
  const text = params.toString()
  return text === '' ? '/api/plans' : `/api/plans?${text}`
}

/** The plans with `truncated` when the server left older plans out (more than 2000). */
export async function fetchPlans(query: PlanQuery, client: ApiClient = api): Promise<PlanList> {
  return client.request(listPath(query), { schema: listSchema })
}

/** One plan with its drawing (for a copy). */
export function fetchPlan(id: string, client: ApiClient = api): Promise<z.infer<typeof detailSchema>> {
  return client.request(`/api/plans/${encodeURIComponent(id)}`, { schema: detailSchema })
}

/** Approves the plan or takes the approval back; the server refuses when the plan changed after `revision` (409 plan_changed). */
export async function reviewPlan(plan: Pick<PlanRow, 'id' | 'revision'>, approve: boolean, client: ApiClient = api): Promise<PlanReview> {
  return (await client.request(`/api/plans/${encodeURIComponent(plan.id)}/review`, {
    method: 'POST', body: { action: approve ? 'approve' : 'reopen', revision: plan.revision }, schema: reviewAnswerSchema,
  })).review
}

export async function fetchPlanHistory(id: string, client: ApiClient = api): Promise<HistoryEntry[]> {
  return (await client.request(`/api/plans/${encodeURIComponent(id)}/history`, { schema: historySchema })).items
}

/** The drawing at one step of the timeline. */
export async function fetchPlanSnapshot(id: string, entryId: string, client: ApiClient = api): Promise<Record<string, unknown>> {
  return (await client.request(`/api/plans/${encodeURIComponent(id)}/history/${encodeURIComponent(entryId)}`, { schema: snapshotSchema })).data
}

/** Removes a plan for good, with the copies in its timeline (AVG). */
export function purgePlan(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/plans/${encodeURIComponent(id)}/purge`, { method: 'DELETE' })
}

/** sessionStorage key the planner reads when it opens with ?copy=1 (same as the old planner). */
export const COPY_STORAGE_KEY = 'aquatech-open-copy'

/** Address of the planner for a plan, or for a copy. Until the planner screen is converted this is the old planner. */
export function plannerUrl(planId: string | null): string {
  return planId === null ? '/app/beregening/?copy=1' : `/app/beregening/?plan=${encodeURIComponent(planId)}`
}

/** First data of the Plannenoverzicht: the plans of the organisation when the user may see them, else the own plans. */
export const plansPreload = preloaded(() => fetchPlans({ all: true }))
