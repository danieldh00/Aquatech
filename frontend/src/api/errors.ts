import * as z from 'zod/mini'

/**
 * Error types thrown by the API client. Views catch `ApiError` and show `userMessage`;
 * the technical `message` is meant for logs and tests.
 */

/** Shape of Laravel's validation error body (HTTP 422). */
const validationBodySchema = z.object({
  message: z.string(),
  errors: z.record(z.string(), z.array(z.string())),
})

export type FieldErrors = Record<string, string[]>

/**
 * `status` is the HTTP status, or 0 only for a network failure (no response at all). `code` is the machine-readable
 * reason a 409 carries (`{ message, code }`), so a screen can react to it (for example ask for a confirmation).
 */
export class ApiError extends Error {
  constructor(
    message: string,
    readonly status: number,
    readonly userMessage: string,
    readonly code: string | null = null,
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
    super(`Response of ${path} has an unexpected shape`, status, 'De server gaf een onverwacht antwoord.')
    this.name = 'ApiContractError'
  }
}

const userMessages: Record<number, string> = {
  401: 'Je bent niet (meer) ingelogd.',
  403: 'Je hebt geen toegang tot deze actie.',
  404: 'Niet gevonden.',
  419: 'Je sessie is verlopen. Vernieuw de pagina.',
  429: 'Te veel verzoeken. Probeer het zo opnieuw.',
}

/** Builds the right error for a non-2xx response. `body` is the parsed JSON, or undefined. */
export function errorFromResponse(path: string, status: number, body: unknown): ApiError {
  if (status === 422) {
    const parsed = validationBodySchema.safeParse(body)
    if (parsed.success) {
      // Laravel's summary message may be English until backend translations exist; field messages go via fieldErrors.
      return new ApiValidationError(parsed.data.errors, 'Controleer de invoer.')
    }
  }
  const technical = `Request to ${path} failed with HTTP ${String(status)}`
  // A 409 is a business rule: the server explains it in Dutch and names it with a code. Read by hand, not with Zod:
  // this file is in the main bundle (ADR 0014).
  const conflict = status === 409 ? (body as { message?: unknown; code?: unknown } | null | undefined) : null
  if (typeof conflict?.message === 'string' && conflict.message !== '') {
    return new ApiError(technical, status, conflict.message, typeof conflict.code === 'string' ? conflict.code : null)
  }
  const userMessage = userMessages[status] ?? 'Er ging iets mis. Probeer het later opnieuw.'
  return new ApiError(technical, status, userMessage)
}
