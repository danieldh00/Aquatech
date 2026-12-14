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

/** A lead time in days: one number (50) or a range (50-60, also "50 - 60" and "50–60"); empty gives null, anything invalid or reversed gives undefined. */
export function inputToLeadRange(text: string): { min: number; max: number } | null | undefined {
  const value = text.trim()
  if (value === '') return null
  const match = /^(\d{1,3})(?:\s*[-–—]\s*(\d{1,3}))?$/.exec(value)
  if (match === null) return undefined
  const min = Number(match[1])
  const max = match[2] === undefined ? min : Number(match[2])
  return min <= max && max <= 365 ? { min, max } : undefined
}

/** The text for a lead time field: "50-60" for a range, "50" for a single number, empty when unknown. */
export function leadRangeToInput(min: number | null, max: number | null): string {
  if (max === null) return ''
  return min !== null && min < max ? `${String(min)}-${String(max)}` : String(max)
}

/** Whole non-negative number from a typed text: empty gives null, anything else that is not digits gives undefined. */
export function inputToInt(text: string): number | null | undefined {
  const value = text.trim()
  if (value === '') return null
  return /^\d+$/.test(value) ? Number(value) : undefined
}
