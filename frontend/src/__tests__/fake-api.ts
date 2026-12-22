import { vi } from 'vitest'

import { createApiClient, type ApiClient } from '@/api/http'
import { refreshSession, resetSessionForTests } from '@/session'

import { ALL_RIGHTS } from './all-rights'

export type Routes = Record<string, [number, unknown?]>

/** A fetch that answers from a route table and records every `METHOD /path` it was asked for. */
export function routeFetcher(routes: Routes, calls: string[] = []): typeof fetch {
  return (input, init) => {
    const url = typeof input === 'string' ? input : input instanceof URL ? input.pathname : input.url
    const key = `${init?.method ?? 'GET'} ${url}`
    calls.push(key)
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
 * Returns the list of requested routes; undo with `vi.unstubAllGlobals()`.
 */
export function stubFetch(routes: Routes): string[] {
  const calls: string[] = []
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', routeFetcher(routes, calls))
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
