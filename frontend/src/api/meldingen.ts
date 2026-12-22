import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { record } from './record'
import { sensitiveText } from './sensitive'

/**
 * Meldingen (ADR 0100): a customer reports a fault, asks for maintenance or asks a question in Mijn portaal, with
 * photos. Staff handle it under Werk > Meldingen: status, answer to the customer, internal note, and a work order with
 * the photos copied. The portal never gets the internal note; a melding of someone else is a 404.
 */

const photoSchema = z.object({
  id: z.string(), mime: z.string(), width: z.int(), height: z.int(), size_bytes: z.int(), created_at: z.nullable(z.string()),
})

const summarySchema = z.object({
  id: z.string(),
  number: z.string(),
  customer_id: z.nullable(z.string()),
  customer_name: z.string(),
  kind: z.string(),
  kind_label: z.string(),
  urgent: z.boolean(),
  subject: z.string(),
  status: z.string(),
  status_label: z.string(),
  work_order_id: z.nullable(z.string()),
  created_at: z.nullable(z.string()),
  updated_at: z.nullable(z.string()),
  // Only in the list of Mijn portaal: what the card shows without opening the melding.
  photo_count: z.optional(z.int()),
  reply: z.optional(z.string()),
  address: z.optional(z.string()),
  location: z.optional(z.nullable(z.string())),
  work_order_planned_date: z.optional(z.nullable(z.string())),
})
export type MeldingSummary = z.infer<typeof summarySchema>

const detailSchema = z.object({
  ...summarySchema.shape,
  description: z.string(),
  address: z.string(),
  phone: sensitiveText(),
  email: sensitiveText(),
  preferred: z.string(),
  installation_id: z.nullable(z.string()),
  reply: z.string(),
  handled_by_name: z.string(),
  photos: z.array(photoSchema),
  open: z.boolean(),
  note: z.optional(z.string()),
})
export type Melding = z.infer<typeof detailSchema>

const portalListSchema = z.object({ items: z.array(summarySchema) })
const staffListSchema = z.object({
  items: z.array(summarySchema),
  kinds: record(z.string()),
  statuses: record(z.string()),
})
export type MeldingenList = z.infer<typeof staffListSchema>

const workOrderResultSchema = z.object({ request: detailSchema, work_order_id: z.string(), photos_copied: z.int() })

export const MELDING_KINDS = [
  { value: 'storing', label: 'Storing' },
  { value: 'onderhoud', label: 'Onderhoud' },
  { value: 'overig', label: 'Vraag of verzoek' },
] as const

/** Statuses staff choose themselves; "Werkorder gemaakt" follows from making the work order. */
export const MELDING_STAFF_STATUSES = [
  { value: 'nieuw', label: 'Nieuw' },
  { value: 'in_behandeling', label: 'In behandeling' },
  { value: 'afgehandeld', label: 'Afgehandeld' },
  { value: 'afgewezen', label: 'Afgewezen' },
] as const

/** Pill tone per status: open is a warning, a work order is info, done is success. */
export function meldingTone(status: string): 'neutral' | 'success' | 'warning' | 'danger' | 'info' {
  if (status === 'nieuw') return 'warning'
  if (status === 'in_behandeling' || status === 'ingepland') return 'info'
  if (status === 'afgehandeld') return 'success'
  if (status === 'afgewezen') return 'danger'
  return 'neutral'
}

export interface NewMelding {
  kind: string
  urgent: boolean
  subject: string
  description: string
  address: string
  phone: string
  email: string
  preferred: string
  installation_id?: string | null
}

const portalBase = '/api/portal/requests'
const portalOne = (id: string): string => `${portalBase}/${encodeURIComponent(id)}`
const staffBase = '/api/service-requests'
const staffOne = (id: string): string => `${staffBase}/${encodeURIComponent(id)}`

export function fetchPortalMeldingen(client: ApiClient = api): Promise<{ items: MeldingSummary[] }> {
  return client.request(portalBase, { schema: portalListSchema })
}

export function fetchPortalMelding(id: string, client: ApiClient = api): Promise<Melding> {
  return client.request(portalOne(id), { schema: detailSchema })
}

export function createPortalMelding(input: NewMelding, client: ApiClient = api): Promise<Melding> {
  return client.request(portalBase, { method: 'POST', body: input, schema: detailSchema })
}

/** Sends a photo (already made smaller in the browser) with its thumbnail. */
export function addPortalMeldingPhoto(id: string, photo: { image: Blob; thumb: Blob }, client: ApiClient = api): Promise<Melding> {
  const form = new FormData()
  form.append('photo', photo.image, 'foto.jpg')
  form.append('thumb', photo.thumb, 'mini.jpg')
  return client.request(`${portalOne(id)}/photos`, { method: 'POST', body: form, schema: detailSchema })
}

export function removePortalMeldingPhoto(id: string, photoId: string, client: ApiClient = api): Promise<Melding> {
  return client.request(`${portalOne(id)}/photos/${encodeURIComponent(photoId)}`, { method: 'DELETE', schema: detailSchema })
}

export function withdrawPortalMelding(id: string, client: ApiClient = api): Promise<Melding> {
  return client.request(`${portalOne(id)}/withdraw`, { method: 'POST', schema: detailSchema })
}

/** Address of a photo (or its thumbnail) for an `<img>`; the session cookie goes along. */
export function portalMeldingPhotoUrl(id: string, photoId: string, thumb: boolean): string {
  return `${portalOne(id)}/photos/${encodeURIComponent(photoId)}${thumb ? '?thumb=1' : ''}`
}

export function fetchMeldingen(open: boolean, client: ApiClient = api): Promise<MeldingenList> {
  return client.request(open ? `${staffBase}?open=1` : staffBase, { schema: staffListSchema })
}

export function fetchMelding(id: string, client: ApiClient = api): Promise<Melding> {
  return client.request(staffOne(id), { schema: detailSchema })
}

export function updateMelding(id: string, input: { status?: string; reply?: string; note?: string }, client: ApiClient = api): Promise<Melding> {
  return client.request(staffOne(id), { method: 'PUT', body: input, schema: detailSchema })
}

export function meldingToWorkOrder(id: string, assigneeId = '', client: ApiClient = api): Promise<z.infer<typeof workOrderResultSchema>> {
  return client.request(`${staffOne(id)}/workorder`, { method: 'POST', body: assigneeId === '' ? {} : { assignee_id: assigneeId }, schema: workOrderResultSchema })
}

export function meldingPhotoUrl(id: string, photoId: string, thumb: boolean): string {
  return `${staffOne(id)}/photos/${encodeURIComponent(photoId)}${thumb ? '?thumb=1' : ''}`
}

const momentFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })

/** A moment from the API (UTC) as Dutch date and time in Europe/Amsterdam; empty without a value. */
export function meldingMoment(value: string | null): string {
  if (value === null || value === '') return ''
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? '' : momentFormat.format(date)
}

/**
 * Seizoensherinneringen (ADR 0102): in spring and autumn customers with an installation get a mail, and Mijn portaal
 * shows the reminder with a button to ask for maintenance. Staff with `beheer` set the dates and texts; on/off is the
 * module `seizoensherinneringen`.
 */
const seasonItemSchema = z.object({ key: z.string(), title: z.string(), month: z.int(), day: z.int(), text: z.string() })
export type SeasonItem = z.infer<typeof seasonItemSchema>
const seasonSettingsSchema = z.object({ enabled: z.boolean(), items: z.array(seasonItemSchema) })
export type SeasonSettings = z.infer<typeof seasonSettingsSchema>
const portalSeasonSchema = z.object({
  reminders: z.array(z.object({ key: z.string(), title: z.string(), text: z.string(), date: z.string() })),
  subscribed: z.boolean(),
})
export type PortalSeason = z.infer<typeof portalSeasonSchema>

export function fetchSeasonSettings(client: ApiClient = api): Promise<SeasonSettings> {
  return client.request('/api/admin/season-reminders', { schema: seasonSettingsSchema })
}

export function saveSeasonSettings(items: SeasonItem[], client: ApiClient = api): Promise<SeasonSettings> {
  return client.request('/api/admin/season-reminders', { method: 'PUT', body: { items }, schema: seasonSettingsSchema })
}

export function fetchPortalSeason(client: ApiClient = api): Promise<PortalSeason> {
  return client.request('/api/portal/season', { schema: portalSeasonSchema })
}

export function setPortalSeason(subscribed: boolean, client: ApiClient = api): Promise<PortalSeason> {
  return client.request('/api/portal/season', { method: 'PUT', body: { subscribed }, schema: portalSeasonSchema })
}
