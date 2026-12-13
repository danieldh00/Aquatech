import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/** Aanvragen (Beheer): the timeline of all plans, with filters and an Excel export, read only. */

const requestSchema = z.object({
  id: z.string(),
  plan_id: z.string(),
  action: z.string(),
  title: z.string(),
  customer: z.string(),
  address: z.string(),
  user: z.nullable(z.object({ id: z.string(), displayName: z.string() })),
  summary: z.object({
    areas: z.optional(z.int()),
    totalM2: z.optional(z.number()),
    sprinklers: z.optional(z.int()),
    zones: z.optional(z.int()),
  }),
  has_snapshot: z.boolean(),
  plan_deleted: z.boolean(),
  created_at: z.nullable(z.string()),
  updated_at: z.nullable(z.string()),
})
export type PlanRequest = z.infer<typeof requestSchema>

const pageSchema = z.object({
  data: z.array(requestSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type PlanRequestPage = z.infer<typeof pageSchema>

export interface PlanRequestFilters {
  action: string
  user: string
  from: string
  to: string
  q: string
}

export const emptyPlanRequestFilters: PlanRequestFilters = { action: '', user: '', from: '', to: '', q: '' }

function params(filters: PlanRequestFilters): URLSearchParams {
  const query = new URLSearchParams()
  for (const [key, value] of Object.entries(filters)) {
    if (value.trim() !== '') query.set(key, value.trim())
  }
  return query
}

export function planRequestsPath(filters: PlanRequestFilters, page: number, perPage: number): string {
  const query = params(filters)
  query.set('page', String(page))
  query.set('per_page', String(perPage))
  return `/api/admin/plan-requests?${query.toString()}`
}

export function fetchPlanRequests(filters: PlanRequestFilters, page: number, perPage: number, client: ApiClient = api): Promise<PlanRequestPage> {
  return client.request(planRequestsPath(filters, page, perPage), { schema: pageSchema })
}

export function downloadPlanRequests(filters: PlanRequestFilters, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  const query = params(filters).toString()
  return client.download(`/api/admin/plan-requests.xlsx${query === '' ? '' : `?${query}`}`)
}
