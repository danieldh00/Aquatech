import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * Bewaking (ADR 0116): Beheer > Systeem > Bewaking. The checks and their last outcome, the open incidents, the
 * history and the settings (recipients, webhook, heartbeat, reminders, muted checks, thresholds). Webhook and
 * heartbeat only go to the hosts the server lists (`webhook_hosts`, `heartbeat_hosts`).
 */

const thresholdsSchema = z.object({
  backup_max_hours: z.int(),
  disk_min_free_pct: z.int(),
  disk_min_free_mb: z.int(),
  errors_per_hour: z.int(),
  db_slow_ms: z.int(),
  queue_max_minutes: z.int(),
})
export type Thresholds = z.infer<typeof thresholdsSchema>

const configSchema = z.object({
  enabled: z.boolean(),
  recipients: z.array(z.string()),
  webhook_url: z.string(),
  heartbeat_url: z.string(),
  notify_recovery: z.boolean(),
  reminder_hours: z.int(),
  muted: z.array(z.string()),
  thresholds: thresholdsSchema,
})
export type MonitoringConfig = z.infer<typeof configSchema>

const checkSchema = z.object({
  key: z.string(),
  title: z.string(),
  /** `ok`, `open`, `overgeslagen` (nothing to check) or `onbekend` (not run yet). */
  status: z.string(),
  severity: z.string(),
  message: z.string(),
  last_run_at: z.string(),
  muted: z.boolean(),
  interval_minutes: z.int(),
})
export type MonitoringCheck = z.infer<typeof checkSchema>

const incidentSchema = z.object({
  id: z.string(),
  key: z.string(),
  severity: z.string(),
  state: z.string(),
  title: z.string(),
  message: z.string(),
  first_at: z.string(),
  last_at: z.string(),
  resolved_at: z.string(),
  occurrences: z.int(),
  notified_at: z.string(),
  notify_error: z.string(),
})
export type Incident = z.infer<typeof incidentSchema>

const pageSchema = z.object({ incidents: z.array(incidentSchema), next: z.nullable(z.string()) })
export type IncidentPage = z.infer<typeof pageSchema>

const overviewSchema = z.object({
  config: configSchema,
  mail_configured: z.boolean(),
  webhook_hosts: z.array(z.string()),
  heartbeat_hosts: z.array(z.string()),
  last_round_at: z.string(),
  round_stale: z.boolean(),
  heartbeat: z.nullable(z.object({ ok: z.boolean(), failed: z.boolean(), message: z.string(), at: z.string() })),
  open: z.object({ fout: z.int(), waarschuwing: z.int() }),
  checks: z.array(checkSchema),
  open_incidents: z.array(incidentSchema),
  history: pageSchema,
})
export type MonitoringOverview = z.infer<typeof overviewSchema>

const outcomeSchema = z.object({ ok: z.boolean(), message: z.string(), skipped: z.boolean() })
const testSchema = z.object({ mail: outcomeSchema, webhook: outcomeSchema, heartbeat: outcomeSchema })
export type TestResult = z.infer<typeof testSchema>

export function fetchMonitoring(client: ApiClient = api): Promise<MonitoringOverview> {
  return client.request('/api/admin/monitoring', { schema: overviewSchema })
}

export function saveMonitoring(input: MonitoringConfig, client: ApiClient = api): Promise<MonitoringOverview> {
  return client.request('/api/admin/monitoring/config', { method: 'PUT', body: input, schema: overviewSchema })
}

export function runMonitoring(client: ApiClient = api): Promise<MonitoringOverview> {
  return client.request('/api/admin/monitoring/run', { method: 'POST', schema: overviewSchema })
}

export function sendTestNotice(client: ApiClient = api): Promise<TestResult> {
  return client.request('/api/admin/monitoring/test', { method: 'POST', schema: testSchema })
}

export function fetchIncidents(state: string, before: string | null, client: ApiClient = api): Promise<IncidentPage> {
  const query = new URLSearchParams()
  if (state !== '') query.set('state', state)
  if (before !== null) query.set('before', before)
  const suffix = query.toString()
  return client.request(`/api/admin/monitoring/incidents${suffix === '' ? '' : `?${suffix}`}`, { schema: pageSchema })
}

export function downloadIncidents(client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/admin/monitoring/incidents.xlsx')
}

export const monitoringPreload = preloaded(() => fetchMonitoring())

/** Health API token (Melding: TAK-0314): only whether one is set and since when; the token comes back once, when made. */
const healthTokenSchema = z.object({ set: z.boolean(), set_at: z.nullable(z.string()) })
export type HealthTokenStatus = z.infer<typeof healthTokenSchema>
const newHealthTokenSchema = z.object({ token: z.string(), set: z.boolean(), set_at: z.nullable(z.string()) })

export function fetchHealthToken(client: ApiClient = api): Promise<HealthTokenStatus> {
  return client.request('/api/admin/health-token', { schema: healthTokenSchema })
}

export function createHealthToken(client: ApiClient = api): Promise<z.infer<typeof newHealthTokenSchema>> {
  return client.request('/api/admin/health-token', { method: 'POST', schema: newHealthTokenSchema })
}
