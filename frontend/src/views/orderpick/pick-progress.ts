import type { BackorderReason, PickOrder } from '@/api/orderpick'

/**
 * What a picker has done on an order so far, kept on the device so a reload or an app update costs nothing (Melding:
 * TAK-0530). Per signed-in user and per order, for one day, and only while the order has the same shipments. There are no
 * customer details or prices in it.
 */

export type LineState = 'open' | 'ok' | 'missing'

export interface PickProgress {
  states: Record<string, LineState>
  quantities: Record<string, string>
  scanned: Record<string, boolean>
  reasons: Record<string, BackorderReason>
  actualStock: Record<string, string>
}

interface Saved extends PickProgress {
  shipmentCount: number
  /** What could be delivered per line when this was saved. */
  ready: Record<string, number>
  savedAt: number
}

const DAY_MS = 24 * 60 * 60 * 1000
const storageKey = (userId: string): string => `aquatech_orderpick_progress:${userId}`

/** The saved orders of this user that are not older than a day. */
function readAll(userId: string): Record<string, Saved> {
  try {
    const all = JSON.parse(localStorage.getItem(storageKey(userId)) ?? '{}') as Record<string, Saved>
    return Object.fromEntries(Object.entries(all).filter(([, saved]) => Date.now() - saved.savedAt <= DAY_MS))
  } catch {
    return {}
  }
}

function writeAll(userId: string, all: Record<string, Saved>): void {
  try {
    if (Object.keys(all).length === 0) localStorage.removeItem(storageKey(userId))
    else localStorage.setItem(storageKey(userId), JSON.stringify(all))
  } catch {
    // Storage full or blocked: the screen keeps working.
  }
}

export function savePickProgress(userId: string, order: PickOrder, progress: PickProgress): void {
  if (userId === '') return
  const ready = Object.fromEntries(order.lines.map((line) => [line.id, line.ready]))
  writeAll(userId, { ...readAll(userId), [order.id]: { ...progress, shipmentCount: order.shipment_count, ready, savedAt: Date.now() } })
}

export function clearPickProgress(userId: string, orderId: string): void {
  if (userId === '') return
  writeAll(userId, Object.fromEntries(Object.entries(readAll(userId)).filter(([id]) => id !== orderId)))
}

/**
 * Puts the saved work back into `start`, the state of a freshly loaded order. A line whose stock changed in such a way that
 * the choice no longer fits (fewer pieces than were picked, or stock for a line that had none) starts again.
 */
export function restorePickProgress(userId: string, order: PickOrder, start: PickProgress): PickProgress {
  const saved = userId === '' ? undefined : readAll(userId)[order.id]
  if (saved?.shipmentCount !== order.shipment_count) return start
  const result: PickProgress = { ...start, states: { ...start.states }, quantities: { ...start.quantities }, scanned: { ...start.scanned }, reasons: { ...start.reasons }, actualStock: { ...start.actualStock } }
  for (const line of order.lines) {
    const state = saved.states[line.id]
    const quantity = saved.quantities[line.id]
    if (state === undefined || quantity === undefined || line.ready > (saved.ready[line.id] ?? 0) || Number(quantity) > line.ready) continue
    result.states[line.id] = line.ready <= 0 ? 'missing' : state
    result.quantities[line.id] = quantity
    if (saved.scanned[line.id] === true) result.scanned[line.id] = true
    const reason = saved.reasons[line.id]
    if (reason !== undefined) result.reasons[line.id] = reason
    const actual = saved.actualStock[line.id]
    if (actual !== undefined) result.actualStock[line.id] = actual
  }
  return result
}
