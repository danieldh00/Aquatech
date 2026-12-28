import { vi } from 'vitest'

import { createApiClient, type ApiClient } from '@/api/http'
import { refreshSession, resetSessionForTests } from '@/session'

import { ALL_RIGHTS } from './all-rights'

export type Routes = Record<string, [number, unknown?]>

/** The requests a test made, in order, as `METHOD /path`; `sent` gives what the last one to a route carried. */
export type Calls = string[] & { sent: (route: string) => unknown }

/** The body of a request as the server reads it: JSON parsed, a form as an object (a repeated field as a list). */
function parsedBody(body: BodyInit | null | undefined): unknown {
  if (typeof body === 'string') return JSON.parse(body)
  if (!(body instanceof FormData)) return body ?? undefined
  return Object.fromEntries([...new Set(body.keys())].map((key) => {
    const values = body.getAll(key)
    return [key, values.length > 1 ? values : values[0]]
  }))
}

/** An empty list of calls that remembers the bodies as well. `sent` is not enumerable, so the list still compares as a plain list. */
function recorder(): { calls: Calls; bodies: { route: string; body: unknown }[] } {
  const bodies: { route: string; body: unknown }[] = []
  const calls = Object.defineProperty([] as string[], 'sent', {
    value: (route: string): unknown => {
      const last = bodies.filter((entry) => entry.route === route).pop()
      if (!last) throw new Error(`No request to ${route}. Made: ${calls.join(', ') || 'none'}`)
      return last.body
    },
  }) as Calls
  return { calls, bodies }
}

/** A fetch that answers from a route table and records every `METHOD /path` it was asked for, and what was sent. */
export function routeFetcher(routes: Routes, calls: string[] = [], bodies: { route: string; body: unknown }[] = []): typeof fetch {
  return (input, init) => {
    const url = typeof input === 'string' ? input : input instanceof URL ? input.pathname : input.url
    const key = `${init?.method ?? 'GET'} ${url}`
    calls.push(key)
    bodies.push({ route: key, body: parsedBody(init?.body) })
    const [status, body] = routes[key] ?? [404, { message: 'Not found' }]
    const payload = body === undefined || status === 204 ? null : JSON.stringify(body)
    return Promise.resolve(new Response(payload, { status }))
  }
}

/** API client answering from a route table: `'GET /api/me': [200, body]`. Unknown routes answer 404. */
export function fakeApi(routes: Routes): ApiClient {
  return createApiClient({ readCookies: () => 'XSRF-TOKEN=test', fetcher: routeFetcher(routes) })
}

/**
 * Replaces the global fetch (used by the shared `api` client in components) with a route table.
 * Returns the list of requested routes, with `sent('PUT /api/...')` for the body; undo with `vi.unstubAllGlobals()`.
 */
export function stubFetch(routes: Routes): Calls {
  const { calls, bodies } = recorder()
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', routeFetcher(routes, calls, bodies))
  return calls
}

export const owner = {
  id: '0193a1c2-7d4e-7f00-8a00-000000000001',
  name: 'Eigenaar',
  email: 'eigenaar@example.com',
  two_factor_enabled: true,
  role: { key: 'beheerder', name: 'Beheerder', kind: 'medewerker' },
  // The fixed role beheerder has every right, including `beheer` (ADR 0020).
  rights: [...ALL_RIGHTS],
}

/** Signs in for a test: as the owner with every right, or with only these rights. */
export async function signIn(rights: readonly string[] = ALL_RIGHTS): Promise<void> {
  resetSessionForTests()
  await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: [...rights] }] }))
}
