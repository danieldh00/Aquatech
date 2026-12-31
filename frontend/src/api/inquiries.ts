import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { record } from './record'
import { sensitiveText } from './sensitive'

/**
 * Client for Aanvragen (Melding: TAK-0620, ADR 0191): what visitors ask through the contact form of a site. Reading needs
 * `klanten.inzien`, handling `klanten.bewerken`. Kinds and statuses come from the server with their labels.
 */
export type InquirySite = 'aquatechshop' | 'aquatechservice'

export const INQUIRIES_PER_PAGE = 25

const summaryFields = {
  id: z.guid(),
  /** As the customer and staff name it, for example SH-1001. */
  number: z.string(),
  site: z.enum(['aquatechshop', 'aquatechservice']),
  site_label: z.string(),
  kind: z.string(),
  kind_label: z.string(),
  name: z.string(),
  /** The first words of the message, on one line. */
  excerpt: z.string(),
  status: z.string(),
  status_label: z.string(),
  assigned_to: z.nullable(z.guid()),
  assignee_name: z.nullable(z.string()),
  customer_id: z.nullable(z.guid()),
  customer_name: z.nullable(z.string()),
  created_at: z.nullable(z.string()),
}
const summarySchema = z.object(summaryFields)
export type InquirySummary = z.infer<typeof summarySchema>

const inquirySchema = z.object({
  ...summaryFields,
  email: sensitiveText(),
  phone: sensitiveText(),
  address: z.string(),
  reference: z.string(),
  /** The type of the photo that came along; null without one. */
  photo: z.nullable(z.string()),
  message: z.string(),
  note: z.string(),
  closed_at: z.nullable(z.string()),
})
export type Inquiry = z.infer<typeof inquirySchema>

const listSchema = z.object({ items: z.array(summarySchema), total: z.int(), kinds: record(z.string()), statuses: record(z.string()) })
export type InquiryPage = z.infer<typeof listSchema>

const detailSchema = z.object({
  inquiry: inquirySchema,
  /** Colleagues who may handle an aanvraag. */
  people: z.array(z.object({ id: z.guid(), name: z.string() })),
  statuses: record(z.string()),
})
export type InquiryDetail = z.infer<typeof detailSchema>

const savedSchema = z.object({ inquiry: inquirySchema })

export interface InquiryQuery {
  site: InquirySite
  /** `open` (not closed), `alles`, or one status. */
  status: string
  kind: string
  search: string
  page: number
  perPage: number
}

/** Only the fields that change; `note_loaded` is the note as this screen loaded it, so a colleague's text is never lost. */
export interface InquiryChange {
  status?: string
  assigned_to?: string | null
  customer_id?: string | null
  note?: string
  note_loaded?: string
}

export function fetchInquiries(query: InquiryQuery, client: ApiClient = api): Promise<InquiryPage> {
  const params = new URLSearchParams({ site: query.site, status: query.status, page: String(query.page), per_page: String(query.perPage) })
  if (query.kind !== '') params.set('kind', query.kind)
  if (query.search.trim() !== '') params.set('q', query.search.trim())
  return client.request(`/api/inquiries?${params.toString()}`, { schema: listSchema })
}

export function fetchInquiry(id: string, client: ApiClient = api): Promise<InquiryDetail> {
  return client.request(`/api/inquiries/${encodeURIComponent(id)}`, { schema: detailSchema })
}

export async function updateInquiry(id: string, change: InquiryChange, client: ApiClient = api): Promise<Inquiry> {
  return (await client.request(`/api/inquiries/${encodeURIComponent(id)}`, { method: 'PUT', body: change, schema: savedSchema })).inquiry
}

/** The photo of an aanvraag; `photo` in the aanvraag says whether there is one. */
export function inquiryPhotoUrl(id: string): string {
  return `/api/inquiries/${encodeURIComponent(id)}/photo`
}

/** The token with which a site passes on its aanvragen (Melding: TAK-0622): shown once, when it is made. */
const siteTokenSchema = z.object({ set: z.boolean(), set_at: z.nullable(z.string()) })
const newSiteTokenSchema = z.object({ token: z.string(), set: z.boolean(), set_at: z.nullable(z.string()) })

export function fetchSiteToken(site: InquirySite, client: ApiClient = api): Promise<z.infer<typeof siteTokenSchema>> {
  return client.request(`/api/admin/inquiry-tokens/${site}`, { schema: siteTokenSchema })
}

export function createSiteToken(site: InquirySite, client: ApiClient = api): Promise<z.infer<typeof newSiteTokenSchema>> {
  return client.request(`/api/admin/inquiry-tokens/${site}`, { method: 'POST', schema: newSiteTokenSchema })
}

/** Colour of a status; the text says it too. */
export function inquiryTone(status: string): 'neutral' | 'success' | 'warning' | 'info' {
  if (status === 'nieuw') return 'warning'
  if (status === 'in_behandeling') return 'info'
  return status === 'afgehandeld' ? 'success' : 'neutral'
}
