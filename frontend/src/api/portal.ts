import * as z from 'zod/mini'

import { publicAppointmentSchema, type PublicAppointment } from './appointment'
import { api, type ApiClient } from './http'

/**
 * Mijn portaal (ADR 0083): a signed-in customer sees their own quotes (not drafts), work orders with the appointment,
 * final invoices and plans, and per work order a delivery file with the photos the company shares. The server looks
 * everything up by the customer of the account; a record of someone else is a 404.
 */

const quoteSchema = z.object({
  id: z.string(), number: z.string(), status: z.string(), title: z.string(), quote_date: z.string(), valid_until: z.string(),
  total_cents: z.int(), open: z.boolean(), updated_at: z.optional(z.nullable(z.string())),
})
const workOrderSchema = z.object({
  id: z.string(), number: z.string(), title: z.string(), status: z.string(), status_label: z.string(),
  planned_date: z.nullable(z.string()), start_time: z.nullable(z.string()), end_time: z.nullable(z.string()), days: z.int(),
  appointment_state: z.string(),
  location: z.optional(z.nullable(z.string())),
  address: z.optional(z.string()),
  installer: z.optional(z.nullable(z.string())),
  quote_id: z.optional(z.nullable(z.string())),
  quote_number: z.optional(z.nullable(z.string())),
  progress: z.optional(z.object({ steps: z.int(), done: z.int(), pct: z.int() })),
  completed_on: z.optional(z.nullable(z.string())),
})
const invoiceSchema = z.object({
  id: z.string(), number: z.nullable(z.string()), status: z.string(), kind: z.string(), invoice_date: z.string(), due_date: z.string(),
  total_cents: z.int(),
})
const planSchema = z.object({
  id: z.string(), title: z.string(), review_status: z.string(), updated_at: z.nullable(z.string()),
  address: z.optional(z.string()), summary: z.optional(z.object({ areas: z.int(), sprinklers: z.int() })),
})

const overviewSchema = z.object({
  customer: z.object({ name: z.string() }),
  contact: z.object({ company_name: z.string(), address: z.string(), email: z.string(), phone: z.string(), website: z.string() }),
  quotes: z.array(quoteSchema),
  work_orders: z.array(workOrderSchema),
  invoices: z.array(invoiceSchema),
  plans: z.array(planSchema),
})
export type PortalOverview = z.infer<typeof overviewSchema>
export type PortalWorkOrder = z.infer<typeof workOrderSchema>

const dossierSchema = z.object({
  ...workOrderSchema.shape,
  appointment: publicAppointmentSchema,
  steps: z.array(z.object({ title: z.string(), phase: z.string(), phase_label: z.optional(z.string()), done: z.boolean() })),
  design: z.optional(z.nullable(z.object({
    lawn_m2: z.number(), sprinklers: z.number(), zones: z.number(), pressure_bar: z.number(), flow_m3h: z.number(), main_pipe: z.string(),
  }))),
  zones: z.optional(z.array(z.object({ name: z.string(), kind: z.string(), parts: z.string() }))),
  materials: z.optional(z.array(z.object({ code: z.string(), description: z.string(), quantity_hundredths: z.int(), unit: z.string() }))),
  report: z.object({ notes: z.string(), completed_on: z.string(), signed_by: z.string() }),
  photos: z.array(z.object({ id: z.string(), kind: z.string(), caption: z.string(), taken_at: z.nullable(z.string()), created_at: z.nullable(z.string()) })),
})
export type PortalDossier = z.infer<typeof dossierSchema>

const base = '/api/portal'
const workOrderPath = (id: string): string => `${base}/workorders/${encodeURIComponent(id)}`

export function fetchPortal(client: ApiClient = api): Promise<PortalOverview> {
  return client.request(base, { schema: overviewSchema })
}

export function fetchPortalWorkOrder(id: string, client: ApiClient = api): Promise<PortalDossier> {
  return client.request(workOrderPath(id), { schema: dossierSchema })
}

export function answerPortalAppointment(
  id: string,
  input: { answer: 'bevestigd' | 'ander_moment'; reason: string },
  client: ApiClient = api,
): Promise<PublicAppointment> {
  return client.request(`${workOrderPath(id)}/appointment`, { method: 'POST', body: input, schema: publicAppointmentSchema })
}

/** Address of a shared photo (or its thumbnail) for an `<img>`; the session cookie goes along. */
export function portalPhotoUrl(id: string, photoId: string, thumb: boolean): string {
  return `${workOrderPath(id)}/photos/${encodeURIComponent(photoId)}${thumb ? '?thumb=1' : ''}`
}

export function downloadPortalInvoice(id: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`${base}/invoices/${encodeURIComponent(id)}/pdf`)
}

export const QUOTE_STATUS_LABELS: Record<string, string> = { verzonden: 'Wacht op uw reactie', akkoord: 'Akkoord', afgewezen: 'Afgewezen', verlopen: 'Verlopen' }
export const INVOICE_STATUS_LABELS: Record<string, string> = { definitief: 'Openstaand', betaald: 'Betaald' }
export const PLAN_STATUS_LABELS: Record<string, string> = { concept: 'Concept', ter_controle: 'Ter controle', goedgekeurd: 'Goedgekeurd' }

/** The appointment state in the words of the customer. */
export const PORTAL_APPOINTMENT_LABELS: Record<string, string> = {
  geen: 'Nog in te plannen',
  wacht: 'Bevestig de afspraak',
  bevestigd: 'Afspraak bevestigd',
  ander_moment: 'Ander moment gevraagd',
}

const payableSchema = z.object({
  invoices: z.array(z.object({
    id: z.string(), number: z.nullable(z.string()), invoice_date: z.string(), due_date: z.string(), total_cents: z.int(),
    outstanding_cents: z.int(), status: z.string(), overdue: z.boolean(), paid_at: z.nullable(z.string()), credited: z.boolean(),
    payable: z.boolean(),
  })),
  online: z.boolean(),
})
export type PortalPayableInvoices = z.infer<typeof payableSchema>

/** Which invoices the customer can pay online (ADR 0053); `online` is false when online payment is not set up. */
export function fetchPortalPayable(client: ApiClient = api): Promise<PortalPayableInvoices> {
  return client.request(`${base}/invoices`, { schema: payableSchema })
}

/** Starts (or reuses) a Mollie payment; the caller sends the browser to `checkout_url`. */
export function payPortalInvoice(id: string, client: ApiClient = api): Promise<{ checkout_url: string | null; paid: boolean }> {
  return client.request(`${base}/invoices/${encodeURIComponent(id)}/pay`, {
    method: 'POST', body: {}, schema: z.object({ checkout_url: z.nullable(z.string()), paid: z.boolean() }),
  })
}

/** After the return from Mollie: asks the server to look the payment up. */
export function checkPortalInvoice(id: string, client: ApiClient = api): Promise<{ status: string }> {
  return client.request(`${base}/invoices/${encodeURIComponent(id)}/check`, { method: 'POST', body: {}, schema: z.object({ status: z.string() }) })
}

const locationSchema = z.object({
  key: z.string(),
  address: z.string(),
  installations: z.array(z.object({
    id: z.string(), number: z.string(), status: z.string(), status_label: z.string(), title: z.string(), address: z.string(),
    planned_date: z.nullable(z.string()), completed_on: z.string(), quote_id: z.nullable(z.string()), quote_number: z.string(), plan_title: z.string(), installer: z.optional(z.string()),
    report: z.object({ notes: z.string(), completed_on: z.string(), signed_by: z.string() }),
    design: z.nullable(z.object({
      lawn_m2: z.number(), sprinklers: z.number(), zones: z.number(), pressure_bar: z.number(), flow_m3h: z.number(), main_pipe: z.string(), level: z.string(),
    })),
    zones: z.array(z.object({ name: z.string(), kind: z.string(), parts: z.string() })),
    photos: z.array(z.object({ id: z.string(), kind: z.string(), caption: z.string(), taken_at: z.nullable(z.string()), created_at: z.nullable(z.string()) })),
  })),
  plans: z.array(z.object({ title: z.string(), work_order_number: z.string() })),
  quotes: z.array(z.object({ id: z.string(), number: z.string(), status: z.string(), title: z.string(), quote_date: z.string() })),
  requests: z.array(z.object({
    id: z.string(), number: z.string(), kind_label: z.string(), urgent: z.boolean(), subject: z.string(), status: z.string(), status_label: z.string(),
    work_order_id: z.nullable(z.string()), created_at: z.nullable(z.string()),
  })),
  materials: z.array(z.object({ code: z.string(), description: z.string(), unit: z.string(), placed_hundredths: z.int() })),
})
export type PortalLocation = z.infer<typeof locationSchema>

/** Installatiedossier of one address (ADR 0101): only the own installations and meldingen of the customer. */
export function fetchPortalLocation(key: string, client: ApiClient = api): Promise<PortalLocation> {
  return client.request(`${base}/locations/${encodeURIComponent(key)}`, { schema: locationSchema })
}
