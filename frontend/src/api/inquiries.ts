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

/** One mail in the conversation: from the customer (`in`) or a reply from us (`uit`). */
const messageSchema = z.object({
  id: z.guid(),
  direction: z.enum(['in', 'uit']),
  name: z.string(),
  email: sensitiveText(),
  subject: z.string(),
  body: z.string(),
  status: z.enum(['ontvangen', 'wacht', 'verzonden', 'mislukt']),
  error: z.nullable(z.string()),
  /** An out-of-office answer, or a mail that could not be delivered. */
  automatic: z.boolean(),
  can_retry: z.boolean(),
  sent_at: z.string(),
  files: z.array(z.object({ id: z.guid(), name: z.string(), size_bytes: z.int() })),
})
export type InquiryMessage = z.infer<typeof messageSchema>

/** What was learned from aanvragen (Melding: TAK-0627): one sentence without customer data. */
const lessonSchema = z.object({
  id: z.guid(),
  site: z.enum(['aquatechshop', 'aquatechservice']),
  question: z.string(),
  lesson: z.string(),
  /** How many aanvragen it was for. */
  uses: z.int(),
})
export type InquiryLesson = z.infer<typeof lessonSchema>

const inquirySchema = z.object({
  ...summaryFields,
  email: sensitiveText(),
  phone: sensitiveText(),
  address: z.string(),
  reference: z.string(),
  /** Where the visitor of the website came from; empty when that is not known. */
  origin: z.string(),
  /** The type of the photo that came along; null without one. */
  photo: z.nullable(z.string()),
  message: z.string(),
  note: z.string(),
  closed_at: z.nullable(z.string()),
  lesson: z.nullable(lessonSchema),
  messages: z.array(messageSchema),
})
export type Inquiry = z.infer<typeof inquirySchema>

const listSchema = z.object({ items: z.array(summarySchema), total: z.int(), kinds: record(z.string()), statuses: record(z.string()) })
export type InquiryPage = z.infer<typeof listSchema>

const detailSchema = z.object({
  inquiry: inquirySchema,
  /** Colleagues who may handle an aanvraag. */
  people: z.array(z.object({ id: z.guid(), name: z.string() })),
  statuses: record(z.string()),
  /** Why nobody can reply from here; null when it is possible. */
  reply_blocked: z.nullable(z.string()),
})
export type InquiryDetail = z.infer<typeof detailSchema>

const savedSchema = z.object({ inquiry: inquirySchema })

export interface InquiryQuery {
  /** '' for both sites. */
  site: InquirySite | ''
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
  const params = new URLSearchParams({ ...(query.site === '' ? {} : { site: query.site }), status: query.status, page: String(query.page), per_page: String(query.perPage) })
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

/** Mails a reply to the customer; afterwards the aanvraag waits for the customer or is closed. The same key never mails twice. */
export async function replyInquiry(id: string, message: string, status: 'wacht_op_klant' | 'afgehandeld', idempotencyKey: string, client: ApiClient = api): Promise<Inquiry> {
  return (await client.request(`/api/inquiries/${encodeURIComponent(id)}/replies`, { method: 'POST', body: { message, status }, schema: savedSchema, headers: { 'Idempotency-Key': idempotencyKey } })).inquiry
}

export async function retryReply(id: string, messageId: string, client: ApiClient = api): Promise<Inquiry> {
  return (await client.request(`/api/inquiries/${encodeURIComponent(id)}/replies/${encodeURIComponent(messageId)}/retry`, { method: 'POST', schema: savedSchema })).inquiry
}

export function inquiryFileUrl(id: string, fileId: string): string {
  return `/api/inquiries/${encodeURIComponent(id)}/files/${encodeURIComponent(fileId)}`
}

/** The photo of an aanvraag; `photo` in the aanvraag says whether there is one. */
export function inquiryPhotoUrl(id: string): string {
  return `/api/inquiries/${encodeURIComponent(id)}/photo`
}

const earlierSchema = z.object({
  lessons: z.array(lessonSchema),
  inquiries: z.array(z.object({
    id: z.guid(),
    number: z.string(),
    site: z.enum(['aquatechshop', 'aquatechservice']),
    /** Why it is shown: same customer, same article or alike. */
    reason: z.string(),
    status_label: z.string(),
    excerpt: z.string(),
    created_at: z.nullable(z.string()),
    lesson: z.nullable(z.string()),
  })),
})
export type EarlierInquiries = z.infer<typeof earlierSchema>

/** Aanvragen that look like this one, and the lessons that fit. */
export function fetchEarlier(id: string, client: ApiClient = api): Promise<EarlierInquiries> {
  return client.request(`/api/inquiries/${encodeURIComponent(id)}/earlier`, { schema: earlierSchema })
}

export async function learnFromInquiry(id: string, input: { question: string; lesson: string }, client: ApiClient = api): Promise<Inquiry> {
  return (await client.request(`/api/inquiries/${encodeURIComponent(id)}/lesson`, { method: 'PUT', body: input, schema: savedSchema })).inquiry
}

/** Says that a lesson that is there already was for this aanvraag; null takes it away. */
export async function linkLesson(id: string, lessonId: string | null, client: ApiClient = api): Promise<Inquiry> {
  const url = `/api/inquiries/${encodeURIComponent(id)}/lesson${lessonId === null ? '' : `/${encodeURIComponent(lessonId)}`}`
  return (await client.request(url, { method: lessonId === null ? 'DELETE' : 'PUT', schema: savedSchema })).inquiry
}

export async function fetchLessons(client: ApiClient = api): Promise<InquiryLesson[]> {
  return (await client.request('/api/inquiry-lessons', { schema: z.object({ items: z.array(lessonSchema) }) })).items
}

export async function updateLesson(id: string, input: { question: string; lesson: string }, client: ApiClient = api): Promise<InquiryLesson> {
  return (await client.request(`/api/inquiry-lessons/${encodeURIComponent(id)}`, { method: 'PUT', body: input, schema: z.object({ lesson: lessonSchema }) })).lesson
}

export async function deleteLesson(id: string, client: ApiClient = api): Promise<void> {
  await client.request(`/api/inquiry-lessons/${encodeURIComponent(id)}`, { method: 'DELETE', schema: z.object({ ok: z.boolean() }) })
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

/** The two mailboxes of the aanvragen (Melding: TAK-0626): linked or not, and how reading them goes. */
const inquiryMailSchema = z.object({
  /** False on a test server: only the real Hub may use the mailboxes. */
  allowed: z.boolean(),
  configured: z.boolean(),
  /** The day the client secret ends (yyyy-mm-dd). */
  secret_until: z.nullable(z.string()),
  boxes: z.array(z.object({ site: z.string(), label: z.string(), mailbox: z.string(), read_at: z.nullable(z.string()), error: z.nullable(z.string()) })),
})
export type InquiryMail = z.infer<typeof inquiryMailSchema>

export function fetchInquiryMail(client: ApiClient = api): Promise<InquiryMail> {
  return client.request('/api/admin/inquiry-mail', { schema: inquiryMailSchema })
}

/** Colour of a status; the text says it too. */
export function inquiryTone(status: string): 'neutral' | 'success' | 'warning' | 'info' {
  if (status === 'nieuw') return 'warning'
  if (status === 'in_behandeling') return 'info'
  return status === 'afgehandeld' ? 'success' : 'neutral'
}
