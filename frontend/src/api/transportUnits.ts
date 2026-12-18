import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the shipment units of a transport order (Melding: TAK-0035): pallets, colli and envelopes with measures
 * in whole millimetres and weight per piece in grams, the warnings against the limits of the carrier's service, a
 * proposal from the order lines and the stacking options when colli are taped together.
 */

export const UNIT_KINDS = [
  { value: 'colli', label: 'Colli / doos' },
  { value: 'europallet', label: 'Europallet 120×80' },
  { value: 'blokpallet', label: 'Blokpallet 120×100' },
  { value: 'envelop', label: 'Envelop' },
  { value: 'anders', label: 'Anders' },
] as const
export type UnitKind = (typeof UNIT_KINDS)[number]['value']

/** Fixed footprint of a pallet in millimetres. */
export const PALLET_SIZES: Partial<Record<UnitKind, [number, number]>> = { europallet: [1200, 800], blokpallet: [1200, 1000] }

const pieceSchema = z.object({
  kind: z.enum(['europallet', 'blokpallet', 'colli', 'envelop', 'anders']),
  quantity: z.int(),
  length_mm: z.nullable(z.int()),
  width_mm: z.nullable(z.int()),
  height_mm: z.nullable(z.int()),
  weight_grams: z.nullable(z.int()),
  contents: z.string(),
})
export type UnitPiece = z.infer<typeof pieceSchema>

const unitSchema = z.extend(pieceSchema, { parts: z.array(pieceSchema) })
export type ShipmentUnit = z.infer<typeof unitSchema>

const warningSchema = z.object({ index: z.int(), message: z.string(), split_into: z.nullable(z.int()) })
export type UnitWarning = z.infer<typeof warningSchema>

const unitsSchema = z.object({
  transport_order_id: z.guid(),
  units: z.array(unitSchema),
  limits: z.object({
    max_girth_mm: z.nullable(z.int()),
    max_length_mm: z.nullable(z.int()),
    max_weight_grams: z.nullable(z.int()),
    max_pallet_weight_grams: z.nullable(z.int()),
  }),
  warnings: z.array(warningSchema),
})
export type TransportUnits = z.infer<typeof unitsSchema>

const proposalSchema = z.object({ units: z.array(unitSchema), missing: z.array(z.string()), warnings: z.array(warningSchema) })
export type UnitProposal = z.infer<typeof proposalSchema>

const stackingSchema = z.object({
  options: z.array(z.object({ label: z.string(), length_mm: z.int(), width_mm: z.int(), height_mm: z.int(), girth_mm: z.int() })),
})
export type Stacking = z.infer<typeof stackingSchema>['options'][number]

const unitsPath = (id: string): string => `/api/purchasing/transport-orders/${encodeURIComponent(id)}/units`

/** The shipment units of a transport order with the warnings. */
export async function fetchTransportUnits(id: string, client: ApiClient = api): Promise<TransportUnits> {
  return client.request(unitsPath(id), { schema: unitsSchema })
}

/** Replaces the shipment units of a transport order. */
export async function saveTransportUnits(id: string, units: ShipmentUnit[], client: ApiClient = api): Promise<TransportUnits> {
  return client.request(unitsPath(id), { method: 'PUT', body: { units }, schema: unitsSchema })
}

/** A proposal from the order lines behind the transport order; nothing is saved. */
export async function suggestTransportUnits(id: string, client: ApiClient = api): Promise<UnitProposal> {
  return client.request(`${unitsPath(id)}/suggest`, { method: 'POST', schema: proposalSchema })
}

/** The ways to tape pieces together into one collo, smallest girth first. */
export async function stackPieces(pieces: { length_mm: number, width_mm: number, height_mm: number }[], client: ApiClient = api): Promise<Stacking[]> {
  return (await client.request('/api/purchasing/transport-units/stack', { method: 'POST', body: { pieces }, schema: stackingSchema })).options
}

/** Girth in millimetres: the longest side plus twice each of the other two; null when a side is missing. */
export function girthOf(unit: { length_mm: number | null, width_mm: number | null, height_mm: number | null }): number | null {
  if (unit.length_mm === null || unit.width_mm === null || unit.height_mm === null) return null
  const sides = [unit.length_mm, unit.width_mm, unit.height_mm].sort((left, right) => right - left)
  return (sides[0] ?? 0) + 2 * (sides[1] ?? 0) + 2 * (sides[2] ?? 0)
}
