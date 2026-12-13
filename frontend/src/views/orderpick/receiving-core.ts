import type { ReceiptLine, ReceiptOrder } from '@/api/receipts'
import { scanMatches } from '@/api/orderpick'

/**
 * The state of a goods receipt on the screen (no DOM, no network): per line what was counted, which line is next and
 * the body of the receive call. Quantities are numbers on three decimals here and decimal text on the wire.
 */

export type ReceiptStatus = 'pending' | 'received' | 'skipped'

export interface ReceiptLineState {
  status: ReceiptStatus
  qty: number
  scanned: boolean
}

export type ReceiptStates = Record<string, ReceiptLineState>

export const MAX_QTY = 1_000_000

export function round3(value: number): number {
  return Math.round(value * 1000) / 1000
}

/** Lines with something still open. */
export function receivableLines(order: ReceiptOrder): ReceiptLine[] {
  return order.lines.filter((line) => Number(line.open) > 0)
}

/** Every open line starts pending with its full open quantity filled in. */
export function initialStates(order: ReceiptOrder): ReceiptStates {
  const states: ReceiptStates = {}
  for (const line of receivableLines(order)) states[line.id] = { status: 'pending', qty: Number(line.open), scanned: false }
  return states
}

/** A typed quantity inside the limits: 0 or positive, at most MAX_QTY, three decimals (more than open is allowed). */
export function clampQuantity(quantity: unknown): number {
  const wanted = Number(quantity)
  if (!Number.isFinite(wanted) || wanted <= 0) return 0
  return round3(Math.min(wanted, MAX_QTY))
}

/** The line a scanned code belongs to; a pending line goes before a handled one. */
export function findLine(order: ReceiptOrder, states: ReceiptStates, scanned: string, currentId: string | null = null): { line: ReceiptLine; open: boolean } | null {
  const matches = receivableLines(order).filter((line) => scanMatches(line, scanned))
  const isOpen = (line: ReceiptLine): boolean => states[line.id]?.status === 'pending'
  const line = matches.find((entry) => entry.id === currentId && isOpen(entry)) ?? matches.find(isOpen) ?? matches[0]
  return line === undefined ? null : { line, open: isOpen(line) }
}

/** The next pending line after a line, then from the top; null when everything is handled. */
export function nextOpenLine(order: ReceiptOrder, states: ReceiptStates, afterId: string | null = null): ReceiptLine | null {
  const lines = receivableLines(order)
  const isOpen = (line: ReceiptLine): boolean => states[line.id]?.status === 'pending'
  const position = afterId === null ? -1 : lines.findIndex((line) => line.id === afterId)
  return lines.slice(position + 1).find(isOpen) ?? lines.find(isOpen) ?? null
}

export interface ReceiptSummaryCounts {
  open: number
  received: number
  skipped: number
  pieces: number
  shortPieces: number
  overLines: number
  overPieces: number
}

export function summarize(order: ReceiptOrder, states: ReceiptStates): ReceiptSummaryCounts {
  const result: ReceiptSummaryCounts = { open: 0, received: 0, skipped: 0, pieces: 0, shortPieces: 0, overLines: 0, overPieces: 0 }
  for (const line of receivableLines(order)) {
    const state = states[line.id]
    if (state === undefined || state.status === 'pending') {
      result.open += 1
      continue
    }
    const quantity = state.status === 'skipped' ? 0 : state.qty
    const open = Number(line.open)
    if (state.status === 'skipped') result.skipped += 1
    else result.received += 1
    result.pieces = round3(result.pieces + quantity)
    if (quantity < open) result.shortPieces = round3(result.shortPieces + open - quantity)
    if (quantity > open) {
      result.overLines += 1
      result.overPieces = round3(result.overPieces + quantity - open)
    }
  }
  return result
}

/** Whether the receipt may be booked: nothing open and at least one piece received. */
export function canFinish(order: ReceiptOrder, states: ReceiptStates): { ok: boolean; reason: string } {
  const total = summarize(order, states)
  if (total.open > 0) return { ok: false, reason: `Er ${total.open === 1 ? 'staat' : 'staan'} nog ${String(total.open)} ${total.open === 1 ? 'regel' : 'regels'} open.` }
  if (total.pieces <= 0) return { ok: false, reason: 'Er is niets ontvangen: er is niets om in te boeken.' }
  return { ok: true, reason: '' }
}

/** The receive call: only received lines, with the received quantity the screen knew (`seen`) and whether anything is over. */
export function receiveBody(order: ReceiptOrder, states: ReceiptStates): { lines: { line_id: string; quantity: string; seen: string }[]; allowOver: boolean } {
  const lines: { line_id: string; quantity: string; seen: string }[] = []
  let allowOver = false
  for (const line of receivableLines(order)) {
    const state = states[line.id]
    if (state === undefined || state.status !== 'received' || state.qty <= 0) continue
    lines.push({ line_id: line.id, quantity: String(state.qty), seen: line.received })
    if (state.qty > Number(line.open)) allowOver = true
  }
  return { lines, allowOver }
}

export function quantityText(line: Pick<ReceiptLine, 'unit'>, quantity: number | string): string {
  return `${String(quantity)}${line.unit === '' ? '' : ` ${line.unit}`}`
}

/** A short fingerprint of what was received so far: when it changes, saved progress no longer fits. */
export function signatureOf(order: ReceiptOrder): string {
  return order.lines.map((line) => `${line.id}:${line.received}`).join('|')
}
