import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * The follow-up of quotes without an answer (Beheer > Instellingen > Offerte-opvolging, ADR 0133): on or off (the
 * module Automatische opvolging), after how many days a friendly reminder goes and how many reminders a quote gets.
 * The answer also says what the reminders still wait for.
 */

const followUpSchema = z.object({
  enabled: z.boolean(),
  after_days: z.int(),
  max_reminders: z.int(),
  quotes_on: z.boolean(),
  mail_ready: z.boolean(),
  address_ready: z.boolean(),
})
export type QuoteFollowUp = z.infer<typeof followUpSchema>

export interface QuoteFollowUpInput {
  enabled: boolean
  after_days: number
  max_reminders: number
}

export function fetchQuoteFollowUp(client: ApiClient = api): Promise<QuoteFollowUp> {
  return client.request('/api/admin/quote-follow-up', { schema: followUpSchema })
}

export function saveQuoteFollowUp(input: QuoteFollowUpInput, client: ApiClient = api): Promise<QuoteFollowUp> {
  return client.request('/api/admin/quote-follow-up', { method: 'PUT', body: input, schema: followUpSchema })
}
