import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { sensitiveNumber } from './sensitive'

/** Payment moments of a quote and the schedules behind them (ADR 0176, Melding: TAK-0402). Internal, never for the customer. */

const eventSchema = z.object({ type: z.enum(['mail', 'notice', 'reminder']), days: z.int() })
export type PlanEvent = z.infer<typeof eventSchema>

const rowSchema = z.object({
  pct_bp: z.int(),
  moment: z.string(),
  due_on: z.nullable(z.string()),
  description: z.nullable(z.string()),
  events: z.array(eventSchema),
})
export type PlanRow = z.infer<typeof rowSchema>

export const PAYMENT_METHODS = ['overschrijving', 'online'] as const
export type PaymentMethod = (typeof PAYMENT_METHODS)[number]

const instalmentSchema = z.extend(rowSchema, {
  id: z.guid(),
  moment_name: z.string(),
  amount_cents: sensitiveNumber(),
  status: z.enum(['wacht', 'aan_de_beurt', 'klaargezet', 'aangevraagd', 'betaald', 'verrekend']),
  status_label: z.string(),
  invoices: z.array(z.object({ id: z.guid(), number: z.nullable(z.string()), total_cents: sensitiveNumber(), due_date: z.nullable(z.string()), sent: z.boolean() })),
  can_request: z.boolean(),
})
export type Instalment = z.infer<typeof instalmentSchema>

export const paymentPlanSchema = z.object({
  schedule: z.nullable(z.string()),
  method: z.enum(PAYMENT_METHODS),
  rows: z.array(instalmentSchema),
  can_change: z.boolean(),
})
export type PaymentPlan = z.infer<typeof paymentPlanSchema>

/** A plan as it goes to the server; a row of an accepted quote carries its id. */
export interface PlanDraft {
  schedule: string | null
  method: PaymentMethod
  rows: (PlanRow & { id?: string })[]
}

const schedulesSchema = z.object({
  moments: z.array(z.object({ key: z.string(), name: z.string(), own: z.boolean() })),
  schedules: z.array(z.object({ key: z.string(), name: z.string(), rows: z.array(rowSchema) })),
  defaults: z.object({ handel: z.nullable(z.string()), installatie: z.nullable(z.string()) }),
  material_days: z.int(),
})
export type PaymentSchedules = z.infer<typeof schedulesSchema>

const SCHEDULES = '/api/quotes/payment-schedules'
const answerSchema = z.object({ data: z.nullable(paymentPlanSchema) })

export function fetchPaymentSchedules(client: ApiClient = api): Promise<PaymentSchedules> {
  return client.request(SCHEDULES, { schema: schedulesSchema })
}

export function savePaymentSchedules(input: PaymentSchedules, client: ApiClient = api): Promise<PaymentSchedules> {
  const moments = input.moments.filter((moment) => moment.own).map(({ key, name }) => ({ key, name }))
  return client.request(SCHEDULES, { method: 'PUT', body: { ...input, moments }, schema: schedulesSchema })
}

export async function fetchPaymentPlan(quoteId: string, client: ApiClient = api): Promise<PaymentPlan | null> {
  return (await client.request(`/api/quotes/${quoteId}/instalments`, { schema: answerSchema })).data
}

/** Changes the plan of an accepted quote. */
export async function savePaymentPlan(quoteId: string, plan: PlanDraft, client: ApiClient = api): Promise<PaymentPlan | null> {
  return (await client.request(`/api/quotes/${quoteId}/instalments`, { method: 'PUT', body: plan, schema: answerSchema })).data
}

/** The draft invoice of an instalment. */
export async function requestInstalment(quoteId: string, instalmentId: string, client: ApiClient = api): Promise<string> {
  return (await client.request(`/api/quotes/${quoteId}/instalments/${instalmentId}/invoice`, { method: 'POST', schema: z.object({ invoice_id: z.guid() }) })).invoice_id
}
