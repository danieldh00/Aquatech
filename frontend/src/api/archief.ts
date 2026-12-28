import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Archief (Beheer > Systeem > Archief, ADR 0134): counts per kind, archiving by filter, the archive list with restoring,
 * and removing archived records for good (password, code and the word VERWIJDEREN needed).
 */

export const ARCHIVE_KINDS = [
  { value: 'plannen', label: 'Plannen' },
  { value: 'offertes', label: 'Offertes' },
  { value: 'werkorders', label: 'Werkorders' },
  { value: 'klanten', label: 'Klanten' },
  { value: 'facturen', label: 'Facturen' },
  { value: 'webshopbestellingen', label: 'Webshopbestellingen' },
] as const
export type ArchiveKindKey = (typeof ARCHIVE_KINDS)[number]['value']

const countsSchema = z.object({
  kinds: z.array(z.object({ kind: z.string(), label: z.string(), active: z.int(), archived: z.int() })),
})
export type ArchiveCounts = z.infer<typeof countsSchema>

const resultSchema = z.object({
  kinds: z.array(z.object({ kind: z.string(), label: z.string(), count: z.int(), held_back: z.optional(z.int()) })),
  total: z.int(),
})
export type ArchiveResult = z.infer<typeof resultSchema>

/** Why finished work orders stay out of the archive: their material still has to leave the stock (ADR 0170). */
export function heldBackText(count: number): string {
  return count === 1
    ? '1 werkorder blijft staan: het materiaal is nog niet van de voorraad afgeboekt. Maak eerst de nacalculatie definitief.'
    : `${String(count)} werkorders blijven staan: hun materiaal is nog niet van de voorraad afgeboekt. Maak eerst de nacalculaties definitief.`
}

const itemSchema = z.object({ id: z.string(), title: z.string(), subtitle: z.string(), archived_at: z.nullable(z.string()) })
export type ArchiveItem = z.infer<typeof itemSchema>

const listSchema = z.object({
  data: z.array(itemSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type ArchiveList = z.infer<typeof listSchema>

export interface ArchiveFilter {
  kinds: string[]
  before: string
  q: string
}

export interface PurgeInput {
  kind: string
  ids: string[]
  confirm: string
  password: string
  code: string
}

function filterBody(filter: ArchiveFilter): Record<string, unknown> {
  return { kinds: filter.kinds, before: filter.before === '' ? null : filter.before, q: filter.q.trim() === '' ? null : filter.q.trim() }
}

export function fetchArchiveCounts(client: ApiClient = api): Promise<ArchiveCounts> {
  return client.request('/api/admin/archive', { schema: countsSchema })
}

export function previewArchive(filter: ArchiveFilter, client: ApiClient = api): Promise<ArchiveResult> {
  return client.request('/api/admin/archive/preview', { method: 'POST', body: filterBody(filter), schema: resultSchema })
}

export function applyArchive(filter: ArchiveFilter, client: ApiClient = api): Promise<ArchiveResult> {
  return client.request('/api/admin/archive/apply', { method: 'POST', body: filterBody(filter), schema: resultSchema })
}

export function fetchArchiveList(kind: string, q: string, page: number, client: ApiClient = api): Promise<ArchiveList> {
  const query = new URLSearchParams({ kind, page: String(page) })
  if (q.trim() !== '') query.set('q', q.trim())
  return client.request(`/api/admin/archive/list?${query.toString()}`, { schema: listSchema })
}

export function restoreArchived(kind: string, ids: string[], client: ApiClient = api): Promise<{ changed: number }> {
  return client.request('/api/admin/archive/restore', { method: 'POST', body: { kind, ids }, schema: z.object({ changed: z.int() }) })
}

export function purgeArchived(input: PurgeInput, client: ApiClient = api): Promise<{ removed: number; blocked: number }> {
  return client.request('/api/admin/archive/purge', {
    method: 'POST',
    body: { ...input, code: input.code === '' ? null : input.code },
    schema: z.object({ removed: z.int(), blocked: z.int() }),
  })
}
