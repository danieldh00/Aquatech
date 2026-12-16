import * as z from 'zod/mini'

import { api, type ApiClient } from '@/api/http'
import { ORDER_STATUSES } from '@/api/purchasing'

import type { Topic } from '../conversation-text'
import { MILESTONES, type DateField } from '@/api/order-timeline'

/**
 * Client for Gesprek vastleggen in the mobile app (Melding: TAK-0036): which supplier and open orders a shared or pasted
 * conversation points at (POST /api/purchasing/conversations/recognize, writes nothing), and saving it in the logbook
 * (POST /api/purchasing/conversations).
 */

export const CHANNELS = ['whatsapp', 'plakken', 'handmatig'] as const
export type Channel = (typeof CHANNELS)[number]

export const REASON_LABELS: Record<string, string> = {
  gekozen: 'gekozen',
  bestelnummer: 'ordernummer in de tekst',
  telefoon: 'telefoonnummer',
  naam: 'naam in de tekst',
  contactpersoon: 'contactpersoon',
}

const dayOrNull = z.nullable(z.string())

const openOrderSchema = z.object({
  id: z.guid(),
  number: z.string(),
  status: z.enum(ORDER_STATUSES),
  milestone: z.nullable(z.enum(MILESTONES)),
  supplier_reference: z.nullable(z.string()),
  dates: z.object({ confirmed_on: dayOrNull, ready_on: dayOrNull, shipped_on: dayOrNull, expected_on: dayOrNull }),
  mentioned: z.boolean(),
})
export type OpenOrder = z.infer<typeof openOrderSchema>

const candidateSchema = z.object({
  id: z.guid(),
  name: z.string(),
  reasons: z.array(z.string()),
  orders: z.array(openOrderSchema),
})
export type SupplierCandidate = z.infer<typeof candidateSchema>

const recognitionSchema = z.object({ suppliers: z.array(candidateSchema) })

const savedSchema = z.object({ id: z.guid(), supplier_id: z.guid(), purchase_order_id: z.nullable(z.guid()) })
export type SavedConversation = z.infer<typeof savedSchema>

export interface ConversationInput {
  readonly supplierId: string
  readonly orderId: string | null
  readonly topic: Topic
  readonly channel: Channel
  readonly body: string
  /** ISO moment with offset. */
  readonly occurredAt: string
  readonly dates: Partial<Record<DateField, string>>
}

/** The suppliers the text points at, best first; a supplier picked by hand comes first. */
export async function recognize(text: string, supplierId = '', signal?: AbortSignal, client: ApiClient = api): Promise<SupplierCandidate[]> {
  const body = supplierId === '' ? { text } : { text, supplier_id: supplierId }
  const answer = await client.request('/api/purchasing/conversations/recognize', { method: 'POST', body, schema: recognitionSchema, signal })
  return answer.suppliers
}

/** Saves the conversation; with an order the given dates change on it. */
export function saveConversation(input: ConversationInput, client: ApiClient = api): Promise<SavedConversation> {
  return client.request('/api/purchasing/conversations', {
    method: 'POST',
    body: {
      supplier_id: input.supplierId,
      purchase_order_id: input.orderId,
      topic: input.topic,
      channel: input.channel,
      body: input.body,
      occurred_at: input.occurredAt,
      dates: input.dates,
    },
    schema: savedSchema,
  })
}
