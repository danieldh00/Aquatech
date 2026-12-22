import * as z from 'zod/mini'

/**
 * Fields the server leaves out for a user without the right on that data (ADR 0168, `gegevens.*`). The screens keep
 * working with the same types: a left-out amount becomes NaN, which every formatter in `utils/money.ts` shows as a dash
 * and which stays NaN in a sum; a left-out nullable field becomes null and a left-out text empty.
 */
export function sensitiveNumber() {
  return z.pipe(z.optional(z.number()), z.transform((value: number | undefined) => value ?? Number.NaN))
}

/** For a field that may be null of its own. */
export function sensitiveNullable<T extends z.core.SomeType>(schema: T) {
  return z._default(z.nullable(schema), null)
}

/** For a text such as an e-mail address or phone number. */
export function sensitiveText() {
  return z._default(z.string(), '')
}
