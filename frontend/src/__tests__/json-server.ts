import { vi } from 'vitest'

export interface ServedCall { method: string; path: string; body: unknown; headers: Record<string, string> }

/** The answer of a route: a body (status 200), a `Response`, or an error to act out a lost connection. */
type Answer = (call: ServedCall) => unknown

/**
 * Replaces the global fetch with functions per `METHOD /path` (without the query), for tests in which an answer depends
 * on what was sent or comes in later. Unknown routes answer 404. Undo with `vi.unstubAllGlobals()`.
 */
export function serve(routes: Record<string, Answer>): ServedCall[] {
  const calls: ServedCall[] = []
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = typeof input === 'string' ? input : input instanceof URL ? input.pathname + input.search : input.url
    const call = { method: init?.method ?? 'GET', path: url, body: typeof init?.body === 'string' ? JSON.parse(init.body) as unknown : init?.body, headers: init?.headers as Record<string, string> }
    calls.push(call)
    const answer = routes[`${call.method} ${url.split('?')[0] ?? ''}`]
    if (answer === undefined) return new Response(JSON.stringify({ message: 'Niet gevonden.' }), { status: 404 })
    const body = await answer(call)
    return body instanceof Response ? body : new Response(JSON.stringify(body), { status: 200 })
  })
  return calls
}

/** What fetch throws when there is no connection, or when the answer gets lost. */
export function noConnection(): never {
  throw new TypeError('Failed to fetch')
}
