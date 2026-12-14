import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { record } from './record'

/** Auditlog (Beheer > Toegang & beveiliging > Auditlog): security events of the organisation, read only. */

const auditEntrySchema = z.object({
  id: z.string(),
  event: z.string(),
  user: z.nullable(z.string()),
  ip_address: z.nullable(z.string()),
  context: z.nullable(record(z.nullable(z.union([z.string(), z.number(), z.boolean()])))),
  occurred_at: z.string(),
})
export type AuditEntry = z.infer<typeof auditEntrySchema>

const auditPageSchema = z.object({
  data: z.array(auditEntrySchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type AuditPage = z.infer<typeof auditPageSchema>

export function auditPath(search: string, page: number, perPage: number): string {
  const params = new URLSearchParams()
  const term = search.trim()
  if (term !== '') params.set('q', term)
  params.set('page', String(page))
  params.set('per_page', String(perPage))
  return `/api/admin/audit?${params.toString()}`
}

export function fetchAudit(search: string, page: number, perPage: number, client: ApiClient = api): Promise<AuditPage> {
  return client.request(auditPath(search, page, perPage), { schema: auditPageSchema })
}
