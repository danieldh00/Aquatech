/**
 * Money in the SPA: the API always sends whole cents (ADR 0016). These helpers show cents as euros and read a typed
 * euro amount back into cents, without floating-point surprises.
 */

const euro = new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' })

/** "€ 12,34"; an empty price and an amount the user may not see (NaN, api/sensitive.ts) show as a dash. */
export function formatCents(cents: number | null | undefined): string {
  return cents === null || cents === undefined || Number.isNaN(cents) ? '–' : euro.format(cents / 100)
}

/** The amount for an input field: "12,34", or empty for no price. */
export function centsToInput(cents: number | null | undefined): string {
  if (cents === null || cents === undefined || Number.isNaN(cents)) return ''
  const sign = cents < 0 ? '-' : ''
  const absolute = Math.abs(cents)
  return `${sign}${String(Math.floor(absolute / 100))},${String(absolute % 100).padStart(2, '0')}`
}

/**
 * Reads "12,34", "12.34", "1.234,50" or "€ 12" as cents. Empty gives null; anything that is not an amount with at
 * most two decimals gives undefined, so the form can say so.
 */
export function inputToCents(text: string): number | null | undefined {
  let value = text.replace(/[€\s]/g, '')
  if (value === '') return null
  // With a comma the comma is the decimal separator and dots group thousands; without one a dot is decimal.
  value = value.includes(',') ? value.replace(/\./g, '').replace(',', '.') : value
  const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(value)
  if (match === null) return undefined
  const whole = Number(match[1])
  const fraction = Number((match[2] ?? '').padEnd(2, '0'))
  const cents = whole * 100 + fraction
  return Number.isSafeInteger(cents) ? cents : undefined
}

/** A factor such as "1.8500" from the API as "1,85" for the screen. */
export function formatFactor(factor: string | null | undefined): string {
  if (factor === null || factor === undefined || factor === '') return '–'
  const value = Number(factor)
  return Number.isFinite(value) ? value.toLocaleString('nl-NL', { maximumFractionDigits: 4 }) : factor
}

/** A typed factor ("1,85") as the API expects it ("1.85"); empty gives null. */
export function inputToFactor(text: string): string | null {
  const value = text.trim().replace(',', '.')
  return value === '' ? null : value
}

/** Whole hundredths that are not money (minutes, hours, kilometres) as short text: 1500 is "15", 750 is "7,5". */
export function numberToInput(hundredths: number | null | undefined): string {
  return centsToInput(hundredths).replace(/,00$/, '').replace(/(,\d)0$/, '$1')
}
