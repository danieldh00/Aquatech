import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Back-up schedule, restoring and the full-system restore test (ADR 0156). The app only asks; the server (servertaak
 * 0009) makes backups, restores and opens a backup as a source for single records. Uploads go in pieces of 4 MB.
 */

const stepSchema = z.object({ name: z.string(), seconds: z.int(), ok: z.boolean() })
export type HostStep = z.infer<typeof stepSchema>

export const scheduleSchema = z.object({
  /** 0 = Sunday … 6 = Saturday. */
  fullDay: z.int(),
  fullTime: z.string(),
  incrementalTime: z.string(),
  keepChains: z.int(),
  testEnabled: z.boolean(),
  testDay: z.int(),
  testTime: z.string(),
})
export type BackupSchedule = z.infer<typeof scheduleSchema>

const chainBackupSchema = z.object({ id: z.string(), kind: z.string(), made_at: z.string(), size: z.int() })
export type ChainBackup = z.infer<typeof chainBackupSchema>
const chainSchema = z.object({ id: z.string(), backups: z.array(chainBackupSchema) })
export type BackupChain = z.infer<typeof chainSchema>

const pendingSchema = z.nullable(z.object({ id: z.string(), action: z.string(), requested_at: z.string(), by: z.string() }))

export const fullRestoreSchema = z.object({
  /** `bezig`, `geslaagd`, `mislukt` or `geweigerd`. */
  state: z.string(),
  step: z.string(),
  request_id: z.string(),
  source: z.string(),
  backup: z.string(),
  started_at: z.string(),
  finished_at: z.string(),
  message: z.string(),
  safety_backup: z.string(),
  previous_schema: z.string(),
  steps: z.array(stepSchema),
})
export type FullRestore = z.infer<typeof fullRestoreSchema>

export const hostSchema = z.object({
  configured: z.boolean(),
  schedule: scheduleSchema,
  backups: z.object({
    chains: z.array(chainSchema),
    last: z.nullable(z.object({ state: z.string(), message: z.string(), kind: z.string(), seconds: z.int(), at: z.string() })),
    space: z.nullable(z.object({ free_mb: z.int(), total_mb: z.int(), next_full_mb: z.int(), next_incremental_mb: z.int() })),
    summarize_wal: z.boolean(),
    checked_at: z.string(),
  }),
  /** Only on a server with a WAL archive (ADR 0165): nightly dump + WAL + weekly full backup, no incremental chain. */
  wal: z.optional(z.nullable(z.object({ not_on_drive: z.int(), not_on_drive_oldest_minutes: z.int(), checked_at: z.string() }))),
  /** Fingerprints of the master key and the app key, to compare with the vault; empty when the server does not report it. */
  keys: z.optional(z.object({ master: z.string(), app: z.string() })),
  /** Whether the machine at home holds the same keys: `gelijk`, `anders` or `onbekend`; null without copies at home. */
  keys_home: z.nullish(z.object({ master: z.string(), app: z.string() })),
  pending: pendingSchema,
  restore: z.nullable(fullRestoreSchema),
})
export type BackupHostState = z.infer<typeof hostSchema>

const uploadSchema = z.object({ name: z.string(), size: z.int(), uploaded_at: z.string(), hmac: z.boolean(), label: z.string() })
export type UploadedBackup = z.infer<typeof uploadSchema>

const driveFileSchema = z.object({ id: z.string(), name: z.string(), size: z.int(), made_at: z.string(), hmac: z.boolean() })
export type DriveBackupFile = z.infer<typeof driveFileSchema>

const sourcesSchema = z.object({
  configured: z.boolean(),
  server: z.array(z.object({ name: z.string(), size: z.int(), made_at: z.string() })),
  chains: z.array(chainSchema),
  uploads: z.array(uploadSchema),
  drive: z.object({
    connected: z.boolean(),
    files: z.array(driveFileSchema),
    error: z.string(),
    fetch: z.nullable(z.object({ state: z.string(), name: z.string(), label: z.string(), message: z.string(), at: z.string() })),
  }),
  pending: pendingSchema,
  restore: z.nullable(fullRestoreSchema),
  chunk_bytes: z.int(),
  max_bytes: z.number(),
})
export type RestoreSources = z.infer<typeof sourcesSchema>

/** Where a backup to restore comes from: a server dump, an uploaded or fetched file, or a backup in a chain. */
export type SourceKind = 'server' | 'bestand' | 'keten'

export interface SourceChoice {
  source: SourceKind
  name: string
}

const queued = z.object({ queued: z.boolean(), id: z.string() })

/** `password` is needed when fewer chains are kept than now (TAK-0192, S-03). */
export async function saveSchedule(input: BackupSchedule & { password?: string }, client: ApiClient = api): Promise<BackupSchedule> {
  return (await client.request('/api/admin/backups/schedule', { method: 'PUT', body: input, schema: z.object({ schedule: scheduleSchema }) })).schedule
}

export function backupNow(kind: 'volledig' | 'incrementeel', client: ApiClient = api): Promise<{ queued: boolean; id: string }> {
  return client.request('/api/admin/backups/run', { method: 'POST', body: { kind }, schema: queued })
}

export function restoreTestNow(client: ApiClient = api): Promise<{ queued: boolean; id: string }> {
  return client.request('/api/admin/backups/restore-test/run', { method: 'POST', schema: queued })
}

export function fetchRestoreSources(client: ApiClient = api): Promise<RestoreSources> {
  return client.request('/api/admin/backups/restore/sources', { schema: sourcesSchema })
}

export function fetchFromDrive(fileId: string, client: ApiClient = api): Promise<{ queued: boolean; name: string }> {
  return client.request('/api/admin/backups/restore/drive', { method: 'POST', body: { file_id: fileId }, schema: z.object({ queued: z.boolean(), name: z.string() }) })
}

export function restoreFull(choice: SourceChoice, password: string, confirm: string, client: ApiClient = api): Promise<{ queued: boolean; id: string }> {
  return client.request('/api/admin/backups/restore', { method: 'POST', body: { ...choice, password, confirm }, schema: queued })
}

export function removeUpload(name: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/admin/backups/restore/uploads/${encodeURIComponent(name)}`, { method: 'DELETE' })
}

/**
 * Uploads a backup file in pieces and finishes it with the content of its .hmac file (when chosen). Calls `progress`
 * with the bytes sent so far.
 */
export async function uploadBackup(file: File, hmacFile: File | null, progress: (sent: number) => void, client: ApiClient = api): Promise<UploadedBackup> {
  const start = await client.request('/api/admin/backups/restore/uploads', { method: 'POST', body: { size: file.size }, schema: z.object({ id: z.string(), chunk_bytes: z.int() }) })
  let offset = 0
  while (offset < file.size) {
    const piece = file.slice(offset, offset + start.chunk_bytes)
    const answer = await client.request(`/api/admin/backups/restore/uploads/${start.id}?offset=${String(offset)}`, { method: 'PUT', body: piece, schema: z.object({ size: z.int() }) })
    offset = answer.size
    progress(offset)
  }
  const hmac = hmacFile === null ? null : (await hmacFile.text()).trim()
  const done = await client.request(`/api/admin/backups/restore/uploads/${start.id}/finish`, {
    method: 'POST',
    body: { filename: file.name, size: file.size, hmac },
    schema: z.object({ upload: z.nullable(uploadSchema) }),
  })
  if (done.upload === null) throw new Error('Upload niet gevonden na afronden')
  return done.upload
}

const recordSourceSchema = z.object({
  state: z.string(),
  backup: z.string(),
  opened_at: z.string(),
  expires_at: z.string(),
  message: z.string(),
  note: z.string(),
})
const recordsStateSchema = z.object({
  source: recordSourceSchema,
  available: z.boolean(),
  pending: pendingSchema,
  kinds: z.array(z.object({ key: z.string(), label: z.string() })),
})
export type RecordsState = z.infer<typeof recordsStateSchema>

const recordHitSchema = z.object({ id: z.string(), title: z.string(), subtitle: z.string(), live: z.boolean() })
export type RecordHit = z.infer<typeof recordHitSchema>

const recordSchema = z.object({
  id: z.string(),
  title: z.string(),
  live: z.boolean(),
  fields: z.array(z.object({ field: z.string(), backup: z.string(), current: z.string() })),
  children: z.array(z.object({ label: z.string(), backup: z.int(), current: z.int() })),
  locked: z.string(),
})
export type RecordCompare = z.infer<typeof recordSchema>

export function fetchRecordsState(client: ApiClient = api): Promise<RecordsState> {
  return client.request('/api/admin/backups/records', { schema: recordsStateSchema })
}

export function openRecordSource(choice: SourceChoice, password: string, client: ApiClient = api): Promise<{ queued: boolean; id: string }> {
  return client.request('/api/admin/backups/records/open', { method: 'POST', body: { ...choice, password }, schema: queued })
}

export function closeRecordSource(client: ApiClient = api): Promise<{ queued: boolean; id: string }> {
  return client.request('/api/admin/backups/records/close', { method: 'POST', schema: queued })
}

export async function searchRecords(kind: string, query: string, client: ApiClient = api): Promise<RecordHit[]> {
  return (await client.request(`/api/admin/backups/records/${encodeURIComponent(kind)}?q=${encodeURIComponent(query)}`, { schema: z.object({ records: z.array(recordHitSchema) }) })).records
}

export async function compareRecord(kind: string, id: string, client: ApiClient = api): Promise<RecordCompare> {
  return (await client.request(`/api/admin/backups/records/${encodeURIComponent(kind)}/${encodeURIComponent(id)}`, { schema: z.object({ record: recordSchema }) })).record
}

export function restoreRecord(kind: string, id: string, password: string, client: ApiClient = api): Promise<{ restored: boolean; created: boolean }> {
  return client.request(`/api/admin/backups/records/${encodeURIComponent(kind)}/${encodeURIComponent(id)}`, {
    method: 'POST',
    body: { password },
    schema: z.object({ restored: z.boolean(), created: z.boolean() }),
  })
}

/** Seconds as "4 min 12 s" (empty for zero). */
export function duration(seconds: number): string {
  if (seconds <= 0) return ''
  return seconds >= 60 ? `${String(Math.floor(seconds / 60))} min ${String(seconds % 60)} s` : `${String(seconds)} s`
}

/** Dutch names of the host steps and actions. */
export const ACTION_LABELS: Record<string, string> = {
  'back-up-nu': 'back-up maken',
  'hersteltest-nu': 'hersteltest',
  terugzetten: 'volledig terugzetten',
  'bron-openen': 'back-up openen voor records',
  'bron-sluiten': 'back-up sluiten',
}

const lossSchema = z.object({
  restored_at: z.string(),
  backup: z.string(),
  kinds: z.array(z.object({
    key: z.string(),
    title: z.string(),
    advice: z.string(),
    count: z.int(),
    rows: z.array(z.object({ id: z.string(), label: z.string(), detail: z.string(), amount_cents: z.nullable(z.int()), at: z.string() })),
  })),
})
export type RestoreLoss = z.infer<typeof lossSchema>

/** What exists only in the data from before the last full restore; null when that data is gone. */
export async function fetchRestoreLoss(client: ApiClient = api): Promise<RestoreLoss | null> {
  return (await client.request('/api/admin/backups/restore/loss', { schema: z.object({ report: z.nullable(lossSchema) }) })).report
}

export function downloadRestoreLoss(client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/admin/backups/restore/loss/export')
}
