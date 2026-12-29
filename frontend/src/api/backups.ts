import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { hostSchema } from './backupRestore'
import { api, type ApiClient } from './http'

/**
 * Back-ups (ADR 0114, 0115): the server dumps read-only (Beheer > Systeem > Back-ups), the copy to Google Drive
 * (Beheer > Koppelingen > Google Drive) and the scheduled check of that copy. The client secret and the refresh
 * token never come back; the API only says whether they are set.
 */

const serverBackupSchema = z.object({
  name: z.string(),
  schema: z.string(),
  made_at: z.string(),
  size: z.int(),
  hmac: z.boolean(),
})
export type ServerBackup = z.infer<typeof serverBackupSchema>

const checkFileSchema = z.object({
  name: z.string(),
  size: z.int(),
  drive_size: z.int(),
  local: z.boolean(),
  match: z.nullable(z.boolean()),
  message: z.string(),
})

const checkRunSchema = z.object({
  /** `bezig` while the check runs; then `geslaagd`, `waarschuwing` or `mislukt`. */
  state: z.string(),
  trigger: z.string(),
  started_at: z.string(),
  finished_at: z.string(),
  files: z.array(checkFileSchema),
  message: z.string(),
})
export type CheckRun = z.infer<typeof checkRunSchema>

const checkSchema = z.object({
  enabled: z.boolean(),
  /** 0 = Sunday … 6 = Saturday. */
  day: z.int(),
  time: z.string(),
  next_at: z.nullable(z.string()),
  runs: z.array(checkRunSchema),
})
export type BackupCheck = z.infer<typeof checkSchema>

const restoreTestSchema = z.object({
  /** `bezig` while the server task runs; then `geslaagd`, `waarschuwing`, `mislukt` or `overgeslagen` (too little memory). */
  state: z.string(),
  /** `gepland` or `handmatig` (ADR 0156). */
  trigger: z.optional(z.string()),
  /** `keten` (physical chain) or `dump` (fallback while there is no chain). */
  kind: z.optional(z.string()),
  /** Blank to healthy, including restoring the database. */
  total_seconds: z.optional(z.int()),
  steps: z.optional(z.array(z.object({ name: z.string(), seconds: z.int(), ok: z.boolean() }))),
  started_at: z.string(),
  finished_at: z.string(),
  backup_name: z.string(),
  backup_at: z.string(),
  message: z.string(),
  checks: z.array(z.object({ name: z.string(), ok: z.boolean() })),
  tables: z.object({ backup: z.int(), production: z.int() }),
  migrations: z.object({ backup: z.int(), production: z.int() }),
})
export type RestoreTestRun = z.infer<typeof restoreTestSchema>

const diskSchema = z.object({
  checked_at: z.string(),
  /** Free percentage of the Docker data disk; null when the server could not determine it. */
  free_pct: z.nullable(z.int()),
  total_mb: z.int(),
  used_mb: z.int(),
  images: z.int(),
  parts: z.array(z.object({ name: z.string(), mb: z.int() })),
})
export type DiskUsage = z.infer<typeof diskSchema>

/** The copies kept at home, as servertaak 0026 reports them every hour (ADR 0184). */
const copySchema = z.object({
  /** `ok` or `fout`, of the last round. */
  state: z.string(),
  message: z.string(),
  last_ok_at: z.string(),
  dumps: z.int(),
  bases: z.int(),
  used_mb: z.int(),
  free_mb: z.int(),
  /** The last good round is more than a day ago. */
  overdue: z.boolean(),
})

const overviewSchema = z.object({
  server: z.object({
    configured: z.boolean(),
    readable: z.boolean(),
    latest_name: z.string(),
    latest_at: z.string(),
    age_hours: z.nullable(z.int()),
    stale: z.boolean(),
    stale_hours: z.int(),
    last_success_at: z.string(),
    items: z.array(serverBackupSchema),
  }),
  drive: z.object({
    connected: z.boolean(),
    enabled: z.boolean(),
    needs_reconnect: z.boolean(),
    last_ok_at: z.string(),
    last_fail_at: z.string(),
    failing: z.boolean(),
  }),
  check: checkSchema,
  /** The weekly restore test of the newest dump (servertaak 0007); null while it never ran. */
  restore_test: z.nullable(restoreTestSchema),
  /** Earlier runs of the restore test, newest first (ADR 0156). */
  restore_test_history: z.optional(z.array(restoreTestSchema)),
  /** Schedule, physical chains and the last full restore (servertaak 0009); missing on an older server. */
  host: z.optional(hostSchema),
  /** The disk usage report of servertaak 0008; null while it never ran. */
  disk: z.nullish(diskSchema),
  /** The copies at home; null while they were never set up. */
  copy: z.nullish(copySchema),
})
export type BackupsOverview = z.infer<typeof overviewSchema>

const eventSchema = z.object({ at: z.string(), ok: z.boolean(), kind: z.string(), message: z.string(), source: z.string() })
export type DriveEvent = z.infer<typeof eventSchema>

const driveSchema = z.object({
  configured: z.boolean(),
  connected: z.boolean(),
  enabled: z.boolean(),
  client_id: z.string(),
  secret_set: z.boolean(),
  redirect_uri: z.string(),
  default_redirect: z.string(),
  effective_redirect: z.string(),
  folder_name: z.string(),
  keep_days: z.int(),
  scope: z.string(),
  state: z.object({
    account: z.string(),
    folder_name: z.string(),
    connected_at: z.string(),
    connected_by: z.string(),
    last_ok_at: z.string(),
    last_fail_at: z.string(),
    needs_reconnect: z.boolean(),
    redirect_changed: z.boolean(),
    uploaded: z.array(z.object({ name: z.string(), size: z.int(), at: z.string() })),
    events: z.array(eventSchema),
  }),
})
export type DriveBackup = z.infer<typeof driveSchema>

export interface DriveInput {
  enabled: boolean
  client_id: string
  /** Empty keeps the stored secret. */
  client_secret: string
  redirect_uri: string
  folder_name: string
  keep_days: number
  /** Needed when the copy is switched off or keeps fewer days (TAK-0192, S-03). */
  password?: string
}

export interface CheckInput {
  enabled: boolean
  day: number
  time: string
}

const driveAnswer = z.object({ drive: driveSchema })
const queued = z.object({ queued: z.boolean() })

export function fetchBackups(client: ApiClient = api): Promise<BackupsOverview> {
  return client.request('/api/admin/backups', { schema: overviewSchema })
}

export async function saveCheck(input: CheckInput, client: ApiClient = api): Promise<BackupCheck> {
  return (await client.request('/api/admin/backups/check', { method: 'PUT', body: input, schema: z.object({ check: checkSchema }) })).check
}

export function runCheck(client: ApiClient = api): Promise<{ queued: boolean }> {
  return client.request('/api/admin/backups/check/run', { method: 'POST', schema: queued })
}

export async function fetchDrive(client: ApiClient = api): Promise<DriveBackup> {
  return (await client.request('/api/admin/backups/drive', { schema: driveAnswer })).drive
}

export async function saveDrive(input: DriveInput, client: ApiClient = api): Promise<DriveBackup> {
  return (await client.request('/api/admin/backups/drive', { method: 'PUT', body: input, schema: driveAnswer })).drive
}

export function startDriveConnect(client: ApiClient = api): Promise<{ url: string }> {
  return client.request('/api/admin/backups/drive/connect', { method: 'POST', schema: z.object({ url: z.string() }) })
}

export async function finishDriveConnect(input: { state: string; code: string | null; error: string | null }, client: ApiClient = api): Promise<DriveBackup> {
  return (await client.request('/api/admin/backups/drive/callback', { method: 'POST', body: input, schema: driveAnswer })).drive
}

export function disconnectDrive(password: string, client: ApiClient = api): Promise<{ revoked: boolean; drive: DriveBackup }> {
  return client.request('/api/admin/backups/drive/disconnect', { method: 'POST', body: { password }, schema: z.extend(driveAnswer, { revoked: z.boolean() }) })
}

export function syncDrive(client: ApiClient = api): Promise<{ queued: boolean }> {
  return client.request('/api/admin/backups/drive/sync', { method: 'POST', schema: queued })
}

export function testDrive(client: ApiClient = api): Promise<{ ok: boolean; message: string; drive: DriveBackup }> {
  return client.request('/api/admin/backups/drive/test', { method: 'POST', schema: z.extend(driveAnswer, { ok: z.boolean(), message: z.string() }) })
}

export const backupsPreload = preloaded(() => fetchBackups())
export const drivePreload = preloaded(() => fetchDrive())

/** Dutch date and time of a moment (empty stays empty). */
export function moment(value: string | null): string {
  if (value === null || value === '') return ''
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })
}

/** Size in readable units (bytes, kB, MB, GB). */
export function fileSize(bytes: number): string {
  if (bytes < 1024) return `${String(bytes)} bytes`
  const units = ['kB', 'MB', 'GB'] as const
  let value = bytes / 1024
  let unit = 0
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024
    unit++
  }
  return `${value.toLocaleString('nl-NL', { maximumFractionDigits: 1 })} ${units[unit] ?? 'GB'}`
}

export const WEEKDAYS = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'] as const

/** The last restore test as an Excel file. */
export function downloadRestoreTest(client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/admin/backups/restore-test/export')
}

/** Token of the backup pull API for the restore test on the home Proxmox (ADR 0165): set or not; the token once, when made. */
const pullTokenSchema = z.object({ set: z.boolean(), set_at: z.nullable(z.string()) })
export type PullTokenStatus = z.infer<typeof pullTokenSchema>
const newPullTokenSchema = z.object({ token: z.string(), set: z.boolean(), set_at: z.nullable(z.string()) })

export function fetchPullToken(client: ApiClient = api): Promise<PullTokenStatus> {
  return client.request('/api/admin/backups/pull-token', { schema: pullTokenSchema })
}

export function createPullToken(client: ApiClient = api): Promise<z.infer<typeof newPullTokenSchema>> {
  return client.request('/api/admin/backups/pull-token', { method: 'POST', schema: newPullTokenSchema })
}
