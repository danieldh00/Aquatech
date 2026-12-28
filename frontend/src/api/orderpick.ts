import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * Orderpick (ADR 0055): the orders to pick, one order with its lines on warehouse order, the pick itself (one
 * shipment), and the packing slip and label of a shipment. The API never sends prices or the customer's address here.
 */

const listItemSchema = z.object({
  id: z.guid(),
  number: z.string(),
  created_at: z.string(),
  shipping_method: z.string(),
  pickup: z.boolean(),
  line_count: z.int(),
  pieces: z.int(),
  ready_pieces: z.int(),
  waiting_for_stock: z.boolean(),
  had_shipments: z.boolean(),
  slip_printed_at: z.nullable(z.string()),
  dropshipping: z.boolean(),
  /** The picking status, and who is picking (Melding: TAK-0530); older cached answers have none. */
  picking: z.optional(z.enum(['none', 'in_picking', 'picked'])),
  picking_by: z.optional(z.nullable(z.string())),
})
export type PickListItem = z.infer<typeof listItemSchema>

const listSchema = z.object({ data: z.array(listItemSchema), truncated: z.boolean() })
export type PickList = z.infer<typeof listSchema>

const lineSchema = z.object({
  id: z.guid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  location: z.string(),
  ordered: z.int(),
  shipped: z.int(),
  remaining: z.int(),
  ready: z.int(),
  packaging: z.nullable(z.object({ code: z.string(), factor: z.int() })),
  scan_codes: z.array(z.string()),
  /** Pieces of a composed product that still have to be made, and the parts to fetch for them (Melding: TAK-0373). */
  to_make: z.optional(z.int()),
  parts: z.optional(z.array(z.object({ code: z.string(), name: z.string(), unit: z.string(), quantity: z.string(), location: z.string(), enough: z.boolean() }))),
})
export type PickLine = z.infer<typeof lineSchema>

const shipmentSchema = z.object({
  id: z.guid(),
  number: z.int(),
  shipped_at: z.nullable(z.string()),
  shipped_by_name: z.string(),
  carrier: z.string(),
  tracking_code: z.nullable(z.string()),
  has_label: z.boolean(),
  lines: z.array(z.object({ line_id: z.guid(), qty: z.int() })),
})
export type Shipment = z.infer<typeof shipmentSchema>

const pickingSchema = z.object({
  status: z.enum(['none', 'in_picking', 'picked']),
  started_at: z.nullable(z.string()),
  started_by: z.nullable(z.string()),
  started_by_name: z.optional(z.nullable(z.string())),
  picked_at: z.nullable(z.string()),
})
/** The picking status of an order: not started, in picking (the order is locked for edits) or picked. */
export type PickingStatus = z.infer<typeof pickingSchema>

/** One collo or pallet as the server proposes and checks it: measures in millimetres, weight in grams. */
const unitSchema = z.object({
  kind: z.string(),
  quantity: z.int(),
  length_mm: z.nullable(z.int()),
  width_mm: z.nullable(z.int()),
  height_mm: z.nullable(z.int()),
  weight_grams: z.nullable(z.int()),
  contents: z.string(),
  parts: z.optional(z.array(z.unknown())),
})
export type GoUnit = z.infer<typeof unitSchema>

const goSchema = z.object({
  available: z.boolean(),
  registered: z.optional(z.boolean()),
  /** Number of the shipment the label is for once that has left; null while the pieces are still being picked. */
  shipment: z.optional(z.nullable(z.int())),
  reference: z.optional(z.string()),
  has_label: z.optional(z.boolean()),
  tracking_url: z.optional(z.nullable(z.string())),
  status_text: z.optional(z.string()),
  pending: z.optional(z.boolean()),
  units: z.optional(z.array(unitSchema)),
  missing: z.optional(z.array(z.string())),
  warnings: z.optional(z.array(z.object({ index: z.int(), message: z.string(), split_into: z.nullable(z.int()) }))),
})
/** The GO! Express booking of an order: whether it applies, and once registered the waybill and label. */
export type GoState = z.infer<typeof goSchema>

const orderSchema = z.object({
  id: z.guid(),
  number: z.string(),
  created_at: z.string(),
  shipping_method: z.string(),
  pickup: z.boolean(),
  pickable: z.boolean(),
  allow_partial: z.boolean(),
  shipment_count: z.int(),
  lines: z.array(lineSchema),
  shipments: z.array(shipmentSchema),
  label: z.object({ needed: z.boolean(), available: z.boolean() }),
  /** The GO! label step (TAK-0042); older cached answers have none. */
  go: z.optional(goSchema),
  /** The picking status (TAK-0042); older cached answers have none. */
  picking: z.optional(pickingSchema),
  /** An additional invoice is still open, so the order cannot be shipped yet (older answers have none). */
  supplement_unpaid: z.optional(z.boolean()),
  /** What stayed behind at earlier picks, and why (older answers have none). */
  backorder_log: z.optional(
    z.array(
      z.object({
        line_code: z.string(),
        line_name: z.string(),
        qty: z.int(),
        reason: z.string(),
        actor_name: z.string(),
        at: z.string(),
        stock_before: z.nullable(z.int()),
        stock_after: z.nullable(z.int()),
      }),
    ),
  ),
})
export type PickOrder = z.infer<typeof orderSchema>

const pickResultSchema = z.object({ shipment: shipmentSchema, complete: z.boolean(), number: z.string() })
export type PickResult = z.infer<typeof pickResultSchema>

export function fetchPickList(client: ApiClient = api): Promise<PickList> {
  return client.request('/api/orderpick/orders', { schema: listSchema })
}

export async function fetchPickOrder(id: string, client: ApiClient = api): Promise<PickOrder> {
  const result = await client.request(`/api/orderpick/orders/${encodeURIComponent(id)}`, { schema: z.object({ order: orderSchema }) })
  return result.order
}

/** Ships the picked pieces; `shipmentCount` is what the screen knew, so a pick on a changed order is refused (409). */
export type BackorderReason = 'onvoldoende_voorraad' | 'voorraad_klopte_niet'

/** Why a line stays on backorder; with `voorraad_klopte_niet` the stock is corrected to `actual_stock`. */
export interface BackorderChoice {
  line_id: string
  reason: BackorderReason
  actual_stock?: number
}

/** Name of a colleague who is picking the order now, or null when nobody else is. */
export function pickedByColleague(picking: PickingStatus | undefined, userId: string): string | null {
  if (picking?.status !== 'in_picking' || picking.started_by === null || picking.started_by === userId) return null
  return picking.started_by_name ?? 'een collega'
}

/** Ships the pieces; `takeOver` confirms that the order of a colleague who is picking it is finished anyway. */
export function pickOrder(
  id: string,
  lines: { line_id: string; qty: number }[],
  shipmentCount: number,
  backorder: BackorderChoice[] = [],
  clientId?: string,
  client: ApiClient = api,
  trackingCode = '',
  takeOver = false,
): Promise<PickResult> {
  return client.request(`/api/orderpick/orders/${encodeURIComponent(id)}/pick`, {
    method: 'POST',
    body: { lines, shipment_count: shipmentCount, ...(backorder.length > 0 ? { backorder } : {}), ...(clientId === undefined ? {} : { client_id: clientId }), ...(trackingCode === '' ? {} : { tracking_code: trackingCode }), ...(takeOver ? { take_over: true } : {}) },
    schema: pickResultSchema,
  })
}

/** Starts, cancels or finishes picking of an order (TAK-0042); start locks the order for edits. */
export async function setPickingStatus(id: string, action: 'start' | 'cancel' | 'finish', client: ApiClient = api): Promise<PickingStatus> {
  const result = await client.request(`/api/orderpick/orders/${encodeURIComponent(id)}/picking/${action}`, { method: 'POST', schema: z.object({ picking: pickingSchema }) })
  return result.picking
}

/** Proposes the colli for the picked pieces and makes the shipment behind the label when it is missing. */
export async function prepareGoLabel(orderId: string, lines: { line_id: string; qty: number }[], client: ApiClient = api): Promise<GoState> {
  const result = await client.request(`/api/orderpick/orders/${encodeURIComponent(orderId)}/go/prepare`, { method: 'POST', body: { lines }, schema: z.object({ go: goSchema }) })
  return result.go
}

/** Registers the shipment with GO!; `confirm` answers an oversize or unconfirmed-earlier-booking refusal. */
export async function registerGoLabel(
  orderId: string,
  units: GoUnit[],
  confirm: { oversize?: boolean; pending?: boolean } = {},
  client: ApiClient = api,
): Promise<GoState> {
  const result = await client.request(`/api/orderpick/orders/${encodeURIComponent(orderId)}/go`, {
    method: 'POST',
    body: { units, confirm_oversize: confirm.oversize === true, confirm_pending: confirm.pending === true },
    schema: z.object({ go: goSchema }),
  })
  return result.go
}

/** The GO! label PDF of an order. */
export function downloadGoLabel(orderId: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/orderpick/orders/${encodeURIComponent(orderId)}/go/label`)
}

/** Sets (or, with an empty code, clears) the tracking code of a shipment. */
export async function setShipmentTracking(orderId: string, shipmentId: string, code: string, client: ApiClient = api): Promise<Shipment> {
  const result = await client.request(`/api/orderpick/orders/${encodeURIComponent(orderId)}/shipments/${encodeURIComponent(shipmentId)}/tracking`, {
    method: 'PUT',
    body: { tracking_code: code },
    schema: z.object({ shipment: shipmentSchema }),
  })
  return result.shipment
}

export function downloadPackingSlip(orderId: string, shipmentId: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/orderpick/orders/${encodeURIComponent(orderId)}/shipments/${encodeURIComponent(shipmentId)}/packing-slip.pdf`)
}

/** The packing slips of several orders in one PDF (Te picken); the server remembers they were printed. */
export function downloadPrePickSlips(ids: string[], client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/orderpick/packing-slips', undefined, 'POST', undefined, { ids })
}

/**
 * The DPD label: made the first time (a paid parcel), printed again from storage afterwards. After a lost answer the server
 * asks first (409 `label_pending`); `confirmPending` says that DPD was checked and has no parcel.
 */
export function downloadLabel(orderId: string, shipmentId: string, confirmPending = false, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/orderpick/orders/${encodeURIComponent(orderId)}/shipments/${encodeURIComponent(shipmentId)}/label`, undefined, 'POST', undefined, confirmPending ? { confirm_pending: true } : undefined)
}

/** First data of the Orderpick screen. */
export const pickListPreload = preloaded(() => fetchPickList())

const SHIPPING_LABELS: Record<string, string> = { dpd: 'DPD', pallet: 'Pallet', eigen: 'Eigen transport', ophalen: 'Afhalen' }

export function shippingLabel(method: string): string {
  return SHIPPING_LABELS[method] ?? method
}

/**
 * Whether a scanned code belongs to a line: exact, ignoring capitals and spaces around it. An EAN-13 scanned as
 * UPC-A (without the leading zero) or the other way round also matches.
 */
export function scanMatches(line: Pick<PickLine, 'scan_codes'>, scanned: string): boolean {
  const code = scanned.trim().toUpperCase()
  if (code === '') return false
  return line.scan_codes.some((candidate) => {
    const known = candidate.toUpperCase()
    return known === code || (/^\d+$/.test(code) && /^\d+$/.test(known) && known.replace(/^0+/, '') === code.replace(/^0+/, ''))
  })
}

export const backorderLineSchema = z.object({
  order_id: z.guid(),
  order_number: z.string(),
  ordered_at: z.string(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  ordered: z.int(),
  shipped: z.int(),
  remaining: z.int(),
  ready: z.int(),
  reason: z.nullable(z.string()),
  since: z.nullable(z.string()),
})
export type BackorderLine = z.infer<typeof backorderLineSchema>

const backorderListSchema = z.object({ data: z.array(backorderLineSchema), truncated: z.boolean() })

/** Open lines of partly shipped orders (right voorraad). */
export function fetchBackorders(client: ApiClient = api): Promise<z.infer<typeof backorderListSchema>> {
  return client.request('/api/orderpick/backorders', { schema: backorderListSchema })
}

export const backordersPreload = preloaded(() => fetchBackorders())
