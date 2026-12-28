import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { sensitiveNullable, sensitiveNumber, sensitiveText } from './sensitive'

/**
 * Client for the shipments of sales orders (domain Webshop, Melding: TAK-0034): an external carrier or own transport,
 * the customer mails per moment, and the transport orders / price requests to carriers. Every route needs the right
 * `voorraad`. `internal` (freight and what is left of the revenue) is for staff only and never shown to the customer.
 * Changing, mailing and deleting a transport order uses the routes of the purchase transport orders; they answer with
 * the whole sales shipment too.
 */

export const SALES_SHIPMENT_STATUSES = ['ingepland', 'onderweg', 'afgeleverd', 'geannuleerd'] as const
export type SalesShipmentStatus = (typeof SALES_SHIPMENT_STATUSES)[number]

export const SALES_SHIPMENT_STATUS_LABELS: Record<SalesShipmentStatus, string> = {
  ingepland: 'Ingepland',
  onderweg: 'Onderweg',
  afgeleverd: 'Afgeleverd',
  geannuleerd: 'Geannuleerd',
}

export const TRANSPORT_MODES = ['transporteur', 'eigen'] as const
export type TransportMode = (typeof TRANSPORT_MODES)[number]

export const TRANSPORT_MODE_LABELS: Record<TransportMode, string> = { transporteur: 'Externe transporteur', eigen: 'Eigen transport' }

export const CUSTOMER_MAIL_MOMENTS = ['ingepland', 'onderweg', 'datum_gewijzigd', 'afgeleverd'] as const
export type CustomerMailMoment = (typeof CUSTOMER_MAIL_MOMENTS)[number]

export const CUSTOMER_MAIL_LABELS: Record<CustomerMailMoment, string> = {
  ingepland: 'Ingepland',
  onderweg: 'Onderweg',
  datum_gewijzigd: 'Datum gewijzigd',
  afgeleverd: 'Afgeleverd',
}

const TRANSPORT_STATUSES = ['concept', 'verstuurd', 'gefactureerd', 'geannuleerd', 'prijsaanvraag', 'offerte_ontvangen', 'niet_gekozen'] as const
export type SalesTransportStatus = (typeof TRANSPORT_STATUSES)[number]

export const SALES_TRANSPORT_STATUS_LABELS: Record<SalesTransportStatus, string> = {
  concept: 'Concept',
  verstuurd: 'Verstuurd',
  gefactureerd: 'Gefactureerd',
  geannuleerd: 'Geannuleerd',
  prijsaanvraag: 'Prijs gevraagd',
  offerte_ontvangen: 'Prijs ontvangen',
  niet_gekozen: 'Niet gekozen',
}

const textOrNull = z.nullable(z.string())

const summaryShape = {
  id: z.guid(),
  number: z.string(),
  status: z.enum(SALES_SHIPMENT_STATUSES),
  transport_mode: z.enum(TRANSPORT_MODES),
  web_order_id: z.nullable(z.guid()),
  order_number: textOrNull,
  quote_id: z.nullable(z.guid()),
  quote_number: textOrNull,
  customer_name: z.string(),
  pickup_address: z.string(),
  delivery_address: z.string(),
  contact_name: z.string(),
  contact_phone: sensitiveText(),
  delivery_times: z.string(),
  unload_tail_lift: z.boolean(),
  unload_crane: z.boolean(),
  unload_forklift: z.boolean(),
  size_weight: z.string(),
  planned_on: textOrNull,
  window_from: z.string(),
  window_to: z.string(),
  tracking_url: z.string(),
  mail_planned: z.boolean(),
  mail_underway: z.boolean(),
  mail_rescheduled: z.boolean(),
  mail_delivered: z.boolean(),
  delivered_at: textOrNull,
  notes: z.string(),
}
const summarySchema = z.object(summaryShape)
export type SalesShipmentSummary = z.infer<typeof summarySchema>

const transportOrderSchema = z.object({
  id: z.guid(),
  number: z.string(),
  kind: z.enum(['opdracht', 'prijsaanvraag']),
  status: z.enum(TRANSPORT_STATUSES),
  supplier_id: z.guid(),
  supplier_name: z.string(),
  service: z.string(),
  amount_cents: sensitiveNumber(),
  invoiced_cents: sensitiveNullable(z.int()),
  pickup_location: z.string(),
  pickup_times: z.string(),
  delivery_to: z.string(),
  delivery_times: z.string(),
  notes: z.string(),
  mail_sent_at: textOrNull,
  mail_sent_to: z.string(),
  mail_error: z.optional(z.nullable(z.string())),
  carrier_booked: z.optional(z.boolean()),
  /** Booked at GO! and GO! still takes a cancellation; after that only a phone call helps. */
  carrier_cancellable: z.optional(z.boolean()),
})
export type SalesTransportOrder = z.infer<typeof transportOrderSchema>

const detailSchema = z.object({
  ...summaryShape,
  customer_mails: z.array(z.object({ moment: z.enum(CUSTOMER_MAIL_MOMENTS), enabled: z.boolean(), sent_at: textOrNull })),
  transport_orders: z.array(transportOrderSchema),
  internal: z.optional(z.object({
    freight_cents: sensitiveNumber(),
    order_freight_cents: sensitiveNumber(),
    revenue_excl_cents: sensitiveNullable(z.int()),
    after_freight_cents: sensitiveNullable(z.int()),
    after_freight_pct: sensitiveNullable(z.number()),
  })),
})
export type SalesShipmentDetail = z.infer<typeof detailSchema>

const listSchema = z.object({ shipments: z.array(summarySchema) })

/** What the shipment form sends; every field is optional on an update. */
export interface SalesShipmentInput {
  web_order_id?: string
  quote_id?: string
  transport_mode?: TransportMode
  status?: SalesShipmentStatus
  pickup_address?: string
  delivery_address?: string
  contact_name?: string
  contact_phone?: string
  delivery_times?: string
  unload_tail_lift?: boolean
  unload_crane?: boolean
  unload_forklift?: boolean
  size_weight?: string
  planned_on?: string | null
  window_from?: string | null
  window_to?: string | null
  tracking_url?: string | null
  mail_planned?: boolean
  mail_underway?: boolean
  mail_rescheduled?: boolean
  mail_delivered?: boolean
  notes?: string
}

const path = (id: string): string => `/api/webshop/sales-shipments/${encodeURIComponent(id)}`

/** The shipments of one order or quote. */
export async function fetchSalesShipments(owner: { webOrderId?: string; quoteId?: string }, client: ApiClient = api): Promise<SalesShipmentSummary[]> {
  const query = new URLSearchParams()
  if (owner.webOrderId !== undefined) query.set('web_order_id', owner.webOrderId)
  if (owner.quoteId !== undefined) query.set('quote_id', owner.quoteId)
  return (await client.request(`/api/webshop/sales-shipments?${query.toString()}`, { schema: listSchema })).shipments
}

const defaultsSchema = z.object({ pickup_address: z.string(), delivery_address: z.string(), contact_name: z.string(), contact_phone: sensitiveText() })

/** What a new shipment of this order starts with: our loading address, and the delivery address and contact of the order. */
export function fetchSalesShipmentDefaults(webOrderId: string, client: ApiClient = api): Promise<z.infer<typeof defaultsSchema>> {
  return client.request(`/api/webshop/sales-shipments/defaults?web_order_id=${encodeURIComponent(webOrderId)}`, { schema: defaultsSchema })
}

export function fetchSalesShipment(id: string, client: ApiClient = api): Promise<SalesShipmentDetail> {
  return client.request(path(id), { schema: detailSchema })
}

export function createSalesShipment(input: SalesShipmentInput, client: ApiClient = api): Promise<SalesShipmentDetail> {
  return client.request('/api/webshop/sales-shipments', { method: 'POST', body: input, schema: detailSchema })
}

export function updateSalesShipment(id: string, input: SalesShipmentInput, client: ApiClient = api): Promise<SalesShipmentDetail> {
  return client.request(path(id), { method: 'PUT', body: input, schema: detailSchema })
}

export async function deleteSalesShipment(id: string, client: ApiClient = api): Promise<void> {
  await client.request(path(id), { method: 'DELETE', schema: z.object({ deleted: z.boolean() }) })
}

/** What the transport order form sends. `kind: 'prijsaanvraag'` asks for a price instead of placing an order. */
export interface SalesTransportInput {
  supplier_id?: string
  kind?: 'opdracht' | 'prijsaanvraag'
  status?: 'geannuleerd'
  /** Confirms that GO! was called, for an order GO! no longer cancels itself. */
  carrier_called?: boolean
  service?: string
  amount_cents?: number
  invoiced_cents?: number | null
  pickup_location?: string
  pickup_times?: string
  delivery_to?: string
  delivery_times?: string
  notes?: string
}

export function createSalesTransportOrder(shipmentId: string, input: SalesTransportInput, client: ApiClient = api): Promise<SalesShipmentDetail> {
  return client.request(`${path(shipmentId)}/transport-orders`, { method: 'POST', body: input, schema: detailSchema })
}

const transportPath = (id: string): string => `/api/purchasing/transport-orders/${encodeURIComponent(id)}`

export function updateSalesTransportOrder(id: string, input: SalesTransportInput, client: ApiClient = api): Promise<SalesShipmentDetail> {
  return client.request(transportPath(id), { method: 'PUT', body: input, schema: detailSchema })
}

export function deleteSalesTransportOrder(id: string, client: ApiClient = api): Promise<SalesShipmentDetail> {
  return client.request(transportPath(id), { method: 'DELETE', schema: detailSchema })
}

/** Mails the order or price request to the carrier with the standard text. */
export function sendSalesTransportOrder(id: string, resend: boolean, client: ApiClient = api): Promise<SalesShipmentDetail> {
  return client.request(`${transportPath(id)}/send`, { method: 'POST', body: { resend }, schema: detailSchema })
}

/** Turns an answered price request into the order with the agreed price; `send` mails it as an order at once. */
export function convertSalesTransportOrder(id: string, send: boolean, client: ApiClient = api): Promise<SalesShipmentDetail> {
  return client.request(`/api/webshop/transport-orders/${encodeURIComponent(id)}/convert`, { method: 'POST', body: { send }, schema: detailSchema })
}

/** Where the PDF of an order or price request opens (the session cookie signs the request). */
export function salesTransportPdfUrl(id: string): string {
  return `${transportPath(id)}/pdf`
}

/** Pill tone per shipment status; the text always says the status too. */
export function salesShipmentTone(status: SalesShipmentStatus): 'neutral' | 'success' | 'warning' | 'danger' | 'info' {
  switch (status) {
    case 'ingepland':
      return 'neutral'
    case 'onderweg':
      return 'info'
    case 'afgeleverd':
      return 'success'
    case 'geannuleerd':
      return 'danger'
  }
}
