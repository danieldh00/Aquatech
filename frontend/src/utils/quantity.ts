/**
 * Stock quantities in the SPA: the API sends decimal text with a dot and at most four decimals ("12.5"). These helpers
 * show it the Dutch way and read a typed quantity back, without floating-point arithmetic.
 */
import { readNumber } from './number-input'

/** "12.5" as "12,5"; empty or missing shows as a dash. */
export function formatQuantity(quantity: string | null | undefined): string {
  if (quantity === null || quantity === undefined || quantity === '') return '–'
  const [whole = '0', fraction] = quantity.split('.')
  const sign = whole.startsWith('-') ? '-' : ''
  const digits = whole.replace('-', '').replace(/\B(?=(\d{3})+(?!\d))/g, '.')
  return `${sign}${digits}${fraction === undefined ? '' : `,${fraction}`}`
}

/** A quantity for an input field: "12,5", or empty. */
export function quantityToInput(quantity: string | null | undefined): string {
  return quantity === null || quantity === undefined ? '' : quantity.replace('.', ',')
}

/**
 * Reads "12", "12,5", "1.250" or "-3.25" as the API expects it ("12.5"). Empty gives null; anything else that is not a number
 * with at most four decimals gives undefined, so the form can say so.
 */
export function inputToQuantity(text: string, allowNegative = false): string | null | undefined {
  const value = readNumber(text)
  if (value === null || value === undefined) return value
  const match = /^(-)?(\d{1,7})(?:\.(\d{1,4}))?$/.exec(value)
  if (match === null) return undefined
  if (match[1] !== undefined && !allowNegative) return undefined
  const fraction = (match[3] ?? '').replace(/0+$/, '')
  const whole = String(Number(match[2]))
  return `${match[1] ?? ''}${whole}${fraction === '' ? '' : `.${fraction}`}`
}

/** A typed quantity that must be there and above 0 (an order or receipt line); undefined for anything else. */
export function inputToPositiveQuantity(text: string): string | undefined {
  const quantity = inputToQuantity(text)
  return quantity === null || quantity === '0' ? undefined : quantity
}

/** A quantity below zero (a shortage), from the API's decimal text. */
export function isNegative(quantity: string): boolean {
  return quantity.startsWith('-')
}
