import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * Updating from the app (ADR 0147, Beheer > Systeem > Updates). The host does the work (servertaak 0006); the app shows
 * what runs and what is available (as builds: the short commit of the image), and writes only requests.
 */

const runSchema = z.object({
  /** `idle`, `bezig`, `geslaagd`, `mislukt` or `geweigerd`. */
  state: z.string(),
  step: z.nullable(z.string()),
  version: z.nullable(z.string()),
  request_id: z.nullable(z.string()),
  started_at: z.nullable(z.string()),
  finished_at: z.nullable(z.string()),
  message: z.string(),
  automatic: z.boolean(),
  checked_at: z.nullable(z.string()),
})

const pendingSchema = z.object({
  id: z.string(),
  kind: z.string(),
  version: z.nullable(z.string()),
  requested_at: z.nullable(z.string()),
  by: z.string(),
})

const windowSchema = z.object({ enabled: z.boolean(), start: z.string(), end: z.string(), open: z.boolean() })

const viewSchema = z.object({
  configured: z.boolean(),
  running: z.nullable(z.string()),
  running_label: z.optional(z.nullable(z.string())),
  available_label: z.optional(z.nullable(z.string())),
  available: z.optional(z.nullable(z.string())),
  newer: z.optional(z.boolean()),
  channel: z.optional(z.string()),
  check_error: z.optional(z.string()),
  disk_free_pct: z.optional(z.nullable(z.number())),
  disk_free_gb: z.optional(z.nullable(z.number())),
  status: z.optional(runSchema),
  pending: z.optional(z.nullable(pendingSchema)),
  auto: z.optional(z.boolean()),
  window: z.optional(windowSchema),
  checking: z.optional(z.boolean()),
  /** How long the site was away at the last update, measured by the server. */
  downtime: z.optional(z.nullable(z.object({ seconds: z.int(), at: z.string() }))),
  /** The numbered server tasks of a stand-alone server (the VPS); null next to a Proxmox host. */
  host_tasks: z.optional(z.nullable(z.array(z.object({ id: z.string(), title: z.string(), done_at: z.nullable(z.string()) })))),
})
export type SystemUpdateView = z.infer<typeof viewSchema>
export type UpdateWindow = z.infer<typeof windowSchema>

export function fetchSystemUpdate(client: ApiClient = api): Promise<SystemUpdateView> {
  return client.request('/api/admin/system-update', { schema: viewSchema })
}

/** "Nu updaten": the build the screen showed and the own password again. */
export function installUpdate(input: { version: string; password: string }, client: ApiClient = api): Promise<SystemUpdateView> {
  return client.request('/api/admin/system-update', { method: 'POST', body: input, schema: viewSchema })
}

export function checkForUpdate(client: ApiClient = api): Promise<SystemUpdateView> {
  return client.request('/api/admin/system-update/check', { method: 'POST', schema: viewSchema })
}

export function cancelUpdate(client: ApiClient = api): Promise<SystemUpdateView> {
  return client.request('/api/admin/system-update/request', { method: 'DELETE', schema: viewSchema })
}

export function saveAutoUpdate(auto: boolean, client: ApiClient = api): Promise<SystemUpdateView> {
  return client.request('/api/admin/system-update/auto', { method: 'PUT', body: { auto }, schema: viewSchema })
}

export function saveUpdateWindow(input: { enabled: boolean; start: string; end: string }, client: ApiClient = api): Promise<SystemUpdateView> {
  return client.request('/api/admin/system-update/window', { method: 'PUT', body: input, schema: viewSchema })
}

export const systemUpdatePreload = preloaded(() => fetchSystemUpdate())
