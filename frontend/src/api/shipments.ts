import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { sensitiveNumber } from './sensitive'

/**
 * Client for the shipments of purchase orders (domain Purchasing, ADR 0145, Melding: TAK-0033), under
 * /api/purchasing/shipments. Every route needs the right `voorraad`. The server calculates every date; the
 * `schedule` of a shipment is what the screen shows, the `*_manual` fields are what the planner typed.
 */

export const SHIPMENT_STATUSES = ['gepland', 'onderweg', 'aangekomen', 'ontvangen', 'geannuleerd'] as const
export type ShipmentStatus = (typeof SHIPMENT_STATUSES)[number]

export const SHIPMENT_STATUS_LABELS: Record<ShipmentStatus, string> = {
  gepland: 'Gepland',
  onderweg: 'Onderweg',
  aangekomen: 'Aangekomen',
  ontvangen: 'Ontvangen',
  geannuleerd: 'Geannuleerd',
}

export const TRANSPORT_TYPES = ['container_20ft', 'container_40ft', 'container_45ft', 'megatrailer', 'vrachtwagen', 'anders'] as const
export type TransportType = (typeof TRANSPORT_TYPES)[number]

export const TRANSPORT_TYPE_LABELS: Record<TransportType, string> = {
  container_20ft: 'Container 20 ft',
  container_40ft: 'Container 40 ft',
  container_45ft: 'Container 45 ft',
  megatrailer: 'Megatrailer',
  vrachtwagen: 'Vrachtwagen',
  anders: 'Anders',
}

const dateOrNull = z.nullable(z.string())
const intOrNull = z.nullable(z.int())

const scheduleSchema = z.object({
  ready_on: dateOrNull,
  departure_on: dateOrNull,
  arrival_on: dateOrNull,
  arrival_actual: z.boolean(),
  delivery_on: dateOrNull,
  pickup_deadline_on: dateOrNull,
  days_until_pickup_deadline: intOrNull,
})
export type ShipmentSchedule = z.infer<typeof scheduleSchema>

export const shipmentSchema = z.object({
  id: z.guid(),
  number: z.string(),
  status: z.enum(SHIPMENT_STATUSES),
  transport_type: z.enum(TRANSPORT_TYPES),
  container_number: z.string(),
  bill_of_lading: z.string(),
  shipping_line: z.string(),
  vessel: z.string(),
  vessel_imo: z.string(),
  load_port: z.string(),
  discharge_port: z.string(),
  tracking_url: z.string(),
  product_type: z.string(),
  expected_weight_kg: intOrNull,
  production_start_on: dateOrNull,
  production_days: intOrNull,
  ready_on_manual: dateOrNull,
  departure_on_manual: dateOrNull,
  transit_days: intOrNull,
  eta_on_manual: dateOrNull,
  arrival_on_actual: dateOrNull,
  /** ETA from the ship's AIS signal (TAK-0088); the schedule uses it only without an ETA typed by hand. */
  ais_eta_on: dateOrNull,
  ais_seen_at: z.nullable(z.string()),
  handling_days: z.int(),
  free_time_days: intOrNull,
  notes: z.string(),
  schedule: scheduleSchema,
})
export type Shipment = z.infer<typeof shipmentSchema>

const shipmentOrderSchema = z.object({
  id: z.guid(),
  number: z.string(),
  status: z.string(),
  supplier_id: z.guid(),
  supplier_name: z.string(),
  expected_on: dateOrNull,
  deviation_days: z.optional(intOrNull),
})
export type ShipmentOrder = z.infer<typeof shipmentOrderSchema>

export const TRANSPORT_ORDER_STATUSES = ['concept', 'verstuurd', 'gefactureerd', 'geannuleerd'] as const
export type TransportOrderStatus = (typeof TRANSPORT_ORDER_STATUSES)[number]

export const TRANSPORT_ORDER_STATUS_LABELS: Record<TransportOrderStatus, string> = {
  concept: 'Concept',
  verstuurd: 'Verstuurd',
  gefactureerd: 'Gefactureerd',
  geannuleerd: 'Geannuleerd',
}

const transportOrderSchema = z.object({
  id: z.guid(),
  number: z.string(),
  status: z.enum(TRANSPORT_ORDER_STATUSES),
  supplier_id: z.guid(),
  supplier_name: z.string(),
  service: z.string(),
  amount_cents: sensitiveNumber(),
  invoiced_cents: intOrNull,
  pickup_location: z.string(),
  pickup_times: z.string(),
  delivery_to: z.string(),
  delivery_times: z.string(),
  notes: z.string(),
  mail_sent_at: z.nullable(z.string()),
  mail_sent_to: z.string(),
  mail_error: z.optional(z.nullable(z.string())),
  carrier_booked: z.optional(z.boolean()),
  /** Booked at GO! and GO! still takes a cancellation; after that only a phone call helps. */
  carrier_cancellable: z.optional(z.boolean()),
})
export type TransportOrder = z.infer<typeof transportOrderSchema>

const freightSchema = z.object({
  total_cents: sensitiveNumber(),
  expected_cents: sensitiveNumber(),
  invoiced_cents: sensitiveNumber(),
  orders: z.int(),
  received_layers: z.int(),
  booked_cents: sensitiveNumber(),
})
export type ShipmentFreight = z.infer<typeof freightSchema>

const documentSchema = z.object({ id: z.guid(), name: z.string(), size: z.int(), with_transport_order: z.boolean() })
export type ShipmentDocument = z.infer<typeof documentSchema>

const legSchema = z.object({
  load_port: z.string(),
  discharge_port: z.string(),
  vessel: z.string(),
  vessel_imo: z.string(),
  departure_on: dateOrNull,
  arrival_on: dateOrNull,
  ais_eta_at: z.nullable(z.string()),
  ais_destination: z.string(),
  ais_seen_at: z.nullable(z.string()),
})
export type ShipmentLeg = z.infer<typeof legSchema>

const routeAverageSchema = z.object({
  count: z.int(),
  average_transit_days: intOrNull,
  average_deviation_days: z.nullable(z.number()),
})
export type RouteAverage = z.infer<typeof routeAverageSchema>

export const shipmentDetailSchema = z.extend(shipmentSchema, {
  orders: z.array(shipmentOrderSchema),
  transport_orders: z.array(transportOrderSchema),
  freight: freightSchema,
  deviation_days: z.optional(intOrNull),
  deviation_flagged: z.optional(z.boolean()),
  route_average: z.optional(z.nullable(routeAverageSchema)),
  documents: z.optional(z.array(documentSchema)),
  legs: z.optional(z.array(legSchema)),
})
export type ShipmentDetail = z.infer<typeof shipmentDetailSchema>

const shipmentListSchema = z.object({ shipments: z.array(shipmentSchema) })
const orderShipmentsSchema = z.object({ shipments: z.array(shipmentSchema), expected_delivery_on: dateOrNull })
export type OrderShipments = z.infer<typeof orderShipmentsSchema>

/** What the form sends; every field is optional on an update. Dates are `YYYY-MM-DD` or null. */
export interface ShipmentInput {
  status?: ShipmentStatus
  transport_type?: TransportType
  container_number?: string
  bill_of_lading?: string
  shipping_line?: string
  vessel?: string
  vessel_imo?: string
  load_port?: string
  discharge_port?: string
  tracking_url?: string
  product_type?: string
  expected_weight_kg?: number | null
  production_start_on?: string | null
  production_days?: number | null
  ready_on?: string | null
  departure_on?: string | null
  transit_days?: number | null
  eta_on?: string | null
  arrival_on?: string | null
  handling_days?: number
  free_time_days?: number | null
  notes?: string
  order_ids?: string[]
}

export type ShipmentFilter = 'open' | 'alle' | ShipmentStatus

const shipmentPath = (id: string): string => `/api/purchasing/shipments/${encodeURIComponent(id)}`

/** The shipments, soonest expected arrival first; `open` is planned, underway and arrived. */
export async function fetchShipments(status: ShipmentFilter = 'open', client: ApiClient = api): Promise<Shipment[]> {
  const query = status === 'alle' ? '' : `?status=${encodeURIComponent(status)}`
  const result = await client.request(`/api/purchasing/shipments${query}`, { schema: shipmentListSchema })
  return result.shipments
}

export function fetchShipment(id: string, client: ApiClient = api): Promise<ShipmentDetail> {
  return client.request(shipmentPath(id), { schema: shipmentDetailSchema })
}

export function createShipment(input: ShipmentInput, client: ApiClient = api): Promise<ShipmentDetail> {
  return client.request('/api/purchasing/shipments', { method: 'POST', body: input, schema: shipmentDetailSchema })
}

export function updateShipment(id: string, input: ShipmentInput, client: ApiClient = api): Promise<ShipmentDetail> {
  return client.request(shipmentPath(id), { method: 'PUT', body: input, schema: shipmentDetailSchema })
}

export async function deleteShipment(id: string, client: ApiClient = api): Promise<void> {
  await client.request(shipmentPath(id), { method: 'DELETE', schema: z.object({ deleted: z.boolean() }) })
}

/** The shipments an order hangs on and the latest expected delivery date over them. */
export function fetchOrderShipments(orderId: string, client: ApiClient = api): Promise<OrderShipments> {
  return client.request(`/api/purchasing/orders/${encodeURIComponent(orderId)}/shipments`, { schema: orderShipmentsSchema })
}

/** Pill tone per shipment status; the text always says the status too. */
export function shipmentTone(status: ShipmentStatus): 'neutral' | 'success' | 'warning' | 'danger' | 'info' {
  switch (status) {
    case 'gepland':
      return 'neutral'
    case 'onderweg':
      return 'info'
    case 'aangekomen':
      return 'warning'
    case 'ontvangen':
      return 'success'
    case 'geannuleerd':
      return 'danger'
  }
}

/** The free-time warning: empty when no deadline is known or it is far away. */
export function pickupWarning(schedule: ShipmentSchedule): string {
  const days = schedule.days_until_pickup_deadline
  if (days === null) return ''
  if (days < 0) return `Uiterste ophaaldatum ${String(-days)} dag${days === -1 ? '' : 'en'} verstreken`
  if (days === 0) return 'Vandaag is de uiterste ophaaldatum'
  if (days <= 3) return `Nog ${String(days)} dag${days === 1 ? '' : 'en'} tot de uiterste ophaaldatum`
  return ''
}

/** What the transport order form sends; every field is optional on an update. */
export interface TransportOrderInput {
  supplier_id?: string
  status?: TransportOrderStatus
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

const transportPath = (id: string): string => `/api/purchasing/transport-orders/${encodeURIComponent(id)}`

/** Makes a transport order (concept) for a shipment; the answer is the whole shipment. */
export function createTransportOrder(shipmentId: string, input: TransportOrderInput, client: ApiClient = api): Promise<ShipmentDetail> {
  return client.request(`${shipmentPath(shipmentId)}/transport-orders`, { method: 'POST', body: input, schema: shipmentDetailSchema })
}

export function updateTransportOrder(id: string, input: TransportOrderInput, client: ApiClient = api): Promise<ShipmentDetail> {
  return client.request(transportPath(id), { method: 'PUT', body: input, schema: shipmentDetailSchema })
}

export function deleteTransportOrder(id: string, client: ApiClient = api): Promise<ShipmentDetail> {
  return client.request(transportPath(id), { method: 'DELETE', schema: shipmentDetailSchema })
}

/** Mails the order to the carrier with the default text; `resend` sends an updated order again. */
export function sendTransportOrder(id: string, resend: boolean, mail?: TransportMail, client: ApiClient = api): Promise<ShipmentDetail> {
  return client.request(`${transportPath(id)}/send`, { method: 'POST', body: { resend, ...mail }, schema: shipmentDetailSchema })
}

/** The mail of a transport order as the screen shows it before sending. */
const mailDraftSchema = z.object({ to: z.string(), subject: z.string(), text: z.string(), sent_at: z.nullable(z.string()), sent_to: z.string() })
export interface TransportMail {
  to: string
  subject: string
  text: string
}

export function fetchTransportMailDraft(id: string, client: ApiClient = api): Promise<z.infer<typeof mailDraftSchema>> {
  return client.request(`${transportPath(id)}/mail`, { schema: mailDraftSchema })
}

const documentPath = (id: string): string => `/api/purchasing/shipment-documents/${encodeURIComponent(id)}`

/** Where a shipment document opens (the session cookie signs the request). */
export function shipmentDocumentUrl(id: string): string {
  return documentPath(id)
}

/** Keeps a PDF with the shipment; the server checks the content. */
export function uploadShipmentDocument(shipmentId: string, file: File, client: ApiClient = api): Promise<ShipmentDetail> {
  const body = new FormData()
  body.set('file', file)
  return client.request(`${shipmentPath(shipmentId)}/documents`, { method: 'POST', body, schema: shipmentDetailSchema })
}

/** Chooses whether a document goes with the mail of the transport orders. */
export function setDocumentWithTransportOrder(id: string, withTransportOrder: boolean, client: ApiClient = api): Promise<ShipmentDetail> {
  return client.request(documentPath(id), { method: 'PUT', body: { with_transport_order: withTransportOrder }, schema: shipmentDetailSchema })
}

export function deleteShipmentDocument(id: string, client: ApiClient = api): Promise<ShipmentDetail> {
  return client.request(documentPath(id), { method: 'DELETE', schema: shipmentDetailSchema })
}

/** Replaces the legs of the journey (each with its own vessel). */
export function saveShipmentLegs(shipmentId: string, legs: ShipmentLeg[], client: ApiClient = api): Promise<ShipmentDetail> {
  return client.request(`${shipmentPath(shipmentId)}/legs`, { method: 'PUT', body: { legs }, schema: shipmentDetailSchema })
}

/** Where the PDF of a transport order opens (the session cookie signs the request). */
export function transportOrderPdfUrl(id: string): string {
  return `${transportPath(id)}/pdf`
}

const appliedSchema = z.extend(shipmentDetailSchema, { applied: z.object({ layers: z.int(), amount_cents: sensitiveNumber(), with_shipments: z.array(z.string()) }) })

/** Spreads the freight of the shipment over the received goods of its orders (cost price, TAK-0018). */
export function applyShipmentFreight(shipmentId: string, client: ApiClient = api): Promise<z.infer<typeof appliedSchema>> {
  return client.request(`${shipmentPath(shipmentId)}/apply-freight`, { method: 'POST', schema: appliedSchema })
}
