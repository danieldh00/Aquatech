import type * as z from 'zod/mini'

/**
 * Error types thrown by the API client. Views catch `ApiError` and show `userMessage`;
 * the technical `message` is meant for logs and tests.
 */

export type FieldErrors = Record<string, string[]>

/**
 * The `errors` of Laravel's validation body (HTTP 422: `{ message, errors: { field: [messages] } }`), or null for
 * another shape. Checked by hand, not with Zod: this file is in the main bundle (ADR 0014).
 */
function fieldErrorsOf(body: unknown): FieldErrors | null {
  if (
    typeof body !== 'object' ||
    body === null ||
    !('message' in body) ||
    typeof body.message !== 'string'
  )
    return null
  if (
    !('errors' in body) ||
    typeof body.errors !== 'object' ||
    body.errors === null ||
    Array.isArray(body.errors)
  )
    return null
  const errors: FieldErrors = {}
  for (const [field, messages] of Object.entries(body.errors)) {
    if (!Array.isArray(messages) || !messages.every((message) => typeof message === 'string'))
      return null
    errors[field] = messages
  }
  return errors
}

/**
 * A conflict body (HTTP 409: `{ message, code }`, such as a stock count that is still open), or null for another shape.
 * Checked by hand, like the validation body.
 */
function conflictOf(body: unknown): { message: string; code: string } | null {
  if (typeof body !== 'object' || body === null) return null
  if (
    !('message' in body) ||
    typeof body.message !== 'string' ||
    !('code' in body) ||
    typeof body.code !== 'string'
  )
    return null
  return { message: body.message, code: body.code }
}

/** `status` is the HTTP status, or 0 only for a network failure (no response at all). */
export class ApiError extends Error {
  constructor(
    message: string,
    readonly status: number,
    readonly userMessage: string,
    /** Fixed code of a refusal (HTTP 409 or a 422 without field errors), such as `count_open`, or `password_change_required` (403); null otherwise. */
    readonly code: string | null = null,
    /** After how many seconds the server wants to be asked again (header Retry-After of a 429); null without. */
    readonly retryAfter: number | null = null,
    /** The whole body of a refusal with a code, for a screen that needs more than the message; check it before use. */
    readonly details: unknown = null,
  ) {
    super(message)
    this.name = 'ApiError'
  }
}

/** The server rejected the input (HTTP 422); `fieldErrors` maps field names to messages. */
export class ApiValidationError extends ApiError {
  constructor(
    readonly fieldErrors: FieldErrors,
    userMessage: string,
  ) {
    super('Validation failed (HTTP 422)', 422, userMessage)
    this.name = 'ApiValidationError'
  }
}

/** The response did not match the expected Zod schema: a contract break between API and SPA. */
export class ApiContractError extends ApiError {
  constructor(
    readonly path: string,
    status: number,
    readonly issues: z.core.$ZodIssue[],
  ) {
    super(
      `Response of ${path} has an unexpected shape`,
      status,
      'De server gaf een onverwacht antwoord.',
    )
    this.name = 'ApiContractError'
  }
}

/** Code of the 403 for someone who first has to choose an own password; the server's Dutch message says where. */
export const PASSWORD_CHANGE_REQUIRED = 'password_change_required'

const userMessages: Record<number, string> = {
  401: 'Je bent niet (meer) ingelogd.',
  403: 'Je hebt geen toegang tot deze actie.',
  404: 'Niet gevonden.',
  413: 'Het bestand is te groot om te versturen.',
  419: 'Je sessie is verlopen. Vernieuw de pagina.',
  429: 'Te veel verzoeken. Probeer het zo opnieuw.',
}

/**
 * The details that debug mode (Beheer > Instellingen > Foutopsporing) adds for an admin: `debug.cause` and
 * `debug.place` as one line, or null without them. The server has already cleaned them of secrets.
 */
function debugLineOf(body: unknown): string | null {
  if (typeof body !== 'object' || body === null || !('debug' in body)) return null
  const debug = body.debug
  if (typeof debug !== 'object' || debug === null || !('cause' in debug)) return null
  if (typeof debug.cause !== 'string') return null
  const place = 'place' in debug && typeof debug.place === 'string' ? ` (${debug.place})` : ''
  return `${debug.cause}${place}`
}

/** Builds the right error for a non-2xx response. `body` is the parsed JSON, or undefined. */
export function errorFromResponse(path: string, status: number, body: unknown, retryAfter: number | null = null): ApiError {
  if (status === 422) {
    const fieldErrors = fieldErrorsOf(body)
    if (fieldErrors !== null) {
      // Laravel's summary message may be English until backend translations exist; field messages go via fieldErrors.
      return new ApiValidationError(fieldErrors, 'Controleer de invoer.')
    }
  }
  // A refusal with a fixed code (409, or a 422 without field errors such as `note_required`) carries a Dutch message.
  // So does the 403 that asks for a new password first.
  if (status === 409 || status === 422 || status === 403) {
    const conflict = conflictOf(body)
    if (conflict !== null && (status !== 403 || conflict.code === PASSWORD_CHANGE_REQUIRED)) {
      return new ApiError(
        `Request to ${path} failed with HTTP ${String(status)}`,
        status,
        conflict.message,
        conflict.code,
        null,
        body,
      )
    }
  }
  const general = userMessages[status] ?? 'Er ging iets mis. Probeer het later opnieuw.'
  const debugLine = debugLineOf(body)
  const userMessage = debugLine === null ? general : `${general} Details: ${debugLine}`
  return new ApiError(`Request to ${path} failed with HTTP ${String(status)}`, status, userMessage, null, retryAfter)
}
