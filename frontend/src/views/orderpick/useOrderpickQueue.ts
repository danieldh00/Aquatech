import { reactive } from 'vue'

import { recordBlindCount } from '@/api/blind-counts'
import { pickOrder } from '@/api/orderpick'
import { dropWork, flushWork, queuedWork, type QueuedWork } from '@/offline/orderpick-offline'
import { session } from '@/session'

/**
 * The queue of work done without a connection, shared by the orderpick screens (ADR 0142): what waits, a flush that runs
 * when the browser is online again or a screen opens, and `tick`, which changes after something was sent so screens can
 * reload what they show.
 */
export const queueState = reactive<{ items: QueuedWork[]; flushing: boolean; tick: number }>({ items: [], flushing: false, tick: 0 })

export function userId(): string {
  return session.user?.id ?? ''
}

export function refreshQueue(): void {
  queueState.items = userId() === '' ? [] : queuedWork(userId())
}

/** Sends what waits; screens reload (`tick`) when something went through. */
export async function flushQueue(): Promise<void> {
  const id = userId()
  if (id === '' || queueState.flushing || !queuedWork(id).some((work) => work.error === undefined)) {
    refreshQueue()
    return
  }
  queueState.flushing = true
  try {
    const result = await flushWork(id, {
      pick: (work) => pickOrder(work.orderId, work.lines, work.shipmentCount, work.backorder, work.clientId, undefined, work.trackingCode, work.takeOver),
      count: (work) => recordBlindCount(work.countId, work.lineId, work.quantity, work.clientId, work.countedAt),
    })
    if (result.sent > 0 || result.failed > 0) queueState.tick += 1
  } finally {
    queueState.flushing = false
    refreshQueue()
  }
}

export function discardWork(clientId: string): void {
  dropWork(userId(), clientId)
  refreshQueue()
  queueState.tick += 1
}
