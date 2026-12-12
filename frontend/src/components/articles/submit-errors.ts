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

/** Whole non-negative number from a typed text: empty gives null, anything else that is not digits gives undefined. */
export function inputToInt(text: string): number | null | undefined {
  const value = text.trim()
  if (value === '') return null
  return /^\d+$/.test(value) ? Number(value) : undefined
}
