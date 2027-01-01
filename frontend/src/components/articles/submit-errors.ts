import type { FieldErrors } from '@/api/errors'

/**
 * Every message of a failed save as one list for an alert: the field messages of a table form
 * (keys like `suppliers.0.supplier_id`) have no single input to sit under, so they show together.
 */
export function allMessages(error: string | null, fieldErrors: FieldErrors): string[] {
  const messages = Object.values(fieldErrors).flat()
  if (messages.length > 0) return [...new Set(messages)]
  return error === null ? [] : [error]
}

/** A lead time in days: one number (50) or a range (50-60, also "50 - 60", "50–60" and "50 tot 60"); empty gives null, anything invalid or reversed gives undefined. */
export function inputToLeadRange(text: string): { min: number; max: number } | null | undefined {
  const value = text.trim()
  if (value === '') return null
  const match = /^(\d{1,3})(?:\s*(?:[-–—]|tot)\s*(\d{1,3}))?$/i.exec(value)
  if (match === null) return undefined
  const min = Number(match[1])
  const max = match[2] === undefined ? min : Number(match[2])
  return min <= max && max <= 365 ? { min, max } : undefined
}

/** What an unreadable "Levertijd bij nalevering" says; the server uses the same words (Melding: TAK-0633). */
export const WORKING_DAYS_ERROR = 'Vul een aantal werkdagen in, of een bereik zoals 5-10'

/** The working days of "Levertijd bij nalevering": as inputToLeadRange, but 0 days is no lead time. */
export function inputToWorkingDays(text: string): { min: number; max: number } | null | undefined {
  const range = inputToLeadRange(text)
  return range !== null && range !== undefined && range.min < 1 ? undefined : range
}

/** The text for a lead time field: "50-60" for a range, "50" for a single number, empty when unknown. */
export function leadRangeToInput(min: number | null, max: number | null): string {
  if (max === null) return ''
  return min !== null && min < max ? `${String(min)}-${String(max)}` : String(max)
}
