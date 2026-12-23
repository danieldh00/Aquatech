import type { CountLine } from '@/api/blind-counts'
import { scanMatches } from '@/api/orderpick'
import { readNumber } from '@/utils/number-input'

/**
 * The rules of blind counting on the screen (no DOM, no network): a typed quantity, loose pieces plus packagings added
 * up to one total, finding a scanned line and the progress of a location.
 */

export const MAX_COUNT = 1_000_000

/** A typed quantity: 0 or more, three decimals, a comma is accepted; an empty input is not 0 (null). */
export function parseQuantity(value: string | number | null | undefined): number | null {
  if (value === null || value === undefined || String(value).trim() === '') return null
  // A number field hands over a number; only typed text needs reading.
  const wanted = typeof value === 'number' ? value : Number(readNumber(value) ?? Number.NaN)
  if (!Number.isFinite(wanted) || wanted < 0 || wanted > MAX_COUNT) return null
  return Math.round(wanted * 1000) / 1000
}

/**
 * Loose pieces plus packagings (count × factor) as one total in the base unit; null when nothing is filled in or
 * something is invalid (a packaging count is a whole number).
 */
export function totalOf(loose: string | number | null | undefined, packs: { factor: number; count: string | number | null | undefined }[]): number | null {
  let total = 0
  let filled = false
  if (String(loose ?? '').trim() !== '') {
    const looseQty = parseQuantity(loose)
    if (looseQty === null) return null
    total += looseQty
    filled = true
  }
  for (const pack of packs) {
    if (String(pack.count ?? '').trim() === '') continue
    const count = parseQuantity(pack.count)
    if (count === null || !Number.isInteger(count) || pack.factor < 1) return null
    total += count * pack.factor
    filled = true
  }
  if (!filled || total > MAX_COUNT) return null
  return Math.round(total * 1000) / 1000
}

/** The line a scanned code belongs to (EAN or article code); a line still to count goes first. */
export function findLine(lines: CountLine[], scanned: string): CountLine | null {
  const matches = lines.filter((line) => scanMatches({ scan_codes: [line.ean, line.code].filter((code) => code !== '') }, scanned))
  return matches.find((line) => line.status !== 'geteld') ?? matches[0] ?? null
}

/** The next line still to count (open or recount) after a line, then from the top. */
export function nextOpenLine(lines: CountLine[], afterId: string | null = null): CountLine | null {
  const needed = (line: CountLine): boolean => line.status !== 'geteld'
  const position = afterId === null ? -1 : lines.findIndex((line) => line.id === afterId)
  return lines.slice(position + 1).find(needed) ?? lines.find(needed) ?? null
}

export function summarize(lines: CountLine[]): { total: number; counted: number; open: number; recount: number } {
  const result = { total: lines.length, counted: 0, open: 0, recount: 0 }
  for (const line of lines) {
    if (line.status === 'geteld') result.counted += 1
    else if (line.status === 'hertellen') result.recount += 1
    else result.open += 1
  }
  return result
}

/** A key for one entry (at least 8 characters, letters, digits, - and _): a repeated send never counts twice. */
export function newClientId(): string {
  return typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `c${Date.now().toString(36)}${Math.random().toString(36).slice(2, 12)}`
}

export function locationName(location: string): string {
  return location === '' ? 'Geen locatie' : location
}
