/**
 * The one reader of typed numbers (Melding: TAK-0381). The app shows 1250 as "1.250", so a typed "1.250" is 1250 and
 * never 1,25. Everything that reads a number from a field builds on this.
 *
 * - "1.250" and "1.250,5": dots that group per three digits are thousands.
 * - "12,5" and "12.5": the comma, or a dot that does not group thousands, is the decimal separator.
 * - Anything else is unreadable: the caller shows a message and does not save.
 */

const GROUPED = /^-?[1-9]\d{0,2}(?:\.\d{3})+(?:,\d*)?$/
const PLAIN = /^-?\d+(?:[.,]\d*)?$/

/** The message at a field with a number that cannot be read. */
export const UNREADABLE_NUMBER = 'Geen geldig getal. Typ bijvoorbeeld 1.250 of 12,5.'

/** A typed number as plain decimal text ("1250.5", the notation of the API); null when empty, undefined when unreadable. */
export function readNumber(text: string): string | null | undefined {
  const value = text.replace(/\s/g, '')
  if (value === '') return null
  const plain = GROUPED.test(value) ? value.replace(/\./g, '').replace(',', '.') : PLAIN.test(value) ? value.replace(',', '.') : undefined
  // A separator without digits behind it ("12,") is a number that is still being typed.
  return plain?.replace(/\.$/, '')
}

/** A whole number of 0 or more ("24.000" is 24000); null when empty, undefined for anything else. */
export function inputToInt(text: string): number | null | undefined {
  const value = readNumber(text)
  if (value === null || value === undefined) return value
  return /^\d{1,15}$/.test(value) ? Number(value) : undefined
}

/** A number with at most two decimals as signed hundredths ("-2,5" is -250); null when empty, undefined when unreadable. */
export function inputToHundredths(text: string): number | null | undefined {
  const value = readNumber(text)
  if (value === null || value === undefined) return value
  const match = /^(-?)(\d+)(?:\.(\d{1,2}))?$/.exec(value)
  if (match === null) return undefined
  const hundredths = Number(match[2]) * 100 + Number((match[3] ?? '').padEnd(2, '0'))
  if (!Number.isSafeInteger(hundredths)) return undefined
  return match[1] === '-' && hundredths !== 0 ? -hundredths : hundredths
}

/** A percentage of 0 or more, with or without "%", as basis points ("12,5%" is 1250); null when empty, undefined when unreadable. */
export function inputToBp(text: string): number | null | undefined {
  const bp = inputToHundredths(text.trim().replace(/%$/, ''))
  return typeof bp === 'number' && bp < 0 ? undefined : bp
}

/** A number above 0 times `scale`, rounded (cm to mm, kg to grams); null when empty, undefined when unreadable or 0. */
export function inputToScaled(text: string, scale: number): number | null | undefined {
  const value = readNumber(text)
  if (value === null || value === undefined) return value
  const scaled = Math.round(Number(value) * scale)
  return scaled >= 1 && Number.isSafeInteger(scaled) ? scaled : undefined
}
