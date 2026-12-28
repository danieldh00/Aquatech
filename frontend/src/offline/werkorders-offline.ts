import type { HoursInput, MaterialInput, MyDay, WorkOrder } from '@/api/workorders'

import { newest, OFFLINE_PREFIX, readStored, workQueue, writeStored, type Cached, type FlushResult, type Queued } from './queue'

export { isOffline } from './queue'

/**
 * Offline working on work orders (ADR 0082): a read cache (the last fetched work orders and the last "Vandaag", shown with
 * a notice when the server cannot be reached) and the queue of hours and material booked without a connection. Storage,
 * queue and sending: queue.ts; the shell sends and shows what waits: pending.ts.
 */

const CACHE_LIMIT = 30

export type QueuedBooking = Queued & { workOrderId: string; workOrderNumber: string } & (
  | { kind: 'hours'; input: HoursInput }
  | { kind: 'material'; input: MaterialInput }
)

const cacheKey = (userId: string): string => `${OFFLINE_PREFIX}werkorders:${userId}`
const dayKey = (userId: string): string => `${OFFLINE_PREFIX}vandaag:${userId}`
const queue = workQueue<QueuedBooking>('werkorders')

/** Keeps a fetched work order for offline reading; the oldest drop off after `CACHE_LIMIT`. */
export function rememberWorkOrder(userId: string, workOrder: WorkOrder, now = new Date()): void {
  const cached = readStored<Record<string, Cached<WorkOrder>>>(cacheKey(userId), {})
  writeStored(cacheKey(userId), newest({ ...cached, [workOrder.id]: { at: now.toISOString(), value: workOrder } }, CACHE_LIMIT))
}

/** The last fetched version of a work order, or null. */
export function cachedWorkOrder(userId: string, id: string): Cached<WorkOrder> | null {
  return readStored<Record<string, Cached<WorkOrder>>>(cacheKey(userId), {})[id] ?? null
}

/** Keeps the last "Vandaag" for offline reading. */
export function rememberMyDay(userId: string, day: MyDay, now = new Date()): void {
  writeStored(dayKey(userId), { at: now.toISOString(), value: day })
}

/** The last fetched "Vandaag", or null. */
export function cachedMyDay(userId: string): Cached<MyDay> | null {
  return readStored<Cached<MyDay> | null>(dayKey(userId), null)
}

/** The bookings of this user that wait for a connection, optionally only for one work order. */
export function queuedBookings(userId: string, workOrderId?: string): QueuedBooking[] {
  const all = queue.items(userId)
  return workOrderId === undefined ? all : all.filter((booking) => booking.workOrderId === workOrderId)
}

export const enqueueBooking = queue.add
export const dropBooking = queue.drop

export interface Senders {
  hours(workOrderId: string, input: HoursInput): Promise<unknown>
  material(workOrderId: string, input: MaterialInput): Promise<unknown>
}

/** Sends the queued bookings with the key they were made with, so one that already arrived is not booked again. */
export function flushBookings(userId: string, send: Senders): Promise<FlushResult> {
  return queue.flush(userId, (booking) => (booking.kind === 'hours'
    ? send.hours(booking.workOrderId, { ...booking.input, client_id: booking.clientId })
    : send.material(booking.workOrderId, { ...booking.input, client_id: booking.clientId })))
}
