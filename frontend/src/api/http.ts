import type * as z from 'zod/mini'

import { ApiContractError, ApiError, errorFromResponse } from './errors'
import { markRecovered, markUpdating } from './update-notice'

/**
 * Small JSON client for the Laravel API on the same origin.
 *
 * - Every response body is validated with a Zod schema; a mismatch throws `ApiContractError`.
 * - Mutating requests carry Sanctum's CSRF token: the `XSRF-TOKEN` cookie is fetched from
 *   `/sanctum/csrf-cookie` when missing and sent back as the `X-XSRF-TOKEN` header.
 *   On HTTP 419 (token expired) the cookie is refreshed once and the request retried.
 * - Cookies stay same-origin; no tokens are kept in JavaScript-readable storage.
 */

export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'

interface BaseRequestOptions {
  method?: HttpMethod
  /** JSON-serialisable request body, or `FormData` for a file upload (the browser sets the multipart header). */
  body?: unknown
  signal?: AbortSignal
  /** Extra request headers, for a call that carries its own credential (the public offer token). */
  headers?: Record<string, string>
}

/**
 * A schema that lives in its own chunk, for requests the main bundle makes (/api/me): Zod then stays out of the
 * main bundle (ADR 0014). The chunk loads in parallel with the request, so it costs no extra network round.
 */
export class LazySchema<T> {
  private pending: Promise<z.ZodMiniType<T>> | null = null

  constructor(private readonly loader: () => Promise<z.ZodMiniType<T>>) {}

  /** Starts loading once; later calls share the same promise. A failed load (chunk offline) is tried again next time. */
  load(): Promise<z.ZodMiniType<T>> {
    this.pending ??= this.loader().catch((error: unknown) => {
      this.pending = null
      throw error
    })
    return this.pending
  }
}

/** With a schema the result is the validated, typed body. */
export interface RequestOptions<T> extends BaseRequestOptions {
  schema: z.ZodMiniType<T> | LazySchema<T>
}

/** Without a schema (204 No Content) the result is `void`, so no unvalidated typed data exists. */
export interface NoContentRequestOptions extends BaseRequestOptions {
  schema?: undefined
}

/**
 * Why the API refused a request for session reasons:
 * - `unauthenticated`: 401 outside `/api/me`, login, the 2FA challenge and logout (session expired);
 * - `two-factor-required`: 403 with code `two_factor_required` (2FA not set up yet, ADR 0013).
 */
export type AuthFailure = 'unauthenticated' | 'two-factor-required'

export interface ApiClientDeps {
  fetcher?: typeof fetch
  /** Returns the raw `document.cookie` string; injectable for tests. */
  readCookies?: () => string
  /** Waits between retries while the server updates; injectable for tests. */
  sleep?: (ms: number) => Promise<void>
}

/** Pauses between retries of a GET during an update (about two minutes in total). */
const UPDATE_RETRY_DELAYS_MS = [1000, 2000, 3000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000]

export const UPDATE_USER_MESSAGE = 'Er wordt een update geïnstalleerd. Even geduld en probeer het zo opnieuw.'

/**
 * True when a response comes from the gap of an update: the proxy has no app behind it (502/503/504 without JSON) or answers with a
 * page instead of JSON (the single-page fallback or an error page). A 2xx JSON body is never the gap.
 */
function isUpdateGap(response: Response): boolean {
  const type = response.headers.get('Content-Type') ?? ''
  if (type.includes('text/html')) return true
  // A JSON 502/503/504 is the API's own answer (an integration failed), not the proxy's gap.
  return [502, 503, 504].includes(response.status) && !type.includes('json')
}


const CSRF_COOKIE = 'XSRF-TOKEN'
const CSRF_ENDPOINT = '/sanctum/csrf-cookie'

export function readCookie(cookies: string, name: string): string | null {
  for (const part of cookies.split(';')) {
    const [key, ...rest] = part.trim().split('=')
    if (key === name) {
      try {
        return decodeURIComponent(rest.join('='))
      } catch {
        return null // malformed encoding: treat as absent so a fresh cookie is fetched
      }
    }
  }
  return null
}

/** Network failures (backend down, DNS, offline) become an ApiError; aborts pass through untouched. */
function guardNetwork(rawFetch: typeof fetch): typeof fetch {
  return async (input, init) => {
    try {
      return await rawFetch(input, init)
    } catch (error) {
      if (init?.signal?.aborted === true || (error instanceof DOMException && error.name === 'AbortError')) {
        throw error
      }
      const reason = error instanceof Error ? error.message : 'unknown error'
      throw new ApiError(`Network error: ${reason}`, 0, 'De server is niet bereikbaar.')
    }
  }
}

export function createApiClient(deps: ApiClientDeps = {}) {
  const fetcher = guardNetwork(deps.fetcher ?? ((input, init) => fetch(input, init)))
  const readCookies = deps.readCookies ?? (() => document.cookie)
  const sleep = deps.sleep ?? ((ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms)))

  let onAuthFailure: ((reason: AuthFailure) => void) | null = null

  /** Registers one app-wide handler (router + session) for session-level refusals. The error still propagates. */
  function setAuthFailureHandler(handler: ((reason: AuthFailure) => void) | null): void {
    onAuthFailure = handler
  }

  /** Routes where a 401 is an expected answer (wrong password/code, already signed out), not an expired session. */
  const expected401 = new Set(['/api/me', '/api/auth/login', '/api/auth/two-factor-challenge', '/api/auth/logout'])

  function authFailureOf(path: string, status: number, payload: unknown): AuthFailure | null {
    if (status === 401 && !expected401.has(path)) {
      return 'unauthenticated'
    }
    if (status === 403 && typeof payload === 'object' && payload !== null && 'code' in payload && payload.code === 'two_factor_required') {
      return 'two-factor-required'
    }
    return null
  }

  // Concurrent requests share one in-flight cookie refresh, so Laravel does not rotate the token repeatedly.
  let pendingRefresh: Promise<string> | null = null

  async function refreshCsrfToken(): Promise<string> {
    const response = await fetcher(CSRF_ENDPOINT, { credentials: 'same-origin' })
    const token = readCookie(readCookies(), CSRF_COOKIE)
    if (!response.ok || token === null) {
      throw new ApiError('Could not obtain a CSRF token', response.status, 'De server is niet bereikbaar.')
    }
    return token
  }

  function ensureCsrfToken(forceRefresh: boolean): Promise<string> {
    const existing = readCookie(readCookies(), CSRF_COOKIE)
    if (existing !== null && !forceRefresh) {
      return Promise.resolve(existing)
    }
    pendingRefresh ??= refreshCsrfToken().finally(() => {
      pendingRefresh = null
    })
    return pendingRefresh
  }

  async function send(path: string, method: HttpMethod, body: unknown, signal: AbortSignal | undefined, refreshCsrf: boolean, extraHeaders?: Record<string, string>): Promise<Response> {
    const headers: Record<string, string> = {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      ...extraHeaders,
    }
    if (method !== 'GET') {
      headers['X-XSRF-TOKEN'] = await ensureCsrfToken(refreshCsrf)
    }
    const upload = body instanceof FormData
    if (body !== undefined && !upload) {
      headers['Content-Type'] = 'application/json'
    }
    return fetcher(path, {
      method,
      headers,
      credentials: 'same-origin',
      body: body === undefined ? undefined : upload ? body : JSON.stringify(body),
      signal,
    })
  }

  // Responses of GET requests the router started before the screen's code arrived (ADR 0014). The screen's own
  // request takes the waiting response instead of asking again; unused entries expire.
  const early = new Map<string, { response: Promise<Response>; at: number }>()
  const EARLY_TTL_MS = 10_000

  /** Starts a GET for a screen's first data, to be taken by the first `request` for the same path. Never throws. */
  function prefetch(path: string): void {
    const waiting = early.get(path)
    if (waiting !== undefined && Date.now() - waiting.at < EARLY_TTL_MS) return
    const response = send(path, 'GET', undefined, undefined, false)
    response.catch(() => undefined)
    early.set(path, { response, at: Date.now() })
  }

  function takeEarly(path: string): Promise<Response> | null {
    const waiting = early.get(path)
    if (waiting === undefined) return null
    early.delete(path)
    return Date.now() - waiting.at < EARLY_TTL_MS ? waiting.response : null
  }

  /**
   * The server is in the gap of an update. A GET shows the notice and asks again until the app answers (about two
   * minutes); a write is never repeated blindly: it shows the notice and fails with a clear message, so the screen
   * keeps its input and the user presses Opslaan again. Returns the first usable response.
   */
  async function retryDuringUpdate(path: string, method: HttpMethod, options: BaseRequestOptions, gap: Response): Promise<Response> {
    markUpdating()
    if (method !== 'GET') {
      throw new ApiError(`Server updating while calling ${path}`, gap.status, UPDATE_USER_MESSAGE)
    }
    let last = gap
    for (const delay of UPDATE_RETRY_DELAYS_MS) {
      await sleep(delay)
      if (options.signal?.aborted === true) throw new DOMException('Aborted', 'AbortError')
      try {
        last = await send(path, method, undefined, options.signal, false, options.headers)
      } catch (error) {
        if (error instanceof ApiError && error.status === 0) continue // tunnel hiccup between two swaps
        throw error
      }
      if (!isUpdateGap(last)) {
        markRecovered()
        return last
      }
    }
    throw new ApiError(`Server still updating after retries: ${path}`, last.status, UPDATE_USER_MESSAGE)
  }

  function request(path: string, options?: NoContentRequestOptions): Promise<void>
  function request<T>(path: string, options: RequestOptions<T>): Promise<T>
  async function request<T>(path: string, options: RequestOptions<T> | NoContentRequestOptions = {}): Promise<T | undefined> {
    // Same-origin paths only: the CSRF header and session cookie must never reach another origin.
    if (!path.startsWith('/') || path.startsWith('//') || path.includes('\\')) {
      throw new Error(`API path must be a same-origin absolute path, got "${path}"`)
    }
    const method = options.method ?? 'GET'
    const lazySchema = options.schema instanceof LazySchema ? options.schema.load() : null
    lazySchema?.catch(() => undefined)
    let response = await ((method === 'GET' ? takeEarly(path) : null) ?? send(path, method, options.body, options.signal, false, options.headers))
    // /api/me is asked by the route guard, which must not wait: it shows the page on a failure and asks again later.
    if (path !== '/api/me' && isUpdateGap(response)) {
      response = await retryDuringUpdate(path, method, options, response)
    }
    if (response.status === 419 && method !== 'GET') {
      response = await send(path, method, options.body, options.signal, true, options.headers)
    }

    const payload: unknown = response.status === 204 ? undefined : await response.json().catch(() => undefined)
    if (!response.ok) {
      const failure = authFailureOf(path, response.status, payload)
      if (failure !== null) onAuthFailure?.(failure)
      throw errorFromResponse(path, response.status, payload)
    }
    if (options.schema === undefined) {
      return undefined
    }
    const schema = lazySchema === null ? (options.schema as z.ZodMiniType<T>) : await lazySchema
    const parsed = schema.safeParse(payload)
    if (!parsed.success) {
      throw new ApiContractError(path, response.status, parsed.error.issues)
    }
    return parsed.data
  }

  /**
   * A file from the API (an Excel download, a PDF): the content and the name the server gave it. `POST` is for a file
   * the server makes on request (a shipping label); it carries the CSRF header like any other write, and may carry a
   * JSON `body` (the labels to print).
   */
  async function download(path: string, signal?: AbortSignal, method: 'GET' | 'POST' = 'GET', headers?: Record<string, string>, body?: unknown): Promise<{ blob: Blob; filename: string }> {
    if (!path.startsWith('/') || path.startsWith('//') || path.includes('\\')) {
      throw new Error(`API path must be a same-origin absolute path, got "${path}"`)
    }
    let response = await send(path, method, body, signal, false, headers)
    if (response.status === 419 && method !== 'GET') {
      response = await send(path, method, body, signal, true, headers)
    }
    if (!response.ok) {
      const payload: unknown = await response.json().catch(() => undefined)
      const failure = authFailureOf(path, response.status, payload)
      if (failure !== null) onAuthFailure?.(failure)
      throw errorFromResponse(path, response.status, payload)
    }
    const named = /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') ?? '')
    return { blob: await response.blob(), filename: named?.[1] ?? 'download.xlsx' }
  }

  return { request, download, prefetch, setAuthFailureHandler }
}

export type ApiClient = ReturnType<typeof createApiClient>

/** Shared client for the app. Domain modules in `src/api/<onderwerp>.ts` build on this. */
export const api = createApiClient()
