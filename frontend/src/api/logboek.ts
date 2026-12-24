import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/** Logboek (Beheer > Systeem > Logboeken): errors, slow requests, failed jobs and monitoring lines, read only. */

export const LOG_LEVELS = [
  { value: 'info', label: 'Info' },
  { value: 'warn', label: 'Waarschuwing' },
  { value: 'error', label: 'Fout' },
] as const

export const LOG_SOURCES = [
  { value: 'fout', label: 'Fouten' },
  { value: 'traag', label: 'Trage verzoeken' },
  { value: 'taak', label: 'Achtergrondtaken' },
  { value: 'bewaking', label: 'Bewaking' },
] as const

const logLineSchema = z.object({
  id: z.string(),
  logged_at: z.string(),
  level: z.string(),
  source: z.string(),
  message: z.string(),
  error_id: z.nullable(z.string()),
  request_id: z.nullable(z.string()),
  duration_ms: z.nullable(z.int()),
})
export type LogLine = z.infer<typeof logLineSchema>

const logPageSchema = z.object({
  data: z.array(logLineSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type LogPage = z.infer<typeof logPageSchema>

export interface LogFilters {
  level: string
  source: string
  from: string
  to: string
  q: string
}

export const emptyLogFilters: LogFilters = { level: '', source: '', from: '', to: '', q: '' }

function params(filters: LogFilters): URLSearchParams {
  const query = new URLSearchParams()
  for (const [key, value] of Object.entries(filters)) {
    if (value.trim() !== '') query.set(key, value.trim())
  }
  return query
}

export function logPath(filters: LogFilters, page: number, perPage: number): string {
  const query = params(filters)
  query.set('page', String(page))
  query.set('per_page', String(perPage))
  return `/api/admin/logs?${query.toString()}`
}

export function fetchLog(filters: LogFilters, page: number, perPage: number, client: ApiClient = api): Promise<LogPage> {
  return client.request(logPath(filters, page, perPage), { schema: logPageSchema })
}

export function downloadLog(filters: LogFilters, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  const query = params(filters).toString()
  return client.download(`/api/admin/logs.xlsx${query === '' ? '' : `?${query}`}`)
}
