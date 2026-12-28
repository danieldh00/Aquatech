import type { CountLine, OpenCount } from '@/api/blind-counts'
import type { BackorderChoice, PickList, PickOrder } from '@/api/orderpick'

import { newest, OFFLINE_PREFIX, readStored, workQueue, writeStored, type Cached, type FlushResult, type Queued } from './queue'

export { isOffline } from './queue'

/**
 * Offline working in the orderpick app (as the old app, ADR 0017 and 0082): the warehouse has spots without reception.
 *
 * - a read cache: the pick list, the orders (the list screen fetches the first 30 in advance), the running count and the
 *   lines of its locations. Shown with a notice when the server cannot be reached; no prices or addresses are in it;
 * - a queue of picks and counted quantities made without a connection. A count carries its own `client_id` (sending it
 *   again never counts twice); a pick carries the shipment count the screen knew, so a second send of an already
 *   shipped pick is refused (409 `changed`) and shows in the queue for the user to throw away.
 *
 * Packing slip and label need the server and are not offline. Storage, queue and sending: queue.ts.
 */

const ORDER_LIMIT = 40
const LINES_LIMIT = 60

export type QueuedWork = Queued & (
  | {
      kind: 'pick'
      orderId: string
      orderNumber: string
      lines: { line_id: string; qty: number }[]
      shipmentCount: number
      backorder: BackorderChoice[]
      /** Tracking code of the GO! label that was already made; it goes with the shipment. */
      trackingCode?: string
      /** The picker confirmed to finish the order a colleague was picking. */
      takeOver?: boolean
    }
  | {
      kind: 'count'
      countId: string
      lineId: string
      lineName: string
      quantity: string
      countedAt: string
    }
)

const pickKey = (userId: string): string => `${OFFLINE_PREFIX}orderpick:${userId}`
const countKey = (userId: string): string => `${OFFLINE_PREFIX}counts:${userId}`
const queue = workQueue<QueuedWork>('orderpick')

// ---- read cache: picking ----
interface PickCache {
  list: Cached<PickList> | null
  orders: Record<string, Cached<PickOrder>>
}

function pickCache(userId: string): PickCache {
  return readStored<PickCache>(pickKey(userId), { list: null, orders: {} })
}

export function rememberPickList(userId: string, list: PickList, now = new Date()): void {
  writeStored(pickKey(userId), { ...pickCache(userId), list: { at: now.toISOString(), value: list } })
}

export function cachedPickList(userId: string): Cached<PickList> | null {
  return pickCache(userId).list
}

/** Keeps a fetched order; the oldest beyond the limit drop off. */
export function rememberPickOrder(userId: string, order: PickOrder, now = new Date()): void {
  const cache = pickCache(userId)
  const orders = { ...cache.orders, [order.id]: { at: now.toISOString(), value: order } }
  writeStored(pickKey(userId), { ...cache, orders: newest(orders, ORDER_LIMIT) })
}

export function cachedPickOrder(userId: string, id: string): Cached<PickOrder> | null {
  return pickCache(userId).orders[id] ?? null
}

// ---- read cache: counting ----
interface CountCache {
  open: Cached<OpenCount | null> | null
  lines: Record<string, Cached<CountLine[]>>
}

function countCache(userId: string): CountCache {
  return readStored<CountCache>(countKey(userId), { open: null, lines: {} })
}

const linesKey = (countId: string, location: string): string => `${countId}|${location}`

export function rememberOpenCount(userId: string, count: OpenCount | null, now = new Date()): void {
  writeStored(countKey(userId), { ...countCache(userId), open: { at: now.toISOString(), value: count } })
}

export function cachedOpenCount(userId: string): Cached<OpenCount | null> | null {
  return countCache(userId).open
}

export function rememberCountLines(userId: string, countId: string, location: string, lines: CountLine[], now = new Date()): void {
  const cache = countCache(userId)
  const all = { ...cache.lines, [linesKey(countId, location)]: { at: now.toISOString(), value: lines } }
  writeStored(countKey(userId), { ...cache, lines: newest(all, LINES_LIMIT) })
}

export function cachedCountLines(userId: string, countId: string, location: string): Cached<CountLine[]> | null {
  return countCache(userId).lines[linesKey(countId, location)] ?? null
}

// ---- the queue ----
export const queuedWork = queue.items
export const enqueueWork = queue.add
export const dropWork = queue.drop

/** The ids of orders with a queued pick: the list hides them until they are sent. */
export function queuedPickOrderIds(userId: string): Set<string> {
  return new Set(queuedWork(userId).flatMap((work) => (work.kind === 'pick' ? [work.orderId] : [])))
}

/** The queued counted quantity per line of a count (the cached lines do not know it yet). */
export function queuedCounts(userId: string, countId: string): Map<string, string> {
  return new Map(queuedWork(userId).flatMap((work) => (work.kind === 'count' && work.countId === countId ? [[work.lineId, work.quantity] as const] : [])))
}

export interface Senders {
  pick(work: Extract<QueuedWork, { kind: 'pick' }>): Promise<unknown>
  count(work: Extract<QueuedWork, { kind: 'count' }>): Promise<unknown>
}

export function flushWork(userId: string, send: Senders): Promise<FlushResult> {
  return queue.flush(userId, (work) => (work.kind === 'pick' ? send.pick(work) : send.count(work)))
}
