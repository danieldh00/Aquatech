import type { DateField } from '@/api/order-timeline'

/**
 * Reads a conversation shared from WhatsApp or pasted in the mobile app (Melding: TAK-0036): the dates in the text
 * (18/12, 18-12, 18-12-2026, 18 dec, morgen, vrijdag), which date of the order each one most likely is, what the
 * conversation is about and, for a copied WhatsApp message, when it was sent. Nothing here talks to the server.
 */

export interface FoundDate {
  /** The words as they are in the text. */
  readonly match: string
  /** The day as YYYY-MM-DD. */
  readonly date: string
  /** Where in the text, for the order of the list. */
  readonly index: number
  /** The date of the order this one most likely is. */
  readonly field: DateField
}

const MONTHS: Record<string, number> = {
  jan: 1, feb: 2, mrt: 3, maa: 3, mar: 3, apr: 4, mei: 5, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, okt: 10, oct: 10, nov: 11, dec: 12,
}
const WEEKDAYS = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'] as const

/** A date without a year that lies this many days or more in the past is next year (in December "5 jan" is next month). */
const PAST_DAYS = 60
/** How far before a date words count as its context ("klaar op 18/12"). */
const CONTEXT_CHARS = 40

const NUMERIC = /(?<![\d/.:-])(\d{1,2})[/.-](\d{1,2})(?:[/.-](\d{4}|\d{2}))?(?![\d/:]|[.-]\d)/g
const WRITTEN = /(?<![\d\p{L}])(\d{1,2})\s*(?:e\s+)?(jan|feb|mrt|maa|mar|apr|mei|may|jun|jul|aug|sep|okt|oct|nov|dec)\p{L}*\.?(?:\s+(\d{4}))?(?![\p{L}\d])/giu
const RELATIVE = /(?<![\p{L}])(overmorgen|morgen|maandag|dinsdag|woensdag|donderdag|vrijdag|zaterdag|zondag)(?![\p{L}])/giu
/** The header of a copied WhatsApp message: "[16-12-2026 10:15]" or "[16/12/26, 10:15:02]". */
const WHATSAPP_STAMP = /\[(\d{1,2})[-/.](\d{1,2})[-/.](\d{4}|\d{2}),?\s+(\d{1,2}):(\d{2})(?::\d{2})?\]/

/** Words before a date that tell which date of the order it is; the first that matches wins. */
const FIELD_WORDS: readonly (readonly [DateField, RegExp])[] = [
  ['shipped_on', /(verzonden|verstuurd|verscheept|vertrekt|vertrek|onderweg|opgehaald|ophalen|shipped)/i],
  ['ready_on', /(gereed|klaar|ready|productie)/i],
  ['confirmed_on', /(bevestig|confirm)/i],
]

/** Today in Europe/Amsterdam as YYYY-MM-DD. */
export function today(now: Date = new Date()): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Amsterdam', year: 'numeric', month: '2-digit', day: '2-digit' }).format(now)
}

function pad(value: number): string {
  return String(value).padStart(2, '0')
}

/** YYYY-MM-DD of a real calendar day, or null (31-02 is no day). */
function dayOf(year: number, month: number, day: number): string | null {
  const date = new Date(Date.UTC(year, month - 1, day))
  if (date.getUTCFullYear() !== year || date.getUTCMonth() !== month - 1 || date.getUTCDate() !== day) return null
  return `${String(year)}-${pad(month)}-${pad(day)}`
}

function addDays(day: string, count: number): string {
  const date = new Date(`${day}T12:00:00Z`)
  date.setUTCDate(date.getUTCDate() + count)
  return date.toISOString().slice(0, 10)
}

function daysBetween(from: string, to: string): number {
  return Math.round((Date.parse(`${to}T12:00:00Z`) - Date.parse(`${from}T12:00:00Z`)) / 86_400_000)
}

/** A two-digit year is this century; no year is the coming occurrence (up to PAST_DAYS back). */
function withYear(month: number, day: number, year: string | undefined, now: string): string | null {
  if (year !== undefined) {
    const full = year.length === 2 ? 2000 + Number(year) : Number(year)
    return dayOf(full, month, day)
  }
  const thisYear = Number(now.slice(0, 4))
  const candidate = dayOf(thisYear, month, day)
  if (candidate === null) return dayOf(thisYear + 1, month, day)
  return daysBetween(candidate, now) >= PAST_DAYS ? dayOf(thisYear + 1, month, day) : candidate
}

/** The date of the order the words before a date (after the previous date) point at; arrival when nothing does. */
function fieldFor(text: string, index: number, previousEnd: number): DateField {
  const before = text.slice(Math.max(0, previousEnd, index - CONTEXT_CHARS), index)
  for (const [field, words] of FIELD_WORDS) {
    if (words.test(before)) return field
  }
  return 'expected_on'
}

/**
 * The dates in a conversation, in the order of the text, each with the date of the order it most likely is. The header
 * of a copied WhatsApp message is when it was sent, not a date of the order, and is left out.
 */
export function findDates(text: string, now: string = today()): FoundDate[] {
  const stamp = WHATSAPP_STAMP.exec(text)
  const skip: readonly [number, number] | null = stamp === null ? null : [stamp.index, stamp.index + stamp[0].length]
  const found: Omit<FoundDate, 'field'>[] = []
  const add = (match: string, date: string | null, index: number): void => {
    if (date === null) return
    if (skip !== null && index >= skip[0] && index < skip[1]) return
    found.push({ match, date, index })
  }
  for (const hit of text.matchAll(NUMERIC)) {
    add(hit[0], withYear(Number(hit[2]), Number(hit[1]), hit[3], now), hit.index)
  }
  for (const hit of text.matchAll(WRITTEN)) {
    const month = MONTHS[(hit[2] ?? '').toLowerCase()]
    if (month !== undefined) add(hit[0], withYear(month, Number(hit[1]), hit[3], now), hit.index)
  }
  for (const hit of text.matchAll(RELATIVE)) {
    const word = (hit[1] ?? '').toLowerCase()
    if (word === 'morgen') add(hit[0], addDays(now, 1), hit.index)
    else if (word === 'overmorgen') add(hit[0], addDays(now, 2), hit.index)
    else {
      const weekday = WEEKDAYS.indexOf(word as (typeof WEEKDAYS)[number])
      const current = new Date(`${now}T12:00:00Z`).getUTCDay()
      add(hit[0], addDays(now, ((weekday - current + 6) % 7) + 1), hit.index)
    }
  }
  found.sort((left, right) => left.index - right.index)
  return found.map((date, position) => {
    const previous = found[position - 1]
    return { ...date, field: fieldFor(text, date.index, previous === undefined ? 0 : previous.index + previous.match.length) }
  })
}

/**
 * When a copied WhatsApp message was sent, as a value for a datetime-local field ("2026-12-16T10:15"); null when the
 * text has no WhatsApp header.
 */
export function sentAt(text: string): string | null {
  const stamp = WHATSAPP_STAMP.exec(text)
  if (stamp === null) return null
  const [, day, month, year, hour, minute] = stamp
  const date = dayOf(year?.length === 2 ? 2000 + Number(year) : Number(year), Number(month), Number(day))
  if (date === null || Number(hour) > 23 || Number(minute) > 59) return null
  return `${date}T${pad(Number(hour))}:${pad(Number(minute))}`
}

export const TOPICS = ['nieuwe_datum', 'afspraak', 'prijs', 'opmerking'] as const
export type Topic = (typeof TOPICS)[number]

export const TOPIC_LABELS: Record<Topic, string> = {
  nieuwe_datum: 'Nieuwe datum',
  afspraak: 'Afspraak',
  prijs: 'Prijs',
  opmerking: 'Opmerking',
}

/** What the conversation is most likely about: a date when it names one, a price when it talks money, else a remark. */
export function guessTopic(text: string, dates: readonly FoundDate[]): Topic {
  if (dates.length > 0) return 'nieuwe_datum'
  if (/€|\beuro\b|\bprijs|\bkorting|\bduurder|\bgoedkoper/i.test(text)) return 'prijs'
  if (/\bafgesproken|\bafspraak|\bspreken af/i.test(text)) return 'afspraak'
  return 'opmerking'
}
