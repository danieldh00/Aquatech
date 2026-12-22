import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for customer notes (Melding: TAK-0343): internal notes about a customer, written in the mobile app (right
 * `pwa.klanten`), read and handled on the customer card and in Klanten > Notities (right `klanten`).
 */
export const NOTE_KINDS = [
  { key: 'gesprek', label: 'Gesprek' },
  { key: 'afspraak', label: 'Afspraak' },
  { key: 'klacht', label: 'Klacht' },
  { key: 'overig', label: 'Overig' },
] as const
export type NoteKind = (typeof NOTE_KINDS)[number]['key']

const customerNoteSchema = z.object({
  id: z.guid(),
  customer_id: z.guid(),
  customer_name: z.string(),
  kind: z.enum(['gesprek', 'afspraak', 'klacht', 'overig']),
  kind_label: z.string(),
  body: z.string(),
  author_name: z.nullable(z.string()),
  for_user_id: z.nullable(z.guid()),
  for_name: z.nullable(z.string()),
  status: z.enum(['nieuw', 'afgehandeld']),
  status_label: z.string(),
  created_at: z.nullable(z.string()),
  handled_at: z.nullable(z.string()),
  handled_by_name: z.nullable(z.string()),
})
export type CustomerNote = z.infer<typeof customerNoteSchema>

const countsSchema = z.object({ mine: z.int(), open: z.int() })
export type CustomerNoteCounts = z.infer<typeof countsSchema>

const inboxSchema = z.object({ notes: z.array(customerNoteSchema), counts: countsSchema })
const customerNotesSchema = z.object({ notes: z.array(customerNoteSchema) })
const colleaguesSchema = z.object({ users: z.array(z.object({ id: z.guid(), name: z.string() })), default_id: z.nullable(z.guid()) })
export type NoteColleagues = z.infer<typeof colleaguesSchema>

export type InboxFilter = 'mine' | 'open' | 'handled'

export interface CustomerNoteInput {
  kind: NoteKind
  body: string
  for_user_id: string | null
}

export async function fetchCustomerNotes(customerId: string, client: ApiClient = api): Promise<CustomerNote[]> {
  return (await client.request(`/api/customers/${encodeURIComponent(customerId)}/notes`, { schema: customerNotesSchema })).notes
}

/** Saves a note. With `idempotencyKey` a retry after a lost answer never stores it twice. */
export function addCustomerNote(customerId: string, input: CustomerNoteInput, idempotencyKey?: string, client: ApiClient = api): Promise<CustomerNote> {
  const headers = idempotencyKey === undefined ? undefined : { 'Idempotency-Key': idempotencyKey }
  return client.request(`/api/customers/${encodeURIComponent(customerId)}/notes`, { method: 'POST', body: input, schema: customerNoteSchema, headers })
}

export function fetchInbox(filter: InboxFilter, client: ApiClient = api): Promise<z.infer<typeof inboxSchema>> {
  return client.request(`/api/customer-notes?filter=${filter}`, { schema: inboxSchema })
}

export function fetchNoteColleagues(client: ApiClient = api): Promise<NoteColleagues> {
  return client.request('/api/customer-notes/colleagues', { schema: colleaguesSchema })
}

export function handleCustomerNote(id: string, client: ApiClient = api): Promise<CustomerNote> {
  return client.request(`/api/customer-notes/${encodeURIComponent(id)}/handle`, { method: 'POST', schema: customerNoteSchema })
}
