import { reactive } from 'vue'

import { recordBlindCount } from '@/api/blind-counts'
import { pickOrder } from '@/api/orderpick'
import { addHours, addMaterial } from '@/api/workorders'
import { session } from '@/session'

import { dropWork, enqueueWork, flushWork, queuedWork, type QueuedWork } from './orderpick-offline'
import { isOffline } from './queue'
import { dropBooking, enqueueBooking, flushBookings, queuedBookings, type QueuedBooking } from './werkorders-offline'

/**
 * Everything this user did without a connection and that is still on the device (Melding: TAK-0542): hours and material on
 * work orders, picks and counts. The shell of the app and of the mobile app shows it (PendingWork.vue) and sends it: on
 * start, when the browser is online again, on another screen and when the app comes back to the front. Screens only add
 * work and follow this list.
 */
export const pending = reactive<{
  bookings: QueuedBooking[]
  work: QueuedWork[]
  /** Goes up after a pick or count was sent, refused or thrown away: the orderpick screens then read again. */
  tick: number
}>({ bookings: [], work: [], tick: 0 })

// Whatever can put work in the queue has the list that sends it in memory before the connection goes: `/app/` has no
// service worker, so PendingHost.vue could not fetch it at that moment.
void import('./PendingWork.vue').catch(() => undefined)

/** Id of the signed-in user, or '' without one. */
export function userId(): string {
  return session.user?.id ?? ''
}

/** Reads the queues of this user again. */
export function refreshPending(): void {
  const id = userId()
  pending.bookings = id === '' ? [] : queuedBookings(id)
  pending.work = id === '' ? [] : queuedWork(id)
}

const waits = (work: { error?: string }): boolean => work.error === undefined

async function round(): Promise<void> {
  const id = userId()
  refreshPending()
  if (id === '') return
  try {
    if (pending.bookings.some(waits)) await flushBookings(id, { hours: addHours, material: addMaterial })
    if (!pending.work.some(waits)) return
    const result = await flushWork(id, {
      pick: (work) => pickOrder(work.orderId, work.lines, work.shipmentCount, work.backorder, work.clientId, undefined, work.trackingCode, work.takeOver),
      count: (work) => recordBlindCount(work.countId, work.lineId, work.quantity, work.clientId, work.countedAt),
    })
    if (result.sent > 0 || result.failed > 0) pending.tick += 1
  } finally {
    refreshPending()
  }
}

let running: Promise<void> | null = null

/** Sends what waits for a connection. A call during a round waits for that round. */
export function sendPending(): Promise<void> {
  running ??= round().finally(() => { running = null })
  return running
}

/** What a screen adds: the queue notes the moment itself. */
type New<Work> = Work extends unknown ? Omit<Work, 'queuedAt'> : never

/**
 * Keeps a booking that failed for want of a connection. False when it failed for another reason or the device cannot
 * keep it: the screen then shows the error and leaves what was typed.
 */
export function keepBooking(error: unknown, booking: New<QueuedBooking>): boolean {
  return keep(error, (id, queuedAt) => enqueueBooking(id, { ...booking, queuedAt }))
}

/** The same for a pick or a count. */
export function keepWork(error: unknown, work: New<QueuedWork>): boolean {
  return keep(error, (id, queuedAt) => enqueueWork(id, { ...work, queuedAt }))
}

function keep(error: unknown, add: (userId: string, queuedAt: string) => boolean): boolean {
  if (!isOffline(error) || userId() === '') return false
  const kept = add(userId(), new Date().toISOString())
  refreshPending()
  return kept
}

/** Throws away a booking that the server refused. */
export function discardBooking(clientId: string): void {
  dropBooking(userId(), clientId)
  refreshPending()
}

/** Throws away a pick or count that the server refused. */
export function discardWork(clientId: string): void {
  dropWork(userId(), clientId)
  refreshPending()
  pending.tick += 1
}
