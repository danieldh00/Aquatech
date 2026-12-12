import { ApiError } from '@/api/errors'
import type { HoursInput, MaterialInput, MyDay, WorkOrder } from '@/api/workorders'

/**
 * Offline working on work orders (ADR 0082). Two parts, both in the browser's localStorage and both per signed-in user:
 *
 * - a read cache: the last fetched work orders and the last "Vandaag", shown with a notice when the server cannot be
 *   reached;
 * - a queue of hours and material bookings made without a connection. Every booking carries its own `client_id`, so
 *   sending it again never books twice (the API returns the existing line). The queue is sent when the browser is
 *   online again, or when a work order screen or Vandaag opens.
 *
 * The read cache is wiped on sign-out (`signOut` in session.ts, same prefix); the queue stays, because it holds work that is not sent
 * yet, and only the same user ever sees or sends it.
 */

export const OFFLINE_PREFIX = 'aquatech_offline_'
const CACHE_LIMIT = 30

export type QueuedBooking =
  | { kind: 'hours'; clientId: string; workOrderId: string; workOrderNumber: string; input: HoursInput; queuedAt: string; error?: string }
  | { kind: 'material'; clientId: string; workOrderId: string; workOrderNumber: string; input: MaterialInput; queuedAt: string; error?: string }

interface Cached<T> {
  at: string
  value: T
}

interface Storage {
  getItem(key: string): string | null
  setItem(key: string, value: string): void
  removeItem(key: string): void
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
    // Storage full or blocked: the screen still works online, only offline reading is missing.
  }
}

const cacheKey = (userId: string): string => `${OFFLINE_PREFIX}werkorders:${userId}`
const dayKey = (userId: string): string => `${OFFLINE_PREFIX}vandaag:${userId}`
const queueKey = (userId: string): string => `aquatech_wachtrij_werkorders:${userId}`

/** True for an error that means "no connection" (no answer at all), as opposed to a refusal by the server. */
export function isOffline(error: unknown): boolean {
  return error instanceof ApiError && error.status === 0
}

/** Keeps a fetched work order for offline reading; the oldest drop off after `CACHE_LIMIT`. */
export function rememberWorkOrder(userId: string, workOrder: WorkOrder, now = new Date()): void {
  const cached = read<Record<string, Cached<WorkOrder>>>(cacheKey(userId), {})
  cached[workOrder.id] = { at: now.toISOString(), value: workOrder }
  const newest = Object.entries(cached)
    .sort(([, left], [, right]) => right.at.localeCompare(left.at))
    .slice(0, CACHE_LIMIT)
  write(cacheKey(userId), Object.fromEntries(newest))
}

/** The last fetched version of a work order, or null. */
export function cachedWorkOrder(userId: string, id: string): Cached<WorkOrder> | null {
  return read<Record<string, Cached<WorkOrder>>>(cacheKey(userId), {})[id] ?? null
}

/** Keeps the last "Vandaag" for offline reading. */
export function rememberMyDay(userId: string, day: MyDay, now = new Date()): void {
  write(dayKey(userId), { at: now.toISOString(), value: day })
}

/** The last fetched "Vandaag", or null. */
export function cachedMyDay(userId: string): Cached<MyDay> | null {
  return read<Cached<MyDay> | null>(dayKey(userId), null)
}

/** The bookings of this user that wait for a connection, optionally only for one work order. */
export function queuedBookings(userId: string, workOrderId?: string): QueuedBooking[] {
  const all = read<QueuedBooking[]>(queueKey(userId), [])
  return workOrderId === undefined ? all : all.filter((booking) => booking.workOrderId === workOrderId)
}

/** Puts a booking in the queue. A booking with a client id that is already queued is not added twice. */
export function enqueueBooking(userId: string, booking: QueuedBooking): void {
  const all = queuedBookings(userId)
  if (all.some((queued) => queued.clientId === booking.clientId)) return
  write(queueKey(userId), [...all, booking])
}

/** Removes one booking from the queue (sent, or thrown away by the user). */
export function dropBooking(userId: string, clientId: string): void {
  write(
    queueKey(userId),
    queuedBookings(userId).filter((booking) => booking.clientId !== clientId),
  )
}

function markFailed(userId: string, clientId: string, message: string): void {
  write(
    queueKey(userId),
    queuedBookings(userId).map((booking) => (booking.clientId === clientId ? { ...booking, error: message } : booking)),
  )
}

export interface Senders {
  hours(workOrderId: string, input: HoursInput): Promise<unknown>
  material(workOrderId: string, input: MaterialInput): Promise<unknown>
}

export interface FlushResult {
  sent: number
  failed: number
  /** Still no connection: the rest stays in the queue for the next attempt. */
  offline: boolean
}

/** A server error, an expired session or too many requests at once (429): not the booking's fault, so it is tried again next round. */
function retryLater(error: unknown): boolean {
  return error instanceof ApiError && (error.status >= 500 || error.status === 401 || error.status === 419 || error.status === 429)
}

let running: Promise<FlushResult> | null = null

/**
 * Sends the queued bookings of this user, oldest first. A booking the server refuses (closed work order, unknown
 * article, …) stays in the queue with the reason, so the user sees it and can throw it away; it is not sent again by
 * itself. No connection, a server error or an expired session stops the round; it is tried again later. Only one round runs at a time.
 */
export function flushBookings(userId: string, send: Senders): Promise<FlushResult> {
  running ??= (async () => {
    const result: FlushResult = { sent: 0, failed: 0, offline: false }
    for (const booking of queuedBookings(userId)) {
      if (booking.error !== undefined) continue
      try {
        if (booking.kind === 'hours') {
          await send.hours(booking.workOrderId, { ...booking.input, client_id: booking.clientId })
        } else {
          await send.material(booking.workOrderId, { ...booking.input, client_id: booking.clientId })
        }
        dropBooking(userId, booking.clientId)
        result.sent += 1
      } catch (error) {
        if (isOffline(error) || retryLater(error)) {
          result.offline = true
          break
        }
        markFailed(userId, booking.clientId, error instanceof ApiError ? error.userMessage : 'Onbekende fout')
        result.failed += 1
      }
    }
    return result
  })().finally(() => {
    running = null
  })
  return running
}
