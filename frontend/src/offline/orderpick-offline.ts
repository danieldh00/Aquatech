import { ApiError } from '@/api/errors'
import type { CountLine, OpenCount } from '@/api/blind-counts'
import type { BackorderChoice, PickList, PickOrder } from '@/api/orderpick'

/**
 * Offline working in the orderpick app (as the old app, ADR 0017 and 0082): the warehouse has spots without reception.
 * Everything is in the browser's localStorage and per signed-in user:
 *
 * - a read cache: the pick list, the orders (the list screen fetches the first 30 in advance), the running count and the
 *   lines of its locations. Shown with a notice when the server cannot be reached; no prices or addresses are in it;
 * - a queue of picks and counted quantities made without a connection. A count carries its own `client_id` (sending it
 *   again never counts twice); a pick carries the shipment count the screen knew, so a second send of an already
 *   shipped pick is refused (409 `changed`) and shows in the queue for the user to throw away.
 *
 * The read cache is wiped on sign-out (prefix `aquatech_offline_`, see `signOut` in session.ts); the queue stays because
 * it holds work that is not sent yet, and only the same user ever sees or sends it. Packing slip and label need the
 * server and are not offline.
 */

export const PICK_PREFIX = 'aquatech_offline_orderpick:'
export const COUNT_PREFIX = 'aquatech_offline_counts:'
const ORDER_LIMIT = 40
const LINES_LIMIT = 60

interface Cached<T> {
  at: string
  value: T
}

export type QueuedWork =
  | {
      kind: 'pick'
      clientId: string
      orderId: string
      orderNumber: string
      lines: { line_id: string; qty: number }[]
      shipmentCount: number
      backorder: BackorderChoice[]
      /** Tracking code of the GO! label that was already made; it goes with the shipment. */
      trackingCode?: string
      /** The picker confirmed to finish the order a colleague was picking. */
      takeOver?: boolean
      queuedAt: string
      error?: string
    }
  | {
      kind: 'count'
      clientId: string
      countId: string
      lineId: string
      lineName: string
      quantity: string
      countedAt: string
      queuedAt: string
      error?: string
    }

function store(): Storage | null {
  try {
    return typeof localStorage === 'undefined' ? null : localStorage
  } catch {
    return null
  }
}

function read<T>(key: string, fallback: T): T {
  const raw = store()?.getItem(key)
  if (!raw) return fallback
  try {
    return JSON.parse(raw) as T
  } catch {
    return fallback
  }
}

function write(key: string, value: unknown): void {
  try {
    store()?.setItem(key, JSON.stringify(value))
  } catch {
    // Storage full or blocked: the screens still work online.
  }
}

const pickKey = (userId: string): string => `${PICK_PREFIX}${userId}`
const countKey = (userId: string): string => `${COUNT_PREFIX}${userId}`
const queueKey = (userId: string): string => `aquatech_wachtrij_orderpick:${userId}`

/** True for an error that means "no connection" (no answer at all), as opposed to a refusal by the server. */
export function isOffline(error: unknown): boolean {
  return error instanceof ApiError && error.status === 0
}

// ---- read cache: picking ----
interface PickCache {
  list: Cached<PickList> | null
  orders: Record<string, Cached<PickOrder>>
}

function pickCache(userId: string): PickCache {
  return read<PickCache>(pickKey(userId), { list: null, orders: {} })
}

export function rememberPickList(userId: string, list: PickList, now = new Date()): void {
  write(pickKey(userId), { ...pickCache(userId), list: { at: now.toISOString(), value: list } })
}

export function cachedPickList(userId: string): Cached<PickList> | null {
  return pickCache(userId).list
}

/** Keeps a fetched order; the oldest beyond the limit drop off. */
export function rememberPickOrder(userId: string, order: PickOrder, now = new Date()): void {
  const cache = pickCache(userId)
  const orders = { ...cache.orders, [order.id]: { at: now.toISOString(), value: order } }
  const newest = Object.entries(orders).sort(([, left], [, right]) => right.at.localeCompare(left.at)).slice(0, ORDER_LIMIT)
  write(pickKey(userId), { ...cache, orders: Object.fromEntries(newest) })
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
  return read<CountCache>(countKey(userId), { open: null, lines: {} })
}

const linesKey = (countId: string, location: string): string => `${countId}|${location}`

export function rememberOpenCount(userId: string, count: OpenCount | null, now = new Date()): void {
  write(countKey(userId), { ...countCache(userId), open: { at: now.toISOString(), value: count } })
}

export function cachedOpenCount(userId: string): Cached<OpenCount | null> | null {
  return countCache(userId).open
}

export function rememberCountLines(userId: string, countId: string, location: string, lines: CountLine[], now = new Date()): void {
  const cache = countCache(userId)
  const all = { ...cache.lines, [linesKey(countId, location)]: { at: now.toISOString(), value: lines } }
  const newest = Object.entries(all).sort(([, left], [, right]) => right.at.localeCompare(left.at)).slice(0, LINES_LIMIT)
  write(countKey(userId), { ...cache, lines: Object.fromEntries(newest) })
}

export function cachedCountLines(userId: string, countId: string, location: string): Cached<CountLine[]> | null {
  return countCache(userId).lines[linesKey(countId, location)] ?? null
}

// ---- the queue ----
export function queuedWork(userId: string): QueuedWork[] {
  return read<QueuedWork[]>(queueKey(userId), [])
}

/** Puts work in the queue; work with a client id that is already queued is not added twice. */
export function enqueueWork(userId: string, work: QueuedWork): void {
  const all = queuedWork(userId)
  if (all.some((queued) => queued.clientId === work.clientId)) return
  write(queueKey(userId), [...all, work])
}

export function dropWork(userId: string, clientId: string): void {
  write(queueKey(userId), queuedWork(userId).filter((work) => work.clientId !== clientId))
}

function markFailed(userId: string, clientId: string, message: string): void {
  write(queueKey(userId), queuedWork(userId).map((work) => (work.clientId === clientId ? { ...work, error: message } : work)))
}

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

export interface FlushResult {
  sent: number
  failed: number
  /** Still no connection: the rest stays in the queue for the next attempt. */
  offline: boolean
}

/** A server error, an expired session or too many requests at once: not the work's fault, so it is tried again next round. */
function retryLater(error: unknown): boolean {
  return error instanceof ApiError && (error.status >= 500 || error.status === 401 || error.status === 419 || error.status === 429)
}

let running: Promise<FlushResult> | null = null

/**
 * Sends the queued work of this user, oldest first. Work the server refuses (a changed order, a closed count) stays in
 * the queue with the reason, so the user sees it and can throw it away; it is not sent again by itself. No connection,
 * a server error or an expired session stops the round. Only one round runs at a time.
 */
export function flushWork(userId: string, send: Senders): Promise<FlushResult> {
  running ??= (async () => {
    const result: FlushResult = { sent: 0, failed: 0, offline: false }
    for (const work of queuedWork(userId)) {
      if (work.error !== undefined) continue
      try {
        if (work.kind === 'pick') await send.pick(work)
        else await send.count(work)
        dropWork(userId, work.clientId)
        result.sent += 1
      } catch (error) {
        if (isOffline(error) || retryLater(error)) {
          result.offline = true
          break
        }
        markFailed(userId, work.clientId, error instanceof ApiError ? error.userMessage : 'Onbekende fout')
        result.failed += 1
      }
    }
    return result
  })().finally(() => {
    running = null
  })
  return running
}
